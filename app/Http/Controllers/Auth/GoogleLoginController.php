<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\InicioSocial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Iniciar sesión (o registrarse) con Google.
 *
 * - Solo se pide el nombre y el correo (permisos básicos: openid email profile).
 * - Si el correo ya tiene cuenta en la tienda, se enlaza con Google y entra.
 * - Si no, se crea la cuenta de cliente con el correo ya verificado (Google lo
 *   confirmó) y pasa a Mi cuenta para completar sus datos.
 * - Las cuentas del personal (administradores) siguen entrando con contraseña.
 * - Las cuentas desactivadas no pueden entrar.
 */
class GoogleLoginController extends Controller
{
    public const URL_AUTORIZAR = 'https://accounts.google.com/o/oauth2/v2/auth';
    public const URL_TOKEN = 'https://oauth2.googleapis.com/token';

    private const ESTADO = 'google_login.estado';

    public static function disponible(): bool
    {
        return filled(config('services.google_login.client_id')) && filled(config('services.google_login.client_secret'));
    }

    public static function urlRegreso(): string
    {
        return route('login.google.callback');
    }

    public function redirect(Request $request)
    {
        if (!self::disponible()) {
            return $this->error(__('El inicio de sesión con Google no está disponible por ahora.'));
        }

        $estado = Str::random(40);
        $request->session()->put(self::ESTADO, $estado);
        if ($request->boolean('recordar')) {
            $request->session()->put('google_login.recordar', true);
        }

        return redirect()->away(self::URL_AUTORIZAR . '?' . http_build_query([
            'client_id' => config('services.google_login.client_id'),
            'redirect_uri' => self::urlRegreso(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'prompt' => 'select_account',
            'state' => $estado,
        ]));
    }

    public function callback(Request $request)
    {
        $esperado = $request->session()->pull(self::ESTADO);
        $recordar = (bool) $request->session()->pull('google_login.recordar', false);

        if (!$esperado || !is_string($request->query('state')) || !hash_equals($esperado, $request->query('state'))) {
            return $this->error(__('No se pudo iniciar sesión con Google. Vuelve a intentarlo.'));
        }
        if ($request->filled('error')) {
            return $this->error(__('Cancelaste el inicio de sesión con Google.'), 'info');
        }
        if (!is_string($request->query('code')) || $request->query('code') === '') {
            return $this->error(__('No se pudo iniciar sesión con Google. Vuelve a intentarlo.'));
        }

        try {
            $respuesta = Http::asForm()->timeout(20)->post(self::URL_TOKEN, [
                'code' => $request->query('code'),
                'client_id' => config('services.google_login.client_id'),
                'client_secret' => config('services.google_login.client_secret'),
                'redirect_uri' => self::urlRegreso(),
                'grant_type' => 'authorization_code',
            ]);
        } catch (\Throwable $e) {
            report($e);

            return $this->error(__('Google no respondió. Vuelve a intentarlo en un momento.'));
        }

        if (!$respuesta->successful()) {
            \Illuminate\Support\Facades\Log::notice('Google rechazó el código', ['estado' => $respuesta->status(), 'error' => $respuesta->json('error')]);
        }
        $datos = $respuesta->successful() ? $this->datosDelToken($respuesta->json('id_token')) : null;
        if (!$datos || empty($datos['sub']) || empty($datos['email'])) {
            return $this->error(__('No se pudo iniciar sesión con Google. Vuelve a intentarlo.'));
        }
        if (!($datos['email_verified'] ?? false)) {
            return $this->error(__('Tu cuenta de Google no tiene el correo verificado.'));
        }

        return InicioSocial::entrar($request, 'google_id', 'Google', (string) $datos['sub'], (string) $datos['email'], $datos['name'] ?? null, $recordar);
    }

    /** Lee los datos del id_token (vino directo de Google por HTTPS, a cambio del código) */
    private function datosDelToken($idToken): ?array
    {
        $partes = explode('.', (string) $idToken);
        if (count($partes) !== 3) {
            return null;
        }
        $datos = json_decode(base64_decode(strtr($partes[1], '-_', '+/')), true);
        if (!is_array($datos)) {
            return null;
        }

        // El token tiene que ser para esta tienda y venir de Google
        $paraNosotros = ($datos['aud'] ?? null) === config('services.google_login.client_id');
        $deGoogle = in_array($datos['iss'] ?? null, ['https://accounts.google.com', 'accounts.google.com'], true);
        $vigente = (int) ($datos['exp'] ?? 0) > time();

        return $paraNosotros && $deGoogle && $vigente ? $datos : null;
    }

    private function error(string $mensaje, string $tipo = 'warning')
    {
        return InicioSocial::error($mensaje, $tipo);
    }
}
