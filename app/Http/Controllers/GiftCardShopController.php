<?php

namespace App\Http\Controllers;

use App\Models\GiftCard;
use App\Support\Ajustes;
use App\Support\Compra;
use App\Support\TarjetasRegalo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Vanilo\Payment\Factories\PaymentFactory;
use Vanilo\Payment\Models\PaymentHistory;
use Vanilo\Payment\Models\PaymentMethod;

/** Tarjetas de regalo en la tienda: comprar y consultar saldo */
class GiftCardShopController extends Controller
{
    public function __construct()
    {
        // Para comprar hay que tener cuenta con el correo verificado
        $this->middleware(['auth', 'verified'])->only(['revisar', 'comprar', 'agregarAlCarrito']);
        $this->middleware('throttle:20,1')->only('saldo');
    }

    public function index()
    {
        return view('tarjetas-regalo.index', $this->datosCompra() + [
            'misTarjetas' => auth()->check() ? self::tarjetasDe(auth()->user()) : collect(),
        ]);
    }

    /** Paso 1: el cliente revisa la compra y decide si confirmarla o mandarla al carrito */
    public function revisar(Request $request)
    {
        $data = $this->validar($request, true);

        return view('tarjetas-regalo.confirmar', [
            'datos' => $data,
            'tarjeta' => TarjetasRegalo::datosTarjeta($request->user(), $data['monto'], $data),
            'paymentMethod' => PaymentMethod::find($data['paymentMethod']),
        ]);
    }

    /** Agrega la tarjeta al carrito, como un producto */
    public function agregarAlCarrito(Request $request)
    {
        $data = $this->validar($request, false);
        $item = TarjetasRegalo::agregarAlCarrito($request->user(), $data['monto'], $data);
        flash()->success(__(':producto se agregó al carrito', ['producto' => TarjetasRegalo::nombreArticulo($data['monto'], $item->configuration['tarjeta_regalo']['recipient_name'])]));

        return redirect()->route('cart.show');
    }

    /** Paso 2: compra confirmada (solo llega aquí desde la página de confirmación) */
    public function comprar(Request $request)
    {
        if (!$request->boolean('confirmado')) {
            return $this->revisar($request);
        }
        $data = $this->validar($request, true);

        return Compra::unaVez($request, function () use ($request, $data) {
            $paymentMethod = PaymentMethod::find($data['paymentMethod']);
            $order = TarjetasRegalo::crearCompra($request->user(), $data['monto'], $data, $paymentMethod);

            $payment = PaymentFactory::createFromPayable($order, $paymentMethod);
            PaymentHistory::begin($payment);
            $paymentRequest = $paymentMethod->getGateway()->createPaymentRequest($payment);
            if ($paymentRequest->getRemoteId()) {
                $payment->update(['remote_id' => $paymentRequest->getRemoteId()]);
            }

            \App\Support\Pagos::enviarConfirmacion($order, $paymentMethod);

            return Compra::gracias($order, $paymentMethod, $paymentRequest, 'tarjetas-regalo.gracias');
        });
    }

    /** Monto, destinatario y (si se compra ahora) forma de pago */
    private function validar(Request $request, bool $conPago): array
    {
        $montos = Ajustes::tarjetaMontos();
        $min = Ajustes::tarjetaMinimo();
        $max = Ajustes::tarjetaMaximo();

        $data = $request->validate([
            'monto' => ['required', 'numeric', function ($attr, $valor, $fail) use ($montos, $min, $max) {
                $valor = (float) $valor;
                $esFijo = in_array($valor, $montos, false);
                $esLibre = $min > 0 && $valor >= $min && $valor <= $max;
                if (!$esFijo && !$esLibre) {
                    $fail($min > 0
                        ? __('Elige un monto de la lista o escribe uno entre :min y :max.', ['min' => 'Q' . number_format($min, 2), 'max' => 'Q' . number_format($max, 2)])
                        : __('Elige uno de los montos disponibles.'));
                }
            }],
            'recipient_name' => ['nullable', 'string', 'max:100'],
            // Para otra persona hace falta su correo: ahí llega el código, que quien compra no puede ver
            'recipient_email' => ['nullable', 'email', 'max:150', Rule::requiredIf(fn () => trim((string) $request->input('recipient_name')) !== ''
                && mb_strtolower(trim((string) $request->input('recipient_name'))) !== mb_strtolower(trim((string) $request->user()?->name)))],
            'message' => ['nullable', 'string', 'max:300'],
            'paymentMethod' => [$conPago ? 'required' : 'nullable', Rule::in(\App\Support\Pagos::formasDePago(true)->pluck('id'))],
        ], [
            'monto.required' => __('Elige el monto de la tarjeta.'),
            'recipient_email.required' => __('Escribe el correo de quien recibe la tarjeta: ahí le llegará el código.'),
            'paymentMethod.required' => __('Elige una forma de pago.'),
            'paymentMethod.in' => __('Esa forma de pago no está disponible para tarjetas de regalo. Elige otra.'),
        ]);
        $data['monto'] = round((float) $data['monto'], 2);

        return $data;
    }

    /** Consultar el saldo con el código */
    public function saldo(Request $request)
    {
        $codigo = trim((string) $request->input('codigo'));
        if ($bloqueo = \App\Support\IntentosTarjeta::bloqueado($request)) {
            return redirect()->route('gift-cards.index')->with('saldo_bloqueo', $bloqueo);
        }
        $card = $codigo !== '' ? GiftCard::buscarPorCodigo($codigo) : null;
        if ($codigo !== '' && !$card) {
            \App\Support\IntentosTarjeta::fallo($request);
        }

        return redirect()->route('gift-cards.index')
            ->with('saldo_codigo', $codigo)
            ->with('saldo_resultado', $card ? [
                'codigo' => $card->codigoOculto(),
                'estado' => $card->estadoTexto(),
                'color' => $card->estadoColor(),
                'saldo' => $card->sePuedeUsar() ? $card->balance : 0,
                'vence' => $card->expires_at?->format('d/m/Y'),
            ] : false);
    }

    /** Tarjetas que el cliente compró o que le enviaron a su correo */
    public static function tarjetasDe($user)
    {
        // Las que se cancelaron sin haberse pagado ya no se muestran (quedan en el historial de Mis pedidos)
        return GiftCard::where(fn ($q) => $q->where('purchaser_id', $user->id)
                ->where(fn ($w) => $w->where('status', '!=', GiftCard::CANCELADA)->orWhereNotNull('activated_at')))
            // Las que le enviaron: solo si ya demostró que el correo es suyo
            ->when($user->hasVerifiedEmail(), fn ($q) => $q->orWhere(fn ($w) => $w->where('recipient_email', $user->email)->where('status', GiftCard::ACTIVA)))
            ->with('comprobante')->latest('id')->get();
    }

    public function datosCompra(): array
    {
        return [
            'montos' => Ajustes::tarjetaMontos(),
            'minimo' => Ajustes::tarjetaMinimo(),
            'maximo' => Ajustes::tarjetaMaximo(),
            'vigencia' => Ajustes::tarjetaVigenciaMeses(),
            'paymentMethods' => \App\Support\Pagos::formasDePago(true),
        ];
    }
}
