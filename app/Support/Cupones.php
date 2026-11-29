<?php

namespace App\Support;

use App\Exceptions\CuponAgotado;
use Illuminate\Support\Facades\DB;
use Vanilo\Promotion\Models\CouponProxy;
use Vanilo\Promotion\Models\PromotionProxy;

/** Reglas de uso de los cupones que Vanilo guardaba pero no aplicaba */
class Cupones
{
    /** Códigos de cupón que el cliente aplicó (viven en su sesión) */
    public static function delCarrito($checkout = null): array
    {
        $sesion = app()->bound('session') && request()->hasSession() ? (array) session(\App\Http\Middleware\CuponesDeSesion::CLAVE, []) : [];

        return array_values(array_unique(array_merge($checkout ? $checkout->getCoupons() : [], $sesion)));
    }

    /** ¿Alguna promoción o cupón del carrito da envío gratis? */
    public static function envioGratis(): bool
    {
        $carrito = \Vanilo\Cart\Facades\Cart::model();
        if (!$carrito) {
            return false;
        }
        $carrito->load('adjustmentsRelation');

        return collect(iterator_to_array($carrito->adjustments()->byType(\Vanilo\Adjustments\Models\AdjustmentTypeProxy::PROMOTION())))
            ->contains(fn ($a) => $a->getDescription() === \App\Promociones\EnvioGratis::MARCA);
    }

    /** Cuántas veces usó esta persona el cupón (pedidos que no se cancelaron) */
    public static function usosDe(string $codigo, $user = null, ?string $correo = null): int
    {
        if (!$user && !$correo) {
            return 0;
        }
        $deEsaPersona = function ($q) use ($user, $correo) {
            $q->where(function ($w) use ($user, $correo) {
                if ($user) {
                    $w->orWhere('orders.user_id', $user->id);
                }
                // Sin importar mayúsculas: INVITADO@ y invitado@ son la misma persona
                $correos = array_values(array_unique(array_map(fn ($c) => mb_strtolower(trim($c)), array_filter([$correo, $user?->email]))));
                if ($correos) {
                    $w->orWhereIn('orders.billpayer_id', DB::table('billpayers')
                        ->whereIn(DB::raw('lower(email)'), $correos)->select('id'));
                }
            })->where('orders.status', '!=', 'cancelled');
        };

        $enPedido = DB::table('adjustments')->join('orders', 'orders.id', '=', 'adjustments.adjustable_id')
            ->where('adjustments.adjustable_type', 'order')->where('adjustments.origin', $codigo)
            ->where($deEsaPersona)->distinct()->pluck('orders.id');
        $enArticulos = DB::table('adjustments')->join('order_items', 'order_items.id', '=', 'adjustments.adjustable_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('adjustments.adjustable_type', 'order_item')->where('adjustments.origin', $codigo)
            ->where($deEsaPersona)->distinct()->pluck('orders.id');

        return $enPedido->merge($enArticulos)->unique()->count();
    }

    /** Por qué esta persona ya no puede usar el cupón (null si puede) */
    public static function motivoNoPuede($coupon, $user = null, ?string $correo = null): ?string
    {
        if (!$coupon || !$coupon->canBeUsed() || !$coupon->getPromotion()?->isValid()) {
            return __('Ese cupón no existe o ya no está vigente.');
        }
        $personal = \App\Models\CuponPersonal::where('coupon_id', $coupon->id)->first();
        if ($personal && (!$user || (int) $user->id !== (int) $personal->user_id || !$user->hasVerifiedEmail())) {
            return __('Este cupón es personal: solo lo puede usar la cuenta a la que se le dio, con su sesión abierta.');
        }
        if ($personal && $personal->status !== \App\Models\CuponPersonal::ACTIVO) {
            return __('Ese cupón no existe o ya no está vigente.');
        }
        $limite = $coupon->per_customer_usage_limit;
        if ($limite !== null && self::usosDe($coupon->code, $user, $correo) >= (int) $limite) {
            return __('Ya usaste el cupón :codigo las veces permitidas.', ['codigo' => $coupon->code]);
        }

        return null;
    }

    /**
     * Cuenta un uso de cada cupón y promoción del pedido sin pasarse del tope, aunque dos
     * clientes compren al mismo tiempo. Si alguno ya se agotó, falla y el pedido no se crea.
     */
    public static function contarUsos(array $codigos, $promociones): void
    {
        foreach ($codigos as $codigo) {
            $coupon = CouponProxy::findByCode($codigo);
            if ($coupon && !self::sumarUno('coupons', $coupon->id)) {
                throw new CuponAgotado(__('El cupón :codigo se agotó mientras comprabas. Lo quitamos de tu carrito.', ['codigo' => $coupon->code]), $coupon->code);
            }
        }
        foreach ($promociones as $promo) {
            if (!self::sumarUno((new (PromotionProxy::modelClass()))->getTable(), $promo->id)) {
                throw new CuponAgotado(__('La promoción :nombre se agotó mientras comprabas.', ['nombre' => $promo->name]), null);
            }
        }
    }

    /** Suma un uso solo si todavía no llegó al tope (en una sola instrucción a la base) */
    private static function sumarUno(string $tabla, $id): bool
    {
        return DB::table($tabla)->where('id', $id)
            ->where(fn ($q) => $q->whereNull('usage_limit')->orWhereColumn('usage_count', '<', 'usage_limit'))
            ->increment('usage_count') === 1;
    }
}
