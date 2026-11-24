<?php

namespace App\Promociones;

use Vanilo\Contracts\CheckoutSubjectItem;
use Vanilo\Promotion\Actions\StaggeredDiscount;

/**
 * Descuento escalonado por cantidad. Vanilo lo aplica a todos los artículos al evaluar el carrito
 * y otra vez al evaluar cada artículo (un 10% terminaba en 20%): se deja solo la primera.
 */
class DescuentoEscalonado extends StaggeredDiscount
{
    public function apply(object $subject, array $configuration): array
    {
        return $subject instanceof CheckoutSubjectItem ? [] : parent::apply($subject, $configuration);
    }
}
