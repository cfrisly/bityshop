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
            $this->promociones($event);

            return;
        }

        CarritoSinTarjetas::calcular($this->cartModel, fn () => parent::handle($event));
        $this->promociones($event);
    }

    /** Al elegir envío se recalculan las promociones (el envío gratis depende del costo) */
    private function promociones(CheckoutEvent|CartEvent $event): void
    {
        if ($event instanceof CheckoutEvent) {
            app(\Vanilo\Foundation\Listeners\CalculatePromotions::class)->handle($event);
        }
    }
}
