<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Vanilo\Cart\Facades\Cart;

/**
 * Cálculos del carrito que comparten la página del carrito y el checkout,
 * para que el total que ve el cliente sea el mismo que se cobra.
 * El envío sale de las tarifas del admin (ver App\Support\Envio).
 */
class Carrito
{
    /**
     * Pone en el carrito el precio vigente de cada producto.
     * Vanilo guarda el precio del momento en que se agregó el producto; si después
     * cambias el precio en el admin, el carrito seguía cobrando el anterior.
     * Devuelve los nombres de los productos cuyo precio cambió.
     */
    public static function actualizarPrecios(): array
    {
        if (Cart::isEmpty()) {
            return [];
        }

        $cambiados = [];
        foreach (Cart::getItems() as $item) {
            $buyable = $item->getBuyable();
            // Las tarjetas de regalo tienen el monto que eligió el cliente
            if (!$buyable || TarjetasRegalo::esTarjeta($item)) {
                continue;
            }
            $vigente = round((float) $buyable->getPrice(), 2);
            if (abs($vigente - (float) $item->price) >= 0.01) {
                $item->price = $vigente;
                $item->save();
                $cambiados[] = $buyable->getName();
            }
        }

        if ($cambiados) {
            // Recalcula promociones y envío con los precios nuevos
            event(new \Vanilo\Cart\Events\CartUpdated(Cart::model()));
        }

        return $cambiados;
    }

    /** Suma de precio x cantidad, sin descuentos */
    public static function subtotal(): float
    {
        if (Cart::isEmpty()) {
            return 0.0;
        }

        return round((float) Cart::getItems()->sum(fn ($item) => $item->price * $item->quantity), 2);
    }

    /** Descuentos de cupones y promociones de Vanilo (número negativo o cero) */
    public static function descuento(): float
    {
        if (Cart::isEmpty()) {
            return 0.0;
        }

        // Cart::total() incluye los ajustes del carrito; el envío se cobra aparte en el pedido
        $ajustes = Cart::model()?->adjustments()->byType(\Vanilo\Adjustments\Models\AdjustmentTypeProxy::SHIPPING())->total() ?? 0;

        return round((float) Cart::total() - $ajustes - self::subtotal(), 2);
    }

    /** Descuento leyendo otra vez los ajustes de la base (en memoria pueden estar viejos) */
    public static function descuentoActual(): float
    {
        if (Cart::isEmpty()) {
            return 0.0;
        }
        $carrito = Cart::model();
        $carrito->load(['items', 'adjustmentsRelation']);
        $carrito->getItems()->each->load('adjustmentsRelation');

        return self::descuento();
    }

    /** ¿El cliente pidió empaque para regalo? (y la opción sigue activa en el admin) */
    public static function regalo(): bool
    {
        // Las tarjetas de regalo no se empacan: solo aplica si hay productos que se envían
        return (bool) session(\App\Http\Controllers\CartController::REGALO) && Ajustes::regaloCosto() !== null && TarjetasRegalo::carritoRequiereEnvio();
    }

    /** Costo del empaque para regalo si el cliente lo pidió */
    public static function costoRegalo(): float
    {
        return self::regalo() ? (float) Ajustes::regaloCosto() : 0.0;
    }

    /** Productos + descuentos + empaque para regalo (sin envío) */
    public static function totalSinEnvio(): float
    {
        return round(self::subtotal() + self::descuento() + self::costoRegalo(), 2);
    }

    /** Total de productos que usan las tarifas para el envío gratis */
    public static function totalParaEnvio(): float
    {
        // Las tarjetas de regalo no se envían: no cuentan para el envío gratis
        return Cart::isEmpty() ? 0.0 : round((float) Cart::getItems()->reject(fn ($i) => TarjetasRegalo::esTarjeta($i))->sum('total'), 2);
    }

    /** Dirección de envío predeterminada del cliente con sesión (o null) */
    public static function direccionCliente()
    {
        $customer = Auth::user()?->customer;
        if (!$customer || !$customer->default_shipping_address_id) {
            return null;
        }

        return $customer->addresses()->with(['province', 'country'])->find($customer->default_shipping_address_id);
    }
}
