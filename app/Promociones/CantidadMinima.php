<?php

namespace App\Promociones;

use App\Support\TarjetasRegalo;
use Vanilo\Cart\Contracts\CartItem;
use Vanilo\Promotion\Rules\CartQuantity;

/**
 * Condición "cantidad mínima en el carrito". Vanilo la evalúa también en cada artículo
 * y ahí fallaba (error 500 al agregar al carrito): siempre se cuenta el carrito completo.
 */
class CantidadMinima extends CartQuantity
{
    public function isPassing(object $subject, array $configuration): bool
    {
        if (!$subject instanceof CartItem) {
            return parent::isPassing($subject, $configuration);
        }

        // Se consulta la base: el carrito en memoria del artículo puede estar desactualizado
        $cantidad = $subject->newQuery()->where('cart_id', $subject->cart_id)->get()
            ->reject(fn ($item) => TarjetasRegalo::esTarjeta($item))
            ->sum('quantity');

        return parent::isPassing(new class ((int) $cantidad) {
            public function __construct(private int $cantidad)
            {
            }

            public function itemCount(): int
            {
                return $this->cantidad;
            }
        }, $configuration);
    }
}
