<?php

namespace App\Listeners;

use App\Support\Cupones;
use App\Support\TarjetasRegalo;
use Vanilo\Promotion\Models\CouponProxy;
use Vanilo\Adjustments\Models\AdjustmentProxy;
use Vanilo\Adjustments\Models\AdjustmentTypeProxy;
use Vanilo\Cart\Contracts\CartEvent;
use Vanilo\Checkout\Contracts\CheckoutEvent;
use Vanilo\Foundation\Listeners\CalculatePromotions as VaniloCalculatePromotions;
use Vanilo\Promotion\Models\PromotionProxy;
use Vanilo\Support\Dto\DetailedAmount;

/**
 * Igual que el cálculo de promociones de Vanilo, pero respeta el interruptor
 * "Exclusiva" del admin (Vanilo lo guardaba y no lo usaba):
 * si se aplica una promoción exclusiva, se quitan las demás.
 * Si hay varias exclusivas, gana la de mayor prioridad; si empatan, la que da más descuento.
 *
 * Las tarjetas de regalo no reciben descuentos ni cuentan para cumplir las condiciones.
 * Respeta "Aplica a productos en oferta" y el límite de usos por cliente de los cupones.
 */
class CalculatePromotions extends VaniloCalculatePromotions
{
    public function handle(CheckoutEvent|CartEvent $event): void
    {
        $this->initialize($event);

        if (null === $this->cart || $this->theCartModelIsNotAdjustable()) {
            return;
        }

        $todos = $this->cartModel->getItems();
        $this->cartModel->adjustments()->deleteByType(AdjustmentTypeProxy::PROMOTION());
        $todos->each(fn ($item) => $item->adjustments()->deleteByType(AdjustmentTypeProxy::PROMOTION()));

        // Las tarjetas de regalo no reciben descuentos ni cuentan para las reglas
        $productos = $todos->reject(fn ($item) => TarjetasRegalo::esTarjeta($item))->values();

        try {
            // Los cupones del cliente están en su sesión (el checkout a veces no los trae)
            $codigos = Cupones::delCarrito($this->checkout);
            foreach ($codigos as $codigo) {
                $coupon = CouponProxy::findByCode($codigo);
                // Vencido, agotado o ya usado por esta persona las veces permitidas: no descuenta
                if ($coupon && Cupones::motivoNoPuede($coupon, auth()->user()) === null) {
                    $this->aplicar($coupon->getPromotion(), $productos, $coupon->code);
                }
            }
            foreach (PromotionProxy::getAvailableWithoutCoupon() as $promocion) {
                $this->aplicar($promocion, $productos);
            }
        } finally {
            $this->cartModel->setRelation('items', $todos);
        }

        $this->dejarSoloLaExclusiva();
        $this->limitarAlTotalDeProductos();
    }

    /**
     * Aplica una promoción. Las reglas se revisan con los productos del carrito; el descuento
     * se calcula solo sobre los que puede rebajar (sin los que ya están en oferta, si así se configuró).
     */
    private function aplicar($promocion, $productos, ?string $cupon = null): void
    {
        if (!$promocion || !$promocion->isValid()) {
            return;
        }

        $rebajables = $promocion->applies_to_discounted
            ? $productos
            : $productos->reject(fn ($item) => self::estaEnOferta($item))->values();

        $this->cartModel->setRelation('items', $productos);
        if (!$rebajables->isEmpty() && $promocion->isEligible($this->cartModel)) {
            $this->cartModel->setRelation('items', $rebajables);
            $tope = round((float) $rebajables->sum(fn ($i) => $i->price * $i->quantity), 2);
            foreach ($promocion->getActions() as $accion) {
                foreach ($accion->execute($this->cartModel) as $ajuste) {
                    $ajuste->update(['title' => $promocion->name, 'origin' => $cupon, 'source_id' => $promocion->id, 'source_type' => $promocion->getMorphClass()]);
                    // Un monto fijo no rebaja más que los productos que puede rebajar
                    if ($ajuste->adjustable_type === $this->cartModel->getMorphClass() && $ajuste->getDescription() !== \App\Promociones\EnvioGratis::MARCA && -1 * (float) $ajuste->getAmount() > $tope) {
                        $ajuste->setAmount(-1 * $tope);
                    }
                }
            }
        }

        foreach ($rebajables as $item) {
            if ($promocion->isEligible($item)) {
                foreach ($promocion->getActions() as $accion) {
                    foreach ($accion->execute($item) as $ajuste) {
                        $ajuste->update(['title' => $promocion->name, 'origin' => $cupon, 'source_id' => $promocion->id, 'source_type' => $promocion->getMorphClass()]);
                    }
                }
            }
        }
        $this->cartModel->setRelation('items', $productos);
    }

    /** En oferta: su precio original es mayor que el de venta */
    public static function estaEnOferta($item): bool
    {
        $producto = $item->getBuyable();

        return $producto && (float) ($producto->original_price ?? 0) > (float) $item->price;
    }

    /** Un descuento de monto fijo no puede pasar del total de productos: lo demás saldría de las tarjetas */
    private function limitarAlTotalDeProductos(): void
    {
        // La promoción exclusiva borra ajustes en la base: se vuelve a leer lo que quedó
        $this->cartModel->load('adjustmentsRelation');
        $this->cartModel->getItems()->each->load('adjustmentsRelation');

        $disponible = round((float) $this->cartModel->getItems()->reject(fn ($i) => TarjetasRegalo::esTarjeta($i))->sum('total'), 2);
        $monto = new DetailedAmount(0);

        foreach ($this->cartModel->adjustments()->byType(AdjustmentTypeProxy::PROMOTION()) as $ajuste) {
            // El envío gratis rebaja el envío, no los productos
            if ($ajuste->getDescription() === \App\Promociones\EnvioGratis::MARCA) {
                $ajuste->setAmount(-1 * round(max(0, (float) $this->cartModel->adjustments()->byType(AdjustmentTypeProxy::SHIPPING())->total()), 2));
                $monto->addDetail($ajuste->getTitle(), $ajuste->getAmount());
                continue;
            }
            $descuento = min($disponible, -1 * (float) $ajuste->getAmount());
            if ($descuento <= 0) {
                $this->cartModel->adjustments()->remove($ajuste);
                continue;
            }
            if ($descuento < -1 * (float) $ajuste->getAmount()) {
                $ajuste->setAmount(-1 * $descuento);
            }
            $disponible = round($disponible - $descuento, 2);
            $monto->addDetail($ajuste->getTitle(), $ajuste->getAmount());
        }
        foreach ($this->cartModel->getItems() as $item) {
            foreach ($item->adjustments()->byType(AdjustmentTypeProxy::PROMOTION()) as $ajuste) {
                $monto->addDetail($ajuste->getTitle(), $ajuste->getAmount());
            }
        }

        $this->checkout->setPromotionsAmount($monto);
    }

    private function dejarSoloLaExclusiva(): void
    {
        // Se consulta la base directamente: la lista en memoria del carrito puede estar desactualizada
        $items = $this->cart->getItems();
        $ajustes = AdjustmentProxy::query()
            ->where('type', 'promotion')
            ->where(function ($q) use ($items) {
                $q->where(fn ($c) => $c->where('adjustable_type', $this->cartModel->getMorphClass())->where('adjustable_id', $this->cartModel->id));
                if ($items->isNotEmpty()) {
                    $q->orWhere(fn ($c) => $c->where('adjustable_type', $items->first()->getMorphClass())->whereIn('adjustable_id', $items->pluck('id')));
                }
            })
            ->get();

        $ids = $ajustes->pluck('source_id')->filter()->unique();
        if ($ids->count() < 2) {
            return; // una sola promoción: no hay nada que resolver
        }

        $exclusivas = PromotionProxy::whereIn('id', $ids)->where('is_exclusive', true)->get();
        if ($exclusivas->isEmpty()) {
            return;
        }

        // Descuento total de cada promoción (los montos son negativos)
        $descuento = $ajustes->groupBy('source_id')->map(fn ($grupo) => $grupo->sum(fn ($a) => $a->getAmount()));
        $ganadora = $exclusivas
            ->sort(fn ($a, $b) => [(int) $b->priority, $descuento[$a->id] ?? 0] <=> [(int) $a->priority, $descuento[$b->id] ?? 0])
            ->first();

        $monto = new DetailedAmount(0);
        foreach ($ajustes as $ajuste) {
            if ((int) $ajuste->source_id === (int) $ganadora->id) {
                $monto->addDetail($ajuste->getTitle(), $ajuste->getAmount());
            } else {
                $ajuste->delete();
            }
        }

        $this->checkout->setPromotionsAmount($monto);
    }
}
