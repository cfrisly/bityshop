<?php

namespace App\Support;

use App\Models\SeguimientoPedido;
use App\Notifications\PedidoEnCamino;
use App\Notifications\PedidoEntregado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Vanilo\Order\Events\OrderProcessingStarted;
use Vanilo\Order\Events\OrderWasCancelled;
use Vanilo\Order\Events\OrderWasCompleted;
use Vanilo\Order\Models\OrderStatus;

/**
 * Envío y entrega de un pedido, paso a paso:
 *   Recibido → Preparando → En ruta → Entregado (→ Liquidado si es contra entrega)
 *   En ruta → No entregado → (reintentar En ruta | Cancelar)
 * Cada paso cambia el estado del pedido como lo hace el admin de Vanilo (con sus eventos:
 * existencias, tarjetas de regalo y pagos) y queda guardado con quién lo hizo.
 */
class Entregas
{
    public const RECIBIDO = 'recibido';
    public const PREPARANDO = 'preparando';
    public const EN_RUTA = 'en_ruta';
    public const NO_ENTREGADO = 'no_entregado';
    public const ENTREGADO = 'entregado';
    public const LIQUIDADO = 'liquidado';
    public const CANCELADO = 'cancelado';

    public const ETAPAS = [
        self::RECIBIDO => ['Pedido recibido', '🧾', 'secondary'],
        self::PREPARANDO => ['Preparando', '📦', 'info'],
        self::EN_RUTA => ['En ruta', '🚚', 'primary'],
        self::NO_ENTREGADO => ['No se pudo entregar', '⚠️', 'warning'],
        self::ENTREGADO => ['Entregado', '✅', 'success'],
        self::LIQUIDADO => ['Entregado y liquidado', '💵', 'success'],
        self::CANCELADO => ['Cancelado', '✖', 'danger'],
    ];

    /** Los pasos que ve el cliente en su línea de seguimiento */
    public const LINEA = [self::RECIBIDO, self::PREPARANDO, self::EN_RUTA, self::ENTREGADO];

    public static function nombre(string $etapa): string
    {
        return __(self::ETAPAS[$etapa][0] ?? $etapa);
    }

    public static function icono(string $etapa): string
    {
        return self::ETAPAS[$etapa][1] ?? '•';
    }

    public static function color(string $etapa): string
    {
        return self::ETAPAS[$etapa][2] ?? 'secondary';
    }

    /** Pasos guardados del pedido, del más antiguo al más reciente */
    public static function historial($order)
    {
        return SeguimientoPedido::with('user')->where('order_id', $order->id)->orderBy('id')->get();
    }

    /** Etapa actual. Si alguien cambió el estado con «Actualizar estado», se respeta ese estado */
    public static function etapa($order, $historial = null): string
    {
        $ultimo = ($historial ?? self::historial($order))->last()?->etapa;

        return match ($order->status->value()) {
            OrderStatus::CANCELLED, OrderStatus::WITHDRAWN => self::CANCELADO,
            OrderStatus::COMPLETED => in_array($ultimo, [self::ENTREGADO, self::LIQUIDADO], true) ? $ultimo : self::ENTREGADO,
            OrderStatus::PROCESSING => in_array($ultimo, [self::EN_RUTA, self::NO_ENTREGADO], true) ? $ultimo : self::PREPARANDO,
            default => in_array($ultimo, [self::EN_RUTA, self::NO_ENTREGADO], true) ? $ultimo : self::RECIBIDO,
        };
    }

    /** ¿Lleva algo que se envía? (las tarjetas de regalo llegan por correo) */
    public static function requiereEnvio($order): bool
    {
        return $order->items->contains(fn ($i) => !TarjetasRegalo::esTarjeta($i) && $i->product?->sku !== TarjetasRegalo::SKU);
    }

    public static function esContraEntrega($order): bool
    {
        return Pagos::esContraEntrega(Pagos::metodoDe($order) ?? $order->paymentMethod);
    }

    /**
     * Cuánto es cada cosa: productos, envío, descuentos y el total.
     * Si es contra entrega y no se ha pagado, «aCobrar» es lo que la mensajería le cobra al cliente.
     */
    public static function resumen($order): array
    {
        $envio = 0.0;
        $descuentos = 0.0;
        $otros = 0.0;
        foreach ($order->adjustments() as $a) {
            if ($a->isIncluded()) {
                continue;
            }
            $tipo = $a->getType()->value();
            if ($tipo === 'shipping') {
                $envio += $a->getAmount();
            } elseif ($a->getAmount() < 0) {
                $descuentos += $a->getAmount();
            } else {
                $otros += $a->getAmount();
            }
        }
        $total = round((float) $order->total(), 2);
        $productos = round($total - $envio - $descuentos - $otros, 2);
        $contraEntrega = self::esContraEntrega($order);
        $pagado = Pagos::estaPagado($order);

        return [
            'productos' => $productos,
            'envio' => round($envio, 2),
            'descuentos' => round($descuentos, 2),
            'otros' => round($otros, 2),
            'total' => $total,
            'contraEntrega' => $contraEntrega,
            'pagado' => $pagado,
            // Ya entregado (completado) o cancelado: no queda nada por cobrar en la puerta
            'aCobrar' => $contraEntrega && !$pagado && in_array($order->status->value(), [OrderStatus::PENDING, OrderStatus::PROCESSING], true) ? $total : 0.0,
            'metodoEnvio' => $order->shipping_method_id ? \Vanilo\Shipment\Models\ShippingMethodProxy::with('carrier')->find($order->shipping_method_id) : null,
        ];
    }

    /** Lo que se puede hacer ahora con el pedido: [accion => texto del botón] */
    public static function acciones($order, $historial = null): array
    {
        $historial ??= self::historial($order);
        $etapa = self::etapa($order, $historial);

        // Solo tarjetas de regalo: no se envían; al confirmar el pago se activan y llegan por correo
        if (!self::requiereEnvio($order)) {
            return in_array($etapa, [self::RECIBIDO, self::PREPARANDO], true)
                ? [self::ENTREGADO => __('Pago confirmado: activar las tarjetas'), self::CANCELADO => __('Cancelar pedido')]
                : [];
        }
        $acciones = [];

        if ($etapa === self::RECIBIDO) {
            $acciones[self::PREPARANDO] = __('Confirmar y preparar');
        }
        if (in_array($etapa, [self::RECIBIDO, self::PREPARANDO], true)) {
            $acciones[self::EN_RUTA] = __('Enviar: va en ruta');
        }
        if ($etapa === self::NO_ENTREGADO) {
            $acciones[self::EN_RUTA] = __('Reintentar la entrega');
        }
        if ($etapa === self::EN_RUTA) {
            $acciones[self::ENTREGADO] = self::esContraEntrega($order) && !Pagos::estaPagado($order) ? __('Entregado y cobrado') : __('Entregado');
            $acciones[self::NO_ENTREGADO] = __('No se pudo entregar');
        }
        // Solo si se registró lo que cobró la mensajería al entregar
        if ($etapa === self::ENTREGADO && self::esContraEntrega($order) && !self::liquidado($historial)
            && $historial->contains(fn ($h) => $h->etapa === self::ENTREGADO && $h->monto !== null)) {
            $acciones[self::LIQUIDADO] = __('La mensajería ya depositó');
        }
        if (in_array($etapa, [self::RECIBIDO, self::PREPARANDO, self::EN_RUTA, self::NO_ENTREGADO], true)) {
            $acciones[self::CANCELADO] = __('Cancelar pedido');
        }

        return $acciones;
    }

    public static function liquidado($historial): bool
    {
        return $historial->contains('etapa', self::LIQUIDADO);
    }

    /** Lo último registrado al enviarlo (mensajería, guía, fecha estimada) */
    public static function envioActual($historial): ?SeguimientoPedido
    {
        return $historial->where('etapa', self::EN_RUTA)->last();
    }

    /** Por qué no se puede hacer este paso todavía (o null si se puede) */
    public static function motivoNoPuede($order, string $accion): ?string
    {
        if (!array_key_exists($accion, self::acciones($order))) {
            return __('Ese paso ya no aplica a este pedido. Recarga la página para ver su estado actual.');
        }
        // Lo que no es contra entrega se envía y entrega ya pagado
        if (in_array($accion, [self::EN_RUTA, self::ENTREGADO], true) && self::requiereEnvio($order) && !self::esContraEntrega($order) && !Pagos::estaPagado($order)) {
            return __('Este pedido todavía no está pagado. Confirma el pago (por ejemplo, acepta el comprobante) antes de enviarlo.');
        }

        return null;
    }

    /** Registra el paso, cambia el estado del pedido y avisa al cliente cuando corresponde */
    public static function registrar($order, string $accion, array $datos, $user): SeguimientoPedido
    {
        if ($motivo = self::motivoNoPuede($order, $accion)) {
            throw ValidationException::withMessages(['entrega' => $motivo]);
        }

        $evento = null;
        $paso = DB::transaction(function () use ($order, $accion, $datos, $user, &$evento) {
            $order = $order::whereKey($order->id)->lockForUpdate()->first();
            $estado = $order->status->value();

            $nuevo = match ($accion) {
                self::PREPARANDO, self::EN_RUTA => $estado === OrderStatus::PENDING ? OrderStatus::PROCESSING : null,
                self::ENTREGADO => OrderStatus::COMPLETED,
                self::CANCELADO => OrderStatus::CANCELLED,
                default => null,
            };
            if ($nuevo && $nuevo !== $estado) {
                $order->status = OrderStatus::create($nuevo);
                $order->save();
                $evento = match ($nuevo) {
                    OrderStatus::PROCESSING => new OrderProcessingStarted($order),
                    OrderStatus::COMPLETED => new OrderWasCompleted($order),
                    OrderStatus::CANCELLED => new OrderWasCancelled($order),
                };
            }
            if ($accion === self::ENTREGADO) {
                $order->update(['fulfillment_status' => 'fulfilled']);
            }

            return SeguimientoPedido::create([
                'order_id' => $order->id,
                'etapa' => $accion,
                'nota' => $datos['nota'] ?? null,
                'mensajeria' => $datos['mensajeria'] ?? null,
                'guia' => $datos['guia'] ?? null,
                'fecha_estimada' => $datos['fecha_estimada'] ?? null,
                'monto' => isset($datos['monto']) ? round((float) $datos['monto'], 2) : null,
                'comision' => isset($datos['comision']) ? round((float) $datos['comision'], 2) : null,
                'user_id' => $user?->id,
            ]);
        });

        // Los eventos van después de guardar (igual que «Actualizar estado»): existencias, pagos, tarjetas
        if ($evento) {
            event($evento);
        }

        $order = $order->fresh();
        if ($accion === self::EN_RUTA) {
            self::avisar($order, new PedidoEnCamino($order, $paso));
        } elseif ($accion === self::ENTREGADO && self::requiereEnvio($order)) {
            // Las tarjetas de regalo ya llegan en su propio correo
            self::avisar($order, new PedidoEntregado($order));
        }

        return $paso;
    }

    private static function avisar($order, $aviso): void
    {
        $correo = $order->getBillpayer()?->email ?: \App\User::find($order->user_id)?->email;
        if (!$correo) {
            return;
        }
        try {
            Notification::route('mail', $correo)->notify($aviso);
        } catch (\Throwable $e) {
            // Si el correo falla, el paso ya quedó guardado
            report($e);
        }
    }

    /** Pedidos contra entrega ya entregados cuyo dinero la mensajería todavía no ha depositado */
    public static function porLiquidar(): int
    {
        $entregados = SeguimientoPedido::where('etapa', self::ENTREGADO)->whereNotNull('monto')->pluck('order_id')->unique();
        $liquidados = SeguimientoPedido::where('etapa', self::LIQUIDADO)->pluck('order_id')->unique();

        return $entregados->diff($liquidados)->count();
    }
}
