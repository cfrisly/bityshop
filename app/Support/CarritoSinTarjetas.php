<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Las tarjetas de regalo valen su monto completo: no cuentan para promociones,
 * cupones ni envío gratis. Mientras se hace el cálculo, el carrito "solo ve" los productos.
 */
class CarritoSinTarjetas
{
    /** Tarjetas de regalo que hay en el carrito */
    public static function tarjetas($carrito): Collection
    {
        return collect($carrito?->getItems())->filter(fn ($item) => TarjetasRegalo::esTarjeta($item));
    }

    /** Ejecuta el cálculo viendo solo los productos y al final devuelve todos los artículos al carrito */
    public static function calcular($carrito, callable $calculo): void
    {
        $todos = $carrito->getItems();
        $carrito->setRelation('items', $todos->reject(fn ($item) => TarjetasRegalo::esTarjeta($item))->values());

        try {
            $calculo();
        } finally {
            $carrito->setRelation('items', $todos);
        }
    }
}
