<?php

namespace App\Http\Middleware;

use App\Models\CuponPersonal;
use Closure;
use Illuminate\Http\Request;

/**
 * Cada cupón personal crea por dentro una promoción de Vanilo con su código (así descuenta en el carrito).
 * Esa promoción se administra desde Admin → Tienda → Cupones personales: si alguien la abre desde
 * Promociones (ver, editar, sus reglas, acciones o código) se le lleva al cupón personal,
 * para que nadie la cambie o la borre por error y deje el cupón sin funcionar.
 */
class PromocionDeCuponPersonal
{
    public function handle(Request $request, Closure $next)
    {
        $ruta = $request->route();
        // Sin permiso para ver promociones: que responda la revisión normal de permisos
        if (!$request->user()?->can('view promotions')) {
            return $next($request);
        }
        if (!$ruta || !str_starts_with((string) $ruta->getName(), 'vanilo.admin.') || !$ruta->hasParameter('promotion')) {
            return $next($request);
        }

        $promocion = $ruta->parameter('promotion');
        $id = is_object($promocion) ? $promocion->getKey() : $promocion;
        $cupon = is_numeric($id) ? CuponPersonal::where('promotion_id', $id)->first() : null;
        if (!$cupon) {
            return $next($request);
        }

        $aviso = __('Esta promoción es el cupón personal de :cliente: se administra desde Cupones personales.', ['cliente' => $cupon->user?->name ?? __('un cliente')]);
        if ($request->expectsJson()) {
            abort(409, $aviso);
        }
        flash()->info($aviso);

        return redirect()->route('tienda.admin.personal-coupon.show', $cupon);
    }
}
