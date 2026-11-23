<?php

namespace App\Http\Controllers;

use App\Models\GiftCard;
use App\Support\Ajustes;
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
        $this->middleware(['auth', 'verified'])->only('comprar');
        $this->middleware('throttle:20,1')->only('saldo');
    }

    public function index()
    {
        return view('tarjetas-regalo.index', $this->datosCompra() + [
            'misTarjetas' => auth()->check() ? self::tarjetasDe(auth()->user()) : collect(),
        ]);
    }

    public function comprar(Request $request)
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
            'recipient_email' => ['nullable', 'email', 'max:150'],
            'message' => ['nullable', 'string', 'max:300'],
            'paymentMethod' => ['required', Rule::exists('payment_methods', 'id')->where('is_enabled', true)],
        ], [
            'monto.required' => __('Elige el monto de la tarjeta.'),
            'paymentMethod.required' => __('Elige una forma de pago.'),
        ]);

        $monto = round((float) $data['monto'], 2);
        $paymentMethod = PaymentMethod::find($data['paymentMethod']);
        $order = TarjetasRegalo::crearCompra($request->user(), $monto, $data, $paymentMethod);

        $payment = PaymentFactory::createFromPayable($order, $paymentMethod);
        PaymentHistory::begin($payment);
        $paymentRequest = $paymentMethod->getGateway()->createPaymentRequest($payment);
        if ($paymentRequest->getRemoteId()) {
            $payment->update(['remote_id' => $paymentRequest->getRemoteId()]);
        }

        \App\Support\Pagos::enviarConfirmacion($order, $paymentMethod);

        return view('tarjetas-regalo.gracias', [
            'order' => $order,
            'paymentRequest' => $paymentRequest,
            'paymentMethod' => $paymentMethod,
            'tarjeta' => GiftCard::where('order_id', $order->id)->first(),
        ]);
    }

    /** Consultar el saldo con el código */
    public function saldo(Request $request)
    {
        $codigo = trim((string) $request->input('codigo'));
        $card = $codigo !== '' ? GiftCard::buscarPorCodigo($codigo) : null;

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
        return GiftCard::where('purchaser_id', $user->id)
            ->orWhere(fn ($q) => $q->where('recipient_email', $user->email)->where('status', GiftCard::ACTIVA))
            ->latest('id')->get();
    }

    public function datosCompra(): array
    {
        return [
            'montos' => Ajustes::tarjetaMontos(),
            'minimo' => Ajustes::tarjetaMinimo(),
            'maximo' => Ajustes::tarjetaMaximo(),
            'vigencia' => Ajustes::tarjetaVigenciaMeses(),
            'paymentMethods' => PaymentMethod::actives()->get(),
        ];
    }
}
