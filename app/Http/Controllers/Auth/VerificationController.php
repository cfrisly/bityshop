<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\VerifiesEmails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Verificación del correo al registrarse.
 *
 * - El enlace del correo funciona aunque se abra en otro navegador, en el
 *   celular o sin la sesión iniciada: la firma del enlace ya prueba que viene
 *   del correo del cliente. Por seguridad NO inicia sesión solo; si no hay
 *   sesión, manda al inicio de sesión con el aviso de que ya quedó verificado.
 * - La página "Verifica tu correo" pregunta cada pocos segundos si ya se
 *   verificó (por ejemplo, desde el celular) y entonces pasa sola a Mi cuenta.
 */
class VerificationController extends Controller
{
    use VerifiesEmails;

    protected $redirectTo = '/home';

    public function __construct()
    {
        $this->middleware('auth')->except('verify');
        $this->middleware('signed')->only('verify');
        $this->middleware('throttle:6,1')->only('verify', 'resend');
        $this->middleware('throttle:30,1')->only('status');
    }

    public function verify(Request $request)
    {
        $user = User::find($request->route('id'));

        if (!$user || !hash_equals((string) $request->route('hash'), sha1($user->getEmailForVerification()))) {
            // El correo de la cuenta cambió después de enviar el enlace
            return $this->salir($request, null, 'warning', __('Este enlace ya no es válido. Inicia sesión y pide un correo de verificación nuevo.'));
        }

        if (!$user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return $this->salir($request, $user, 'success', __('¡Listo! Tu correo quedó verificado.'));
    }

    /** ¿Ya verificó su correo? (lo pregunta la página de aviso cada pocos segundos) */
    public function status(Request $request)
    {
        $verificado = $request->user()->fresh()->hasVerifiedEmail();

        return response()->json([
            'verificado' => $verificado,
            'ir' => $verificado ? $this->redirectPath() : null, // relativa: sirve con localhost o 127.0.0.1
        ]);
    }

    private function salir(Request $request, ?User $user, string $tipo, string $mensaje)
    {
        $actual = Auth::user();

        // Con la sesión de ese mismo cliente: directo a Mi cuenta (completar datos)
        if ($user && $actual && $actual->getKey() === $user->getKey()) {
            return redirect($this->redirectPath())->with('verified', true)->with('status', $mensaje);
        }

        // Sin sesión: al inicio de sesión con el aviso
        if (!$actual) {
            return redirect()->route('login')->with('aviso', [$tipo, $mensaje . ($tipo === 'success' ? ' ' . __('Inicia sesión para continuar.') : '')]);
        }

        // Con la sesión de otra persona: se verificó esa cuenta, pero no se cambia de sesión
        return redirect($actual->hasVerifiedEmail() ? $this->redirectPath() : route('verification.notice'))
            ->with('aviso', [$tipo, $user ? __('Se verificó el correo :correo. Para usar esa cuenta, cierra esta sesión e inicia con ella.', ['correo' => $user->email]) : $mensaje]);
    }
}
