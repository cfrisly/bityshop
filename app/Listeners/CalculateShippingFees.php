<?php

namespace App\Listeners;

use App\Support\CarritoSinTarjetas;
use Vanilo\Cart\Contracts\CartEvent;
use Vanilo\Checkout\Contracts\CheckoutEvent;
use Vanilo\Foundation\Listeners\CalculateShippingFees as VaniloCalculateShippingFees;

/** Igual que el cálculo de envío de Vanilo, pero el envío gratis solo cuenta los productos (no las tarjetas de regalo) */
class CalculateShippingFees extends VaniloCalculateShippingFees
{
    public function handle(CheckoutEvent|CartEvent $event): void
    {
        $this->initialize($event);

        if (null === $this->cartModel || CarritoSinTarjetas::tarjetas($this->cartModel)->isEmpty()) {
            parent::handle($event);

            return;
        }

        CarritoSinTarjetas::calcular($this->cartModel, fn () => parent::handle($event));
    }
}
