<?php

namespace App\Http\Controllers;

use App\Models\Seller;
use App\Notifications\SolicitudVendedor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

/**
 * Mi cuenta → Vender en la tienda: el cliente envía su solicitud para ser vendedor.
 * Si se la rechazaron, puede corregirla y enviarla otra vez.
 */
class SolicitudVendedorController extends Controller
{
    public function __construct()
    {
        $this->middleware(['auth', 'verified']);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $volver = redirect()->route('home', ['section' => 'vender']);

        if ($user->type?->isAdmin()) {
            return $volver->with('error', __('Las cuentas del personal de la tienda no pueden ser vendedores.'));
        }
        $actual = Seller::de($user);
        if ($actual && !$actual->rechazado()) {
            return $volver->with('error', $actual->pendiente() ? __('Tu solicitud ya está en revisión.') : __('Ya eres vendedor.'));
        }

        $datos = $request->validate([
            'business_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+()\- ]+$/'],
            'tax_nr' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'min:10', 'max:1000'],
            'acepto' => ['accepted'],
        ], [
            'phone.regex' => __('El teléfono solo puede tener números, espacios, guiones, paréntesis y +.'),
            'acepto.accepted' => __('Confirma que tus datos son correctos y que la tienda puede revisar tu solicitud.'),
        ], [
            'business_name' => __('nombre del negocio'), 'phone' => __('teléfono'), 'tax_nr' => __('NIT'),
            'address' => __('dirección'), 'description' => __('qué quieres vender'),
        ]);
        unset($datos['acepto']);

        $vendedor = $actual ?? new Seller(['user_id' => $user->id, 'created_by' => $user->id]);
        $vendedor->forceFill($datos + [
            'status' => Seller::PENDIENTE,
            'is_active' => false,
            'updated_by' => $user->id,
            'reviewed_at' => null,
            'reviewed_by' => null,
            'rejection_reason' => null,
        ])->save();

        // Aviso a quienes pueden aprobarla
        try {
            $revisores = \App\User::where('is_active', true)->where('id', '!=', $user->id)->get()
                ->filter(function ($u) {
                    try {
                        return $u->type?->isAdmin() && $u->can('edit sellers');
                    } catch (\Throwable) {
                        return false;
                    }
                });
            if ($revisores->isNotEmpty()) {
                Notification::send($revisores, new SolicitudVendedor($vendedor->setRelation('user', $user), 'nueva'));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $volver->with('success', __('¡Listo! Enviamos tu solicitud. Te avisaremos por correo cuando la revisemos.'));
    }
}
