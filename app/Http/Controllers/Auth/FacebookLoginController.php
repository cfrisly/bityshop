<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\InicioSocial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Iniciar sesión (o registrarse) con Facebook.
 * Solo se pide el perfil público y el correo. La lógica de enlazar o crear la
 * cuenta es la misma que con Google (ver InicioSocial).
 */
class FacebookLoginController extends Controller
{
    public const VERSION = 'v21.0';
    public const URL_AUTORIZAR = 'https://www.facebook.com/' . self::VERSION . '/dialog/oauth';
    public const URL_TOKEN = 'https://graph.facebook.com/' . self::VERSION . '/oauth/access_token';
    public const URL_PERFIL = 'https://graph.facebook.com/' . self::VERSION . '/me';

    private const ESTADO = 'facebook_login.estado';

    public static function disponible(): bool
    {
        return filled(config('services.facebook_login.client_id')) && filled(config('services.facebook_login.client_secret'));
    }

    public static function urlRegreso(): string
    {
        return route('login.facebook.callback');
    }

    public function redirect(Request $request)
    {
        if (!self::disponible()) {
            return InicioSocial::error(__('El inicio de sesión con Facebook no está disponible por ahora.'));
        }

        $estado = Str::random(40);
        $request->session()->put(self::ESTADO, $estado);

        return redirect()->away(self::URL_AUTORIZAR . '?' . http_build_query([
            'client_id' => config('services.facebook_login.client_id'),
            'redirect_uri' => self::urlRegreso(),
            'response_type' => 'code',
            'scope' => 'public_profile,email',
            'state' => $estado,
        ]));
    }

    public function callback(Request $request)
    {
        $esperado = $request->session()->pull(self::ESTADO);

        if (!$esperado || !is_string($request->query('state')) || !hash_equals($esperado, $request->query('state'))) {
            return InicioSocial::error(__('No se pudo iniciar sesión con Facebook. Vuelve a intentarlo.'));
        }
        if ($request->filled('error') || $request->filled('error_code')) {
            return InicioSocial::error(__('Cancelaste el inicio de sesión con Facebook.'), 'info');
        }
        if (!is_string($request->query('code')) || $request->query('code') === '') {
            return InicioSocial::error(__('No se pudo iniciar sesión con Facebook. Vuelve a intentarlo.'));
        }

        try {
            $token = Http::timeout(20)->get(self::URL_TOKEN, [
                'client_id' => config('services.facebook_login.client_id'),
                'client_secret' => config('services.facebook_login.client_secret'),
                'redirect_uri' => self::urlRegreso(),
                'code' => $request->query('code'),
            ])->json('access_token');

            $perfil = is_string($token) && $token !== '' ? Http::timeout(20)->get(self::URL_PERFIL, [
                'fields' => 'id,name,email',
                'access_token' => $token,
                // Prueba de que la consulta la hace la tienda (dueña del secreto)
                'appsecret_proof' => hash_hmac('sha256', $token, (string) config('services.facebook_login.client_secret')),
            ]) : null;
        } catch (\Throwable $e) {
            report($e);

            return InicioSocial::error(__('Facebook no respondió. Vuelve a intentarlo en un momento.'));
        }

        if (!$perfil || !$perfil->successful() || empty($perfil->json('id'))) {
            return InicioSocial::error(__('No se pudo iniciar sesión con Facebook. Vuelve a intentarlo.'));
        }

        $correo = $perfil->json('email');
        if (!is_string($correo) || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            // Cuentas creadas con número de teléfono o sin permiso de correo
            return InicioSocial::error(__('Tu cuenta de Facebook no compartió un correo. Inicia sesión con Google o con tu correo.'));
        }

        return InicioSocial::entrar($request, 'facebook_id', 'Facebook', (string) $perfil->json('id'), $correo, $perfil->json('name'));
    }
}
