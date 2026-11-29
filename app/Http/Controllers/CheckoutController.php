<?php

namespace App\Http\Controllers;

use App\Http\Middleware\CuponesDeSesion;
use App\Http\Requests\CheckoutRequest;
use App\Support\Carrito;
use App\Support\Compra;
use App\Support\Cupones;
use App\Exceptions\CuponAgotado;
use Vanilo\Promotion\Models\CouponProxy;
use App\Support\Envio;
use App\Support\Existencias;
use App\Exceptions\SinExistencias;
use Vanilo\Checkout\Events\ShippingMethodSelected;
use Vanilo\Adjustments\Adjusters\SimpleFee;
use Vanilo\Promotion\Models\PromotionProxy;
use Konekt\Address\Models\CountryProxy;
use Vanilo\Cart\Contracts\CartManager;
use Vanilo\Checkout\Contracts\Checkout;
use Vanilo\Foundation\Models\Cart;
use Vanilo\Order\Contracts\OrderFactory;
use Vanilo\Foundation\Models\Order;
use Vanilo\Payment\Factories\PaymentFactory;
use Vanilo\Payment\Models\PaymentHistory;
use Vanilo\Payment\Models\PaymentMethod;

class CheckoutController extends Controller
{
    /** @var Checkout */
    private $checkout;

    /** @var Cart */
    private $cart;

    public function __construct(Checkout $checkout, CartManager $cart)
    {
        $this->checkout = $checkout;
        $this->cart     = $cart;
    }

    public function show()
    {
        if ($cambiados = Carrito::actualizarPrecios()) {
            flash()->info(__('Actualizamos el precio de: :productos.', ['productos' => implode(', ', $cambiados)]));
        }

        // Si ya no hay existencias de algo, se ajusta en el carrito antes de pagar
        if ($respuesta = $this->sinExistencias()) {
            return $respuesta;
        }

        $checkout = false;

        if ($this->cart->isNotEmpty()) {
            $checkout = $this->checkout;
            if ($old = old()) {
                $checkout->update($old);
            }

            $checkout->setCart($this->cart);
        }

        return view('checkout.show', [
            'checkout' => $checkout,
            'countries' => CountryProxy::all(),
            'paymentMethods' => \App\Support\Pagos::formasDePagoDelCarrito(),
            'shippingOptions' => $checkout ? Envio::todosConCobertura(Carrito::totalParaEnvio()) : collect(),
        ]);
    }

    public function submit(CheckoutRequest $request, OrderFactory $orderFactory)
    {
        return Compra::unaVez($request, fn () => $this->comprar($request, $orderFactory));
    }

    /** Crea el pedido. Devuelve la dirección de la página de gracias, o una respuesta si no se pudo comprar */
    private function comprar(CheckoutRequest $request, OrderFactory $orderFactory)
    {
        // Sin productos no hay nada que comprar (por ejemplo, si se reenvía una compra ya hecha)
        if (\Vanilo\Cart\Facades\Cart::isEmpty()) {
            return redirect()->route('cart.show');
        }
        if ($respuesta = $this->sinExistencias()) {
            return $respuesta;
        }

        // Descuento que el cliente vio en su carrito (antes de recalcular nada)
        $descuentoVisto = Carrito::descuento();

        // El pedido siempre se cobra con el precio vigente
        Carrito::actualizarPrecios();
        $this->checkout->update($request->all());
        $this->checkout->setCustomAttribute('notes', $request->get('notes'));
        $this->checkout->setCart($this->cart);

        // Cupones: vigentes, sin agotar y sin pasar el límite por cliente (ahora ya se sabe su correo)
        foreach (Cupones::delCarrito($this->checkout) as $codigo) {
            $coupon = CouponProxy::findByCode($codigo);
            if ($motivo = Cupones::motivoNoPuede($coupon, auth()->user(), $request->input('billpayer.email'))) {
                $this->quitarCupon($codigo);
                flash()->error($motivo . ' ' . __('Lo quitamos de tu carrito.'));

                return redirect()->route('cart.show');
            }
        }

        // Promociones al día (una pudo agotarse o vencer desde que vio el carrito). Si el descuento
        // baja, el cliente lo ve en su carrito antes de pagar
        event(new \Vanilo\Cart\Events\CartUpdated($this->cart->model()));
        if (Carrito::descuentoActual() > $descuentoVisto + 0.009) {
            flash()->warning(__('Una promoción de tu carrito ya no está disponible. Revisa tu total antes de pagar.'));

            return redirect()->route('cart.show');
        }

        // Tarifa del courier elegido: Vanilo la calcula y la agrega al carrito, y de ahí pasa al pedido
        if ($request->filled('shipping_method_id')) {
            event(new ShippingMethodSelected($this->checkout, null));
        }

        $giftCost = Carrito::regalo() ? Carrito::costoRegalo() : null;

        /** @var Order $order */
        try {
            // Revisa y descuenta las existencias en el mismo paso en que se crea el pedido
            // y cuenta los usos de cupones y promociones sin pasarse del tope (si falla, no se crea nada)
            $order = Existencias::vender(function () use ($orderFactory) {
                $order = $orderFactory->createFromCheckout($this->checkout);
                $promociones = $this->appliedPromotions($order);
                $codigos = collect(Cupones::delCarrito($this->checkout))->filter(function ($codigo) use ($promociones) {
                    $coupon = CouponProxy::findByCode($codigo);

                    return $coupon && $promociones->contains('id', $coupon->promotion_id);
                })->all();
                Cupones::contarUsos($codigos, $promociones);

                return $order;
            });
        } catch (SinExistencias $e) {
            flash()->error($e->getMessage());

            return redirect()->route('cart.show');
        } catch (CuponAgotado $e) {
            if ($e->codigo) {
                $this->quitarCupon($e->codigo);
            }
            event(new \Vanilo\Cart\Events\CartUpdated($this->cart->model()));
            flash()->error($e->getMessage());

            return redirect()->route('cart.show');
        }
        if (auth()->check()){
            $order->user_id = auth()->id();
        }
        $order->notes = $request->get('notes');
        // Empaque para regalo: queda en las notas del pedido y, si tiene costo, como cargo aparte
        if ($giftCost !== null) {
            $order->notes = trim('[REGALO] Empacar para regalo' . "\n" . $order->notes);
            if ($giftCost > 0) {
                $order->adjustments()->create(new SimpleFee($giftCost))->update(['title' => 'Empaque para regalo']);
            }
        }
        $order->save();

        // Tarjetas de regalo compradas en el carrito: quedan pendientes de pago
        \App\Support\TarjetasRegalo::crearDesdePedido($order);

        // Tarjetas de regalo: se descuentan del total final (con envío y empaque)
        \App\Support\TarjetasRegalo::canjearEnPedido($order);

        session()->forget([CuponesDeSesion::CLAVE, CartController::REGALO]);

        $this->cart->destroy();

        $paymentMethod = $request->paymentMethod();
        $payment = PaymentFactory::createFromPayable($order, $paymentMethod);
        PaymentHistory::begin($payment);
        $paymentRequest = $paymentMethod
            ->getGateway()
            ->createPaymentRequest($payment, options: $this->gatewayOptions($paymentMethod->getGatewayName(), $payment));

        if ($paymentRequest->getRemoteId()) {
            $payment->update([
                'remote_id' => $paymentRequest->getRemoteId(),
            ]);
        }

        // Correo "Recibimos tu pedido" con el total y las instrucciones de pago
        \App\Support\Pagos::enviarConfirmacion($order, $paymentMethod);

        return Compra::gracias($order, $paymentMethod, $paymentRequest, 'checkout.thankyou');
    }

    private function quitarCupon(string $codigo): void
    {
        session([CuponesDeSesion::CLAVE => array_values(array_diff(session(CuponesDeSesion::CLAVE, []), [$codigo]))]);
        $this->checkout->removeCoupon($codigo);
    }

    private function sinExistencias()
    {
        if (Existencias::quitarBorrados()) {
            flash()->warning(__('Quitamos de tu carrito productos que ya no están disponibles.'));
        }
        $faltantes = Existencias::faltantes();
        if ($faltantes->isEmpty()) {
            return null;
        }
        flash()->error(Existencias::mensaje($faltantes) . ' ' . __('Ajusta tu carrito para continuar.'));

        return redirect()->route('cart.show');
    }

    /** Promociones que dejaron un descuento en el pedido o en sus productos */
    private function appliedPromotions(Order $order)
    {
        $morph = (new (PromotionProxy::modelClass()))->getMorphClass();
        $adjustments = collect(iterator_to_array($order->adjustments()));
        foreach ($order->items as $item) {
            $adjustments = $adjustments->concat(iterator_to_array($item->adjustments()));
        }

        $ids = $adjustments
            ->filter(fn ($a) => $a->source_type === $morph && $a->source_id)
            ->pluck('source_id')
            ->unique();

        return $ids->isEmpty() ? collect() : PromotionProxy::whereIn('id', $ids)->get();
    }

    /** Opciones que necesita cada pasarela (antes se mandaban las de Mollie a todas) */
    private function gatewayOptions(string $gateway, $payment): array
    {
        return match ($gateway) {
            'mollie' => [
                'webhookUrl' => route('payment.mollie.webhook'),
                'redirectUrl' => route('payment.mollie.return', $payment->hash),
            ],
            default => [],
        };
    }
}
