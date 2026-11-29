<?php

namespace App\Promociones;

use Nette\Schema\Expect;
use Nette\Schema\Schema;
use Vanilo\Adjustments\Adjusters\SimpleDiscount;
use Vanilo\Adjustments\Contracts\Adjustable;
use Vanilo\Adjustments\Contracts\Adjuster;
use Vanilo\Adjustments\Models\AdjustmentTypeProxy;
use Vanilo\Contracts\CheckoutSubject;
use Vanilo\Promotion\Contracts\PromotionActionType;

/** Beneficio "Envío gratis": descuenta lo que cuesta el envío elegido */
class EnvioGratis implements PromotionActionType
{
    public const ID = 'envio_gratis';
    /** Marca del ajuste, para reconocerlo (no se limita al total de productos) */
    public const MARCA = 'envio-gratis';

    public static function getName(): string
    {
        return __('Envío gratis');
    }

    public function getTitle(array $configuration): string
    {
        return __('Envío gratis');
    }

    public function getAdjuster(array $configuration): Adjuster
    {
        return new SimpleDiscount(0);
    }

    public function apply(object $subject, array $configuration): array
    {
        if (!$subject instanceof Adjustable || !$subject instanceof CheckoutSubject) {
            return [];
        }
        // Aunque todavía no se haya elegido envío, el ajuste queda (en 0) para saber que aplica
        $envio = round((float) $subject->adjustments()->byType(AdjustmentTypeProxy::SHIPPING())->total(), 2);
        $ajuste = $subject->adjustments()->create(new SimpleDiscount(max(0, $envio)));
        $ajuste->update(['description' => self::MARCA]);

        return [$ajuste];
    }

    public function getSchema(): Schema
    {
        return Expect::structure([])->castTo('array');
    }

    public function getSchemaSample(?array $mergeWith = null): array
    {
        return $mergeWith ?? [];
    }
}
