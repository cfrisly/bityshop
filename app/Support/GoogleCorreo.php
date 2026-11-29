<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Envío de correos con la cuenta de Gmail usando tokens (OAuth 2.0), la forma
 * que recomienda Google en lugar de la contraseña de aplicación.
 *
 * - El ID y el secreto del cliente OAuth van en el .env (GOOGLE_MAIL_CLIENT_ID
 *   y GOOGLE_MAIL_CLIENT_SECRET); salen de Google Cloud Console.
 * - Al conectar, Google entrega un "refresh token" que se guarda cifrado en la
 *   base (tabla settings). Con él se pide un token de acceso que dura ~1 hora
 *   y se renueva solo.
 * - Solo se pide permiso para ENVIAR correos (gmail.send); la tienda no puede
 *   leer el correo de la cuenta.
 * - Si no está conectado o Google rechaza el token, los correos salen por el
 *   SMTP normal (contraseña de aplicación) para que no se pierdan.
 */
class GoogleCorreo
{
    public const PERMISOS = 'openid email https://www.googleapis.com/auth/gmail.send';

    public const URL_AUTORIZAR = 'https://accounts.google.com/o/oauth2/v2/auth';
    public const URL_TOKEN = 'https://oauth2.googleapis.com/token';
    public const URL_REVOCAR = 'https://oauth2.googleapis.com/revoke';
    public const URL_ENVIAR = 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send';

    // Claves en la tabla settings (no se muestran en la pantalla de Configuración)
    public const TOKEN = 'correo.google_token';
    public const CUENTA = 'correo.google_cuenta';
    public const DESDE = 'correo.google_desde';
    public const ERROR = 'correo.google_error';

    private const CACHE_ACCESO = 'correo.google_acceso';

    /** ¿Están el ID y el secreto del cliente en el .env? */
    public static function configurado(): bool
    {
        return filled(config('services.google_mail.client_id')) && filled(config('services.google_mail.client_secret'));
    }

    /** ¿Hay una cuenta de Gmail conectada con token? */
    public static function conectado(): bool
    {
        return self::configurado() && filled(self::leer(self::TOKEN));
    }

    public static function cuenta(): ?string
    {
        return self::leer(self::CUENTA);
    }

    public static function conectadoDesde(): ?string
    {
        return self::leer(self::DESDE);
    }

    /** Último error de Google (por ejemplo, si se revocó el permiso) */
    public static function error(): ?string
    {
        return self::leer(self::ERROR);
    }

    public static function urlRegreso(): string
    {
        return route('tienda.admin.google-mail.callback');
    }

    /** Dirección de Google a la que se manda al administrador para dar el permiso */
    public static function urlAutorizar(string $estado): string
    {
        return self::URL_AUTORIZAR . '?' . http_build_query([
            'client_id' => config('services.google_mail.client_id'),
            'redirect_uri' => self::urlRegreso(),
            'response_type' => 'code',
            'scope' => self::PERMISOS,
            'access_type' => 'offline',   // para recibir el refresh token
            'prompt' => 'consent',        // Google lo vuelve a entregar en cada conexión
            'include_granted_scopes' => 'true',
            'state' => $estado,
        ]);
    }

    /**
     * Cambia el código que devuelve Google por los tokens y los guarda.
     * Devuelve la cuenta de Gmail conectada.
     */
    public static function conectar(string $codigo): string
    {
        $respuesta = Http::asForm()->timeout(20)->post(self::URL_TOKEN, [
            'code' => $codigo,
            'client_id' => config('services.google_mail.client_id'),
            'client_secret' => config('services.google_mail.client_secret'),
            'redirect_uri' => self::urlRegreso(),
            'grant_type' => 'authorization_code',
        ]);

        if (!$respuesta->successful()) {
            throw new RuntimeException(__('Google no aceptó la conexión: :error', ['error' => self::mensajeGoogle($respuesta->json())]));
        }

        $datos = $respuesta->json();
        $alcance = ' ' . ($datos['scope'] ?? '') . ' ';
        if (!str_contains($alcance, ' https://www.googleapis.com/auth/gmail.send ')) {
            throw new RuntimeException(__('No se dio permiso para enviar correos. Vuelve a conectar y marca la casilla de Gmail.'));
        }
        if (empty($datos['refresh_token'])) {
            throw new RuntimeException(__('Google no entregó el token de renovación. Quita el acceso de la tienda en tu cuenta de Google y vuelve a conectar.'));
        }

        $cuenta = self::correoDelToken($datos['id_token'] ?? null);
        if (!$cuenta) {
            throw new RuntimeException(__('No se pudo saber qué cuenta de Gmail se conectó.'));
        }

        self::guardar(self::TOKEN, Crypt::encryptString($datos['refresh_token']));
        self::guardar(self::CUENTA, $cuenta);
        self::guardar(self::DESDE, now()->format('d/m/Y H:i'));
        self::guardar(self::ERROR, null);
        if (!empty($datos['access_token'])) {
            Cache::put(self::CACHE_ACCESO, Crypt::encryptString($datos['access_token']), now()->addSeconds(max(60, (int) ($datos['expires_in'] ?? 3600) - 300)));
        }

        return $cuenta;
    }

    /** Quita el permiso en Google y borra los tokens guardados */
    public static function desconectar(): void
    {
        $token = self::refreshToken();
        if ($token) {
            try {
                Http::asForm()->timeout(10)->post(self::URL_REVOCAR, ['token' => $token]);
            } catch (\Throwable $e) {
                // Aunque Google no responda, se borran los tokens de la tienda
            }
        }

        foreach ([self::TOKEN, self::CUENTA, self::DESDE, self::ERROR] as $clave) {
            self::guardar($clave, null);
        }
        Cache::forget(self::CACHE_ACCESO);
    }

    /** Token de acceso vigente (lo renueva con el refresh token cuando vence) */
    public static function tokenDeAcceso(bool $renovar = false): string
    {
        if (!$renovar && ($guardado = Cache::get(self::CACHE_ACCESO))) {
            try {
                return Crypt::decryptString($guardado);
            } catch (\Throwable $e) {
                Cache::forget(self::CACHE_ACCESO);
            }
        }

        $refresh = self::refreshToken();
        if (!$refresh || !self::configurado()) {
            throw new RuntimeException(__('Gmail no está conectado.'));
        }

        $respuesta = Http::asForm()->timeout(20)->post(self::URL_TOKEN, [
            'client_id' => config('services.google_mail.client_id'),
            'client_secret' => config('services.google_mail.client_secret'),
            'refresh_token' => $refresh,
            'grant_type' => 'refresh_token',
        ]);

        if (!$respuesta->successful() || empty($respuesta->json('access_token'))) {
            $error = self::mensajeGoogle($respuesta->json());
            // invalid_grant: el permiso se quitó, venció o se cambió la contraseña de la cuenta
            if ($respuesta->json('error') === 'invalid_grant') {
                self::guardar(self::ERROR, __('Google ya no acepta el permiso (:error). Vuelve a conectar la cuenta.', ['error' => $error]) . ' · ' . now()->format('d/m/Y H:i'));
            }
            throw new RuntimeException(__('Google no renovó el token: :error', ['error' => $error]));
        }

        $acceso = $respuesta->json('access_token');
        Cache::put(self::CACHE_ACCESO, Crypt::encryptString($acceso), now()->addSeconds(max(60, (int) $respuesta->json('expires_in', 3600) - 300)));
        if (self::error()) {
            self::guardar(self::ERROR, null);
        }

        return $acceso;
    }

    private static function refreshToken(): ?string
    {
        $cifrado = self::leer(self::TOKEN);
        if (!$cifrado) {
            return null;
        }
        try {
            return Crypt::decryptString($cifrado);
        } catch (\Throwable $e) {
            return null; // cambió la APP_KEY: hay que volver a conectar
        }
    }

    /** Lee el correo de la cuenta del id_token (vino directo de Google por HTTPS) */
    private static function correoDelToken(?string $idToken): ?string
    {
        $partes = explode('.', (string) $idToken);
        if (count($partes) !== 3) {
            return null;
        }
        $datos = json_decode(base64_decode(strtr($partes[1], '-_', '+/')), true);
        $correo = $datos['email'] ?? null;

        return is_string($correo) && filter_var($correo, FILTER_VALIDATE_EMAIL) && ($datos['email_verified'] ?? false) ? strtolower($correo) : null;
    }

    private static function mensajeGoogle($json): string
    {
        if (!is_array($json)) {
            return __('sin respuesta');
        }
        $error = $json['error'] ?? null;
        if (is_array($error)) {
            return (string) ($error['message'] ?? $error['status'] ?? 'error');
        }

        return trim(($error ?? 'error') . ' ' . ($json['error_description'] ?? ''));
    }

    private static function leer(string $clave): ?string
    {
        try {
            $valor = DB::table('settings')->where('id', $clave)->value('value');
        } catch (\Throwable $e) {
            return null;
        }
        $valor = $valor === null ? null : json_decode($valor, true);

        return is_string($valor) && $valor !== '' ? $valor : null;
    }

    private static function guardar(string $clave, ?string $valor): void
    {
        if ($valor === null) {
            DB::table('settings')->where('id', $clave)->delete();

            return;
        }
        DB::table('settings')->updateOrInsert(['id' => $clave], ['value' => json_encode($valor), 'updated_at' => now(), 'created_at' => now()]);
    }
}
