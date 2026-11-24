<?php

namespace App\Http\Middleware;

use App\Support\Superusuario;
use App\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Konekt\Acl\Models\RoleProxy;

/**
 * Solo un superusuario puede cambiar roles y permisos, o tocar la cuenta de un superusuario.
 * Sin esto, cualquiera con permiso de editar usuarios se podía hacer superusuario.
 */
class ProtegerSuperusuario
{
    public function handle(Request $request, Closure $next)
    {
        $actor = Auth::user();
        if (!$actor || $request->isMethodSafe() || $actor->hasRole(Superusuario::ROL)) {
            return $next($request);
        }

        $ruta = (string) $request->route()?->getName();
        if (str_starts_with($ruta, 'appshell.role.')) {
            abort(403, __('Solo un superusuario puede cambiar roles y permisos.'));
        }
        if (str_starts_with($ruta, 'appshell.user.')) {
            $this->revisarUsuario($request, $ruta);
        }
        if (str_starts_with($ruta, 'appshell.invitation.') && $this->rolesPedidos($request) !== []) {
            abort(403, __('Solo un superusuario puede asignar roles.'));
        }

        return $next($request);
    }

    private function revisarUsuario(Request $request, string $ruta): void
    {
        $param = $request->route('user');
        $usuario = is_object($param) ? $param : ($param !== null ? User::find($param) : null);

        if ($usuario && $usuario->hasRole(Superusuario::ROL)) {
            abort(403, __('Solo un superusuario puede cambiar la cuenta de otro superusuario.'));
        }
        if ($ruta === 'appshell.user.store' && $this->rolesPedidos($request) !== []) {
            abort(403, __('Solo un superusuario puede asignar roles.'));
        }
        // Al editar, los roles tienen que quedar iguales (el formulario los envía siempre)
        if ($ruta === 'appshell.user.update' && $usuario
            && $this->rolesPedidos($request) !== $usuario->roles()->pluck('name')->sort()->values()->all()) {
            abort(403, __('Solo un superusuario puede asignar roles.'));
        }
    }

    /** Nombres de los roles que trae el formulario (las claves pueden ser id o nombre) */
    private function rolesPedidos(Request $request): array
    {
        $claves = array_map('strval', array_keys((array) $request->input('roles', [])));

        return collect($claves)
            ->map(fn ($c) => (ctype_digit($c) ? RoleProxy::find((int) $c)?->name : null) ?? $c)
            ->unique()->sort()->values()->all();
    }
}
