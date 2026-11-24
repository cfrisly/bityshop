<?php

namespace App\Http\Controllers;

use App\Notifications\ConfirmarCorreoNuevo;
use App\Notifications\CorreoCambiado;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

/** Cambio de correo: el nuevo se usa solo después de confirmarlo desde ese correo */
class EmailChangeController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'verified']);
        $this->middleware('signed')->only('confirmar');
        $this->middleware('throttle:10,1');
    }

    public function confirmar(Request $request, $id, string $hash)
    {
        $user = $request->user();
        $nuevo = (string) $user->pending_email;
        $volver = redirect()->route('home', ['section' => 'profile']);

        if ((int) $id !== (int) $user->id || $nuevo === '' || !hash_equals(sha1($nuevo), $hash)) {
            return $volver->with('error', __('Ese enlace ya no es válido. Pide el cambio de correo otra vez.'));
        }
        if (User::withTrashed()->where('email', $nuevo)->where('id', '!=', $user->id)->exists()) {
            $user->forceFill(['pending_email' => null])->save();

            return $volver->with('error', __('Ese correo ya esta registrado por otro usuario.'));
        }

        $anterior = $user->email;
        DB::transaction(function () use ($user, $nuevo) {
            $user->correoConfirmado = true;
            $user->forceFill(['email' => $nuevo, 'email_verified_at' => now(), 'pending_email' => null])->save();
            $user->customer?->update(['email' => $nuevo]);
        });
        self::enviar($anterior, new CorreoCambiado($user->name));

        return $volver->with('success', __('Listo: tu correo ahora es :correo.', ['correo' => $nuevo]));
    }

    public function cancelar(Request $request)
    {
        $request->user()->forceFill(['pending_email' => null])->save();

        return redirect()->route('home', ['section' => 'profile'])->with('success', __('Se canceló el cambio de correo.'));
    }

    /** Guarda el correo nuevo como pendiente y le envía el enlace. Devuelve false si lo pidió demasiadas veces */
    public static function pedir(User $user, string $nuevo): bool
    {
        $clave = 'cambio-correo:' . $user->id;
        if (RateLimiter::tooManyAttempts($clave, 5)) {
            return false;
        }
        RateLimiter::hit($clave, 3600);
        $user->forceFill(['pending_email' => $nuevo])->save();
        self::enviar($nuevo, new ConfirmarCorreoNuevo($user, $nuevo));

        return true;
    }

    private static function enviar(string $correo, $aviso): void
    {
        try {
            Notification::route('mail', $correo)->notify($aviso);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
