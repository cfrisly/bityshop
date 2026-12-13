<?php

namespace App\Support;

use App\Models\CuponPersonal;
use App\Models\GiftCard;
use App\Models\PaymentReceipt;
use App\Models\Seller;
use App\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Vanilo\Order\Models\OrderProxy;
use Vanilo\Order\Models\OrderItemProxy;
use Vanilo\Order\Models\OrderStatusProxy;

/**
 * Tablero del admin: indicadores, gráficas y pendientes.
 * - Ventas = pedidos que no están cancelados (pendientes, en proceso y completados), con su total
 *   igual que Vanilo: productos + ajustes (promociones, envío) que no van incluidos en el precio.
 * - Cada periodo se compara con el periodo anterior del mismo largo.
 * - Los pendientes y listas solo salen si el usuario tiene el permiso de esa sección.
 */
class Tablero
{
    public const PERIODOS = [
        'hoy' => 'Hoy',
        '7d' => 'Últimos 7 días',
        '30d' => 'Últimos 30 días',
        'mes' => 'Este mes',
        '90d' => 'Últimos 90 días',
        'anio' => 'Este año',
    ];

    /** Secciones del tablero en el orden en que se muestran */
    public const SECCIONES = [
        'indicadores' => 'Indicadores principales',
        'pendientes' => 'Pendientes por atender',
        'ventas' => 'Ventas por día',
        'estados' => 'Pedidos por estado',
        'pagos' => 'Ventas por forma de pago',
        'top' => 'Productos más vendidos',
        'recientes' => 'Últimos pedidos',
        'inventario' => 'Productos con poco inventario',
        'tarjetas' => 'Tarjetas de regalo',
    ];

    /** Cada cuántos segundos se actualiza (0 = solo al abrir o con el botón) */
    public const INTERVALOS = [0 => 'Sin actualizar solo', 15 => 'Cada 15 segundos', 30 => 'Cada 30 segundos', 60 => 'Cada minuto', 300 => 'Cada 5 minutos'];

    public const PERIODO_DEFECTO = '30d';
    public const INTERVALO_DEFECTO = 30;

    /** Existencias iguales o menores a esto cuentan como «poco inventario» */
    public const POCO_INVENTARIO = 5;

    /** [inicio, fin, inicioAnterior, finAnterior, agrupar por 'hora'|'dia'|'mes'] */
    public static function rango(string $periodo, ?Carbon $ahora = null): array
    {
        $ahora = ($ahora ?? now())->copy();
        [$inicio, $agrupar] = match ($periodo) {
            'hoy' => [$ahora->copy()->startOfDay(), 'hora'],
            '7d' => [$ahora->copy()->subDays(6)->startOfDay(), 'dia'],
            'mes' => [$ahora->copy()->startOfMonth(), 'dia'],
            '90d' => [$ahora->copy()->subDays(89)->startOfDay(), 'dia'],
            'anio' => [$ahora->copy()->startOfYear(), 'mes'],
            default => [$ahora->copy()->subDays(29)->startOfDay(), 'dia'],
        };
        $fin = $ahora;
        // Periodo anterior del mismo largo (para «Este mes»: el mes pasado hasta el mismo día)
        if ($periodo === 'mes') {
            $antInicio = $inicio->copy()->subMonthNoOverflow();
            $antFin = $antInicio->copy()->addSeconds($inicio->diffInSeconds($fin));
        } elseif ($periodo === 'anio') {
            $antInicio = $inicio->copy()->subYear();
            $antFin = $antInicio->copy()->addSeconds($inicio->diffInSeconds($fin));
        } else {
            $largo = $inicio->diffInSeconds($fin);
            $antFin = $inicio->copy()->subSecond();
            $antInicio = $antFin->copy()->subSeconds($largo);
        }

        return [$inicio, $fin, $antInicio, $antFin, $agrupar];
    }

    /** Total de cada pedido (subconsulta: order_id, total) como lo calcula Vanilo */
    private static function totales()
    {
        $item = (new (OrderItemProxy::modelClass())())->getMorphClass();
        $pedido = (new (OrderProxy::modelClass())())->getMorphClass();

        $items = DB::table('order_items')->selectRaw('order_id, SUM(price * quantity) AS monto')->groupBy('order_id');
        $ajustesPedido = DB::table('adjustments')->selectRaw('adjustable_id AS order_id, SUM(amount) AS monto')
            ->where('adjustable_type', $pedido)->where('is_included', false)->groupBy('adjustable_id');
        $ajustesItems = DB::table('adjustments')->join('order_items', 'order_items.id', '=', 'adjustments.adjustable_id')
            ->selectRaw('order_items.order_id AS order_id, SUM(adjustments.amount) AS monto')
            ->where('adjustments.adjustable_type', $item)->where('adjustments.is_included', false)->groupBy('order_items.order_id');

        return DB::table('orders')
            ->leftJoinSub($items, 'i', 'i.order_id', '=', 'orders.id')
            ->leftJoinSub($ajustesPedido, 'ap', 'ap.order_id', '=', 'orders.id')
            ->leftJoinSub($ajustesItems, 'ai', 'ai.order_id', '=', 'orders.id')
            ->whereNull('orders.deleted_at')
            ->selectRaw('orders.id, orders.status, orders.created_at, orders.payment_method_id, ROUND(COALESCE(i.monto, 0) + COALESCE(ap.monto, 0) + COALESCE(ai.monto, 0), 2) AS total');
    }

    private static function ventas(Carbon $desde, Carbon $hasta)
    {
        return DB::query()->fromSub(self::totales(), 't')
            ->where('status', '!=', 'cancelled')
            ->whereBetween('created_at', [$desde, $hasta]);
    }

    /** Todo lo que pide el tablero (solo las secciones elegidas que el usuario puede ver) */
    public static function datos(User $user, string $periodo, array $secciones): array
    {
        $periodo = array_key_exists($periodo, self::PERIODOS) ? $periodo : self::PERIODO_DEFECTO;
        [$inicio, $fin, $antInicio, $antFin, $agrupar] = self::rango($periodo);
        $ver = fn (string $s) => in_array($s, $secciones, true);

        $datos = [
            'periodo' => $periodo,
            'periodoTexto' => __(self::PERIODOS[$periodo]),
            'desde' => $inicio->format('d/m/Y'),
            'hasta' => $fin->format('d/m/Y'),
            'actualizado' => now()->format('H:i:s'),
            // Para avisar de pedidos nuevos entre una actualización y otra
            'ultimoPedido' => (int) OrderProxy::max('id'),
        ];

        if ($ver('indicadores')) {
            $datos['indicadores'] = self::indicadores($inicio, $fin, $antInicio, $antFin);
        }
        if ($ver('ventas')) {
            $datos['ventas'] = self::serie($inicio, $fin, $agrupar);
        }
        if ($ver('estados')) {
            $nombres = OrderStatusProxy::choices();
            $datos['estados'] = DB::table('orders')->whereNull('deleted_at')->whereBetween('created_at', [$inicio, $fin])
                ->selectRaw('status, COUNT(*) AS n')->groupBy('status')->orderByDesc('n')->get()
                ->map(fn ($r) => ['clave' => $r->status, 'nombre' => __($nombres[$r->status] ?? $r->status), 'valor' => (int) $r->n])->values();
        }
        if ($ver('pagos')) {
            $formas = DB::table('payment_methods')->pluck('name', 'id');
            $datos['pagos'] = self::ventas($inicio, $fin)->selectRaw('payment_method_id, SUM(total) AS total, COUNT(*) AS n')
                ->groupBy('payment_method_id')->orderByDesc('total')->get()
                ->map(fn ($r) => ['nombre' => $formas[$r->payment_method_id] ?? __('Sin forma de pago'), 'valor' => round((float) $r->total, 2), 'pedidos' => (int) $r->n])->values();
        }
        if ($ver('top')) {
            $tarjeta = TarjetasRegalo::productoInterno()?->id;
            $datos['top'] = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->whereNull('orders.deleted_at')->where('orders.status', '!=', 'cancelled')
                ->whereBetween('orders.created_at', [$inicio, $fin])
                ->selectRaw('order_items.product_id, MAX(order_items.name) AS nombre, SUM(order_items.quantity) AS unidades, SUM(order_items.price * order_items.quantity) AS monto')
                ->groupBy('order_items.product_id')->orderByDesc('unidades')->orderByDesc('monto')->limit(5)->get()
                // Las tarjetas de regalo se venden con el producto interno: se agrupan con un solo nombre
                ->map(fn ($r) => ['nombre' => $r->product_id && (int) $r->product_id === (int) $tarjeta ? __('Tarjetas de regalo') : $r->nombre, 'unidades' => (int) $r->unidades, 'monto' => round((float) $r->monto, 2)])->values();
        }
        if ($ver('pendientes')) {
            $datos['pendientes'] = self::pendientes($user);
        }
        if ($ver('recientes') && $user->can('list orders')) {
            $datos['recientes'] = self::recientes();
        }
        if ($ver('inventario') && $user->can('list products')) {
            $datos['inventario'] = DB::table('products')->whereNull('deleted_at')->where('state', 'active')
                ->where('sku', '!=', TarjetasRegalo::SKU)->where('stock', '<=', self::POCO_INVENTARIO)
                ->orderBy('stock')->orderBy('name')->limit(8)->get(['id', 'name', 'sku', 'stock'])
                ->map(fn ($p) => ['nombre' => $p->name, 'sku' => $p->sku, 'existencias' => (float) $p->stock + 0, 'url' => route('vanilo.admin.product.show', $p->id)])->values();
        }
        if ($ver('tarjetas') && $user->can('list gift cards')) {
            $datos['tarjetas'] = [
                'saldo' => round((float) GiftCard::where('status', GiftCard::ACTIVA)->sum('balance'), 2),
                'activas' => GiftCard::where('status', GiftCard::ACTIVA)->where('balance', '>', 0)->count(),
                'emitidas' => GiftCard::whereIn('status', [GiftCard::ACTIVA, GiftCard::PENDIENTE_PAGO, GiftCard::PENDIENTE_AUTORIZACION])->whereBetween('created_at', [$inicio, $fin])->count(),
                'canjeado' => round((float) -DB::table('gift_card_transactions')->where('type', 'redeem')->whereBetween('created_at', [$inicio, $fin])->sum('amount'), 2),
                'url' => route('tienda.admin.gift-card.index'),
            ];
        }

        return $datos;
    }

    private static function indicadores(Carbon $inicio, Carbon $fin, Carbon $antInicio, Carbon $antFin): array
    {
        $calcular = function (Carbon $desde, Carbon $hasta) {
            $r = self::ventas($desde, $hasta)->selectRaw('COALESCE(SUM(total), 0) AS ventas, COUNT(*) AS pedidos')->first();
            $ventas = round((float) $r->ventas, 2);
            $pedidos = (int) $r->pedidos;

            return [
                'ventas' => $ventas,
                'pedidos' => $pedidos,
                'ticket' => $pedidos ? round($ventas / $pedidos, 2) : 0.0,
                'clientes' => User::where('type', 'client')->whereBetween('created_at', [$desde, $hasta])->count(),
            ];
        };
        $ahora = $calcular($inicio, $fin);
        $antes = $calcular($antInicio, $antFin);

        $resultado = [];
        foreach ($ahora as $clave => $valor) {
            $previo = $antes[$clave];
            $resultado[$clave] = [
                'valor' => $valor,
                'anterior' => $previo,
                // null cuando no había con qué comparar (el periodo anterior fue 0)
                'cambio' => $previo > 0 ? round(($valor - $previo) / $previo * 100, 1) : null,
            ];
        }

        return $resultado;
    }

    /** Ventas y pedidos por hora (hoy), día o mes, con ceros donde no hubo ventas */
    private static function serie(Carbon $inicio, Carbon $fin, string $agrupar): array
    {
        // «2026-12-13 11» / «2026-12-13» / «2026-12» (SUBSTR sirve en MySQL y en SQLite de las pruebas)
        $largo = ['hora' => 13, 'dia' => 10, 'mes' => 7][$agrupar];
        $filas = self::ventas($inicio, $fin)
            ->selectRaw("SUBSTR(created_at, 1, {$largo}) AS clave, SUM(total) AS ventas, COUNT(*) AS pedidos")
            ->groupBy('clave')->get()->keyBy('clave');

        $etiquetas = $ventas = $pedidos = [];
        $paso = $inicio->copy();
        $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        while ($paso <= $fin) {
            [$clave, $etiqueta] = match ($agrupar) {
                'hora' => [$paso->format('Y-m-d H'), $paso->format('H') . ':00'],
                'mes' => [$paso->format('Y-m'), $meses[$paso->month - 1]],
                default => [$paso->format('Y-m-d'), $paso->format('d') . ' ' . $meses[$paso->month - 1]],
            };
            $etiquetas[] = $etiqueta;
            $ventas[] = round((float) ($filas[$clave]->ventas ?? 0), 2);
            $pedidos[] = (int) ($filas[$clave]->pedidos ?? 0);
            match ($agrupar) {
                'hora' => $paso->addHour(),
                'mes' => $paso->addMonthNoOverflow(),
                default => $paso->addDay(),
            };
        }

        return ['etiquetas' => $etiquetas, 'ventas' => $ventas, 'pedidos' => $pedidos];
    }

    /** Lo que espera una acción, solo de lo que el usuario puede atender */
    private static function pendientes(User $user): array
    {
        $lista = [];
        $agregar = function (string $permiso, string $clave, string $texto, int $n, string $url, string $color) use ($user, &$lista) {
            if ($user->can($permiso)) {
                $lista[] = ['clave' => $clave, 'texto' => __($texto), 'valor' => $n, 'url' => $url, 'color' => $color];
            }
        };

        $agregar('list orders', 'pedidos', 'Pedidos pendientes', OrderProxy::whereIn('status', ['pending', 'processing'])->count(), route('vanilo.admin.order.index', ['status' => 'pending']), 'azul');
        $agregar('list orders', 'comprobantes', 'Comprobantes de pago por revisar', PaymentReceipt::where('status', PaymentReceipt::EN_REVISION)->count(), route('vanilo.admin.order.index'), 'naranja');
        $agregar('list orders', 'liquidar', 'Cobros contra entrega por liquidar', Entregas::porLiquidar(), route('vanilo.admin.order.index'), 'naranja');
        $agregar('approve gift cards', 'tarjetas', 'Tarjetas de regalo por autorizar', GiftCard::where('status', GiftCard::PENDIENTE_AUTORIZACION)->count(), route('tienda.admin.gift-card.index', ['estado' => GiftCard::PENDIENTE_AUTORIZACION]), 'morado');
        $agregar('approve personal coupons', 'cupones', 'Cupones personales por autorizar', CuponPersonal::where('status', CuponPersonal::PENDIENTE)->count(), route('tienda.admin.personal-coupon.index', ['estado' => CuponPersonal::PENDIENTE]), 'verde');
        $agregar('approve sellers', 'vendedores', 'Solicitudes para vender', Seller::where('status', Seller::PENDIENTE)->count(), route('tienda.admin.seller.index', ['estado' => Seller::PENDIENTE]), 'rojo');

        return $lista;
    }

    private static function recientes(): array
    {
        $pedidos = OrderProxy::with('billpayer')->latest('id')->limit(6)->get();
        $totales = DB::query()->fromSub(self::totales(), 't')->whereIn('id', $pedidos->pluck('id'))->pluck('total', 'id');
        $nombres = OrderStatusProxy::choices();

        return $pedidos->map(fn ($o) => [
            'numero' => $o->number,
            'cliente' => trim(($o->billpayer?->firstname ?? '') . ' ' . ($o->billpayer?->lastname ?? '')) ?: ($o->billpayer?->company_name ?: __('Invitado')),
            'total' => round((float) ($totales[$o->id] ?? 0), 2),
            'estado' => __($nombres[$o->status->value()] ?? $o->status->value()),
            'clave' => $o->status->value(),
            'hace' => $o->created_at?->locale(app()->getLocale())->diffForHumans(),
            'url' => route('vanilo.admin.order.show', $o),
        ])->all();
    }
}
