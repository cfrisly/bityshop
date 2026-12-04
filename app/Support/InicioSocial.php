<?php

namespace App\Support;

use App\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lo que comparten "Inicia sesión con Google" y "con Facebook":
 *
 * - Si la cuenta de la red social ya está enlazada, entra a esa cuenta.
 * - Si el correo ya tiene cuenta en la tienda, se enlaza y entra.
 * - Si no, se crea la cuenta de cliente con el correo verificado (la red social
 *   ya lo confirmó) y pasa a Mi cuenta para completar sus datos.
 * - Las cuentas del personal siguen entrando solo con contraseña.
 * - Las cuentas desactivadas no pueden entrar.
 */
class InicioSocial
{
    /**
     * @param string $campo columna con el id de la red social (google_id, facebook_id)
     * @param string $red   nombre para los mensajes (Google, Facebook)
     */
    public static function entrar(Request $request, string $campo, string $red, string $id, string $correo, ?string $nombre, bool $recordar = false): RedirectResponse
    {
        $correo = mb_strtolower(trim($correo));
        Historial::$metodo = $red; // el historial anota "con Google" / "con Facebook"
        $nombre = trim((string) $nombre) ?: Str::before($correo, '@');

        $user = User::where($campo, $id)->first()
            ?? User::whereRaw('lower(email) = ?', [$correo])->first();

        if ($user) {
            if ($user->type?->isAdmin()) {
                return self::error(__('Las cuentas del personal entran con su correo y contraseña.'));
            }
            if (!$user->is_active) {
                return self::error(__('Tu cuenta está desactivada. Escríbenos si crees que es un error.'));
            }
            if ($user->{$campo} && $user->{$campo} !== $id) {
                return self::error(__('Este correo ya está enlazado con otra cuenta de :red.', ['red' => $red]));
            }

            $user->forceFill(array_filter([
                $campo => $user->{$campo} ? null : $id,
                // Si el correo de la red social es el de la cuenta, ya está confirmado que es suyo
                'email_verified_at' => !$user->hasVerifiedEmail() && mb_strtolower($user->email) === $correo ? now() : null,
            ]))->save();
        } else {
            if (User::onlyTrashed()->whereRaw('lower(email) = ?', [$correo])->exists()) {
                return self::error(__('Este correo pertenece a una cuenta eliminada. Escríbenos para recuperarla.'));
            }

            $user = DB::transaction(function () use ($nombre, $correo, $campo, $id) {
                $nuevo = User::create([
                    'name' => Str::limit($nombre, 250, ''),
                    'email' => $correo,
                    // Contraseña al azar: si un día quiere entrar con correo, usa «¿Olvidaste tu contraseña?»
                    'password' => bcrypt(Str::random(40)),
                ]);
                $nuevo->forceFill([$campo => $id, 'email_verified_at' => now()])->save();

                return $nuevo;
            });
        }

        Auth::login($user, $recordar);
        $request->session()->regenerate();

        return redirect()->intended('/home');
    }

    public static function error(string $mensaje, string $tipo = 'warning'): RedirectResponse
    {
        // Queda en storage/logs/laravel.log para saber por qué no entró alguien
        \Illuminate\Support\Facades\Log::notice('Inicio con Google/Facebook rechazado: ' . $mensaje, ['ip' => request()->ip()]);

        return redirect()->route('login')->with('aviso', [$tipo, $mensaje]);
    }
}
