<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Evita compras repetidas:
 * - cada formulario de compra lleva un "intento" único; reenviarlo (doble clic, regresar
 *   o recargar) lleva a la misma compra en lugar de crear otra.
 * - al comprar se redirige a una página de gracias que se puede recargar.
 */
class Compra
{
    /** Campo oculto para el formulario que confirma la compra */
    public static function campo(): string
    {
        return '<input type="hidden" name="intento" value="' . Str::uuid() . '">';
    }

    /**
     * Ejecuta la compra una sola vez por intento.
     * @param callable $comprar devuelve la dirección de la página de gracias (texto), u otra respuesta si no se compró
     */
    public static function unaVez(Request $request, callable $comprar)
    {
        $intento = (string) $request->input('intento');
        if (!Str::isUuid($intento)) {
            $resultado = $comprar();

            return is_string($resultado) ? redirect()->to($resultado) : $resultado;
        }

        $clave = 'compra.intento.' . $intento;
        if (!Cache::add($clave, 'en curso', now()->addMinutes(2))) {
            return self::yaEnviada($clave);
        }

        try {
            $resultado = $comprar();
        } catch (\Throwable $e) {
            Cache::forget($clave); // no se completó: se puede volver a intentar
            throw $e;
        }

        if (!is_string($resultado)) {
            Cache::forget($clave);

            return $resultado;
        }
        Cache::put($clave, $resultado, now()->addDay());

        return redirect()->to($resultado);
    }

    private static function yaEnviada(string $clave)
    {
        // Doble clic: se espera a que termine la primera y se muestra esa compra
        for ($i = 0; $i < 40; $i++) {
            $valor = Cache::get($clave);
            if ($valor !== null && $valor !== 'en curso') {
                return redirect()->to($valor);
            }
            if ($valor === null) {
                break;
            }
            usleep(250000);
        }
        flash()->info(__('Ya recibimos tu compra. Revísala en Mis pedidos.'));

        return auth()->check() ? redirect()->route('home', ['section' => 'orders']) : redirect()->route('cart.show');
    }

    /** Guarda lo que muestra la página de gracias y devuelve su dirección */
    public static function gracias($order, $paymentMethod, $paymentRequest, string $vista): string
    {
        $token = (string) Str::uuid();
        Cache::put('compra.gracias.' . $token, [
            'order_id' => $order->id,
            'user_id' => auth()->id(),
            'metodo_id' => $paymentMethod?->id,
            'pago_html' => (string) $paymentRequest->getHtmlSnippet(),
            'redirige' => $paymentRequest->willRedirect(),
            'vista' => $vista,
        ], now()->addDay());

        return route('purchase.thanks', $token);
    }

    public static function datosDeGracias(string $token): ?array
    {
        $datos = Cache::get('compra.gracias.' . $token);
        // Con cuenta, solo la ve quien compró
        if (!$datos || ($datos['user_id'] !== null && (int) $datos['user_id'] !== (int) auth()->id())) {
            return null;
        }

        return $datos;
    }
}
