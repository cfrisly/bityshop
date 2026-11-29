<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\GoogleCorreo;
use App\Support\Superusuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Admin → Configuración → Correo (Gmail): conectar la cuenta de Gmail de la
 * tienda con tokens (OAuth). Solo el superusuario, porque los correos de la
 * tienda salen a nombre de esa cuenta.
 */
class GoogleMailController extends Controller
{
    private const ESTADO = 'google_mail.estado';

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(self::puede(Auth::user()), 403);

            return $next($request);
        });
    }

    public static function puede($user): bool
    {
        try {
            return $user && method_exists($user, 'hasRole') && $user->hasRole(Superusuario::ROL);
        } catch (\Throwable) {
            return false;
        }
    }

    public function index()
    {
        $mailer = config('mail.default');

        return view('admin.google-mail.index', [
            'configurado' => GoogleCorreo::configurado(),
            'conectado' => GoogleCorreo::conectado(),
            'cuenta' => GoogleCorreo::cuenta(),
            'desde' => GoogleCorreo::conectadoDesde(),
            'error' => GoogleCorreo::error(),
            'urlRegreso' => GoogleCorreo::urlRegreso(),
            'mailer' => $mailer,
            'smtp' => filled(config('mail.mailers.smtp.username')) && filled(config('mail.mailers.smtp.password')),
            'correoPrueba' => Auth::user()->email,
        ]);
    }

    public function connect(Request $request)
    {
        if (!GoogleCorreo::configurado()) {
            flash()->error(__('Primero pon GOOGLE_MAIL_CLIENT_ID y GOOGLE_MAIL_CLIENT_SECRET en el .env.'));

            return redirect()->route('tienda.admin.google-mail.index');
        }

        $estado = Str::random(40);
        $request->session()->put(self::ESTADO, $estado);

        return redirect()->away(GoogleCorreo::urlAutorizar($estado));
    }

    public function callback(Request $request)
    {
        $esperado = $request->session()->pull(self::ESTADO);
        $volver = redirect()->route('tienda.admin.google-mail.index');

        if (!$esperado || !is_string($request->query('state')) || !hash_equals($esperado, $request->query('state'))) {
            flash()->error(__('La respuesta de Google no corresponde a esta conexión. Vuelve a intentarlo.'));

            return $volver;
        }
        if ($request->filled('error')) {
            flash()->warning(__('No se conectó: no se dio el permiso en Google.'));

            return $volver;
        }
        if (!is_string($request->query('code')) || $request->query('code') === '') {
            flash()->error(__('Google no envió el código de autorización.'));

            return $volver;
        }

        try {
            $cuenta = GoogleCorreo::conectar($request->query('code'));
        } catch (\Throwable $e) {
            report($e);
            flash()->error($e instanceof \RuntimeException ? $e->getMessage() : __('No se pudo conectar con Google.'));

            return $volver;
        }

        flash()->success(__('Listo: los correos de la tienda se enviarán con :cuenta usando tokens de Google.', ['cuenta' => $cuenta]));

        return $volver;
    }

    public function disconnect()
    {
        GoogleCorreo::desconectar();
        flash()->success(__('Gmail desconectado. Los correos se enviarán por el SMTP (contraseña de aplicación).'));

        return redirect()->route('tienda.admin.google-mail.index');
    }

    /** Envía un correo de prueba al administrador, directo por Gmail con token (sin respaldo) */
    public function test()
    {
        $volver = redirect()->route('tienda.admin.google-mail.index');
        if (!GoogleCorreo::conectado()) {
            flash()->error(__('Gmail no está conectado.'));

            return $volver;
        }

        $para = Auth::user()->email;
        try {
            Mail::mailer('gmail')->raw(
                __('Hola, este es un correo de prueba de :tienda enviado con Gmail usando tokens de Google (OAuth). Si lo recibes, la conexión funciona.', ['tienda' => config('mail.from.name')]),
                fn ($m) => $m->to($para)->subject(__('Prueba de correo con Gmail (tokens) - :tienda', ['tienda' => config('mail.from.name')]))
            );
        } catch (\Throwable $e) {
            report($e);
            flash()->error(__('No se pudo enviar: :error', ['error' => Str::limit($e->getMessage(), 200)]));

            return $volver;
        }

        flash()->success(__('Correo de prueba enviado a :correo con Gmail (tokens).', ['correo' => $para]));

        return $volver;
    }
}
