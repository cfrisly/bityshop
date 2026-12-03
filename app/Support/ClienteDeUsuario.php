<?php

namespace App\Support;

use Konekt\Customer\Models\CustomerProxy;
use Konekt\Customer\Models\CustomerTypeProxy;

/**
 * Cada usuario de la tienda (no del personal) tiene su "Cliente" (Admin → Clientes),
 * que es donde se guardan nombre, teléfono, NIT y direcciones.
 *
 * Se crea en cuanto se registra (con correo, Google o Facebook), así aparece de
 * inmediato en Admin → Clientes; luego se completa en Mi perfil.
 */
class ClienteDeUsuario
{
    /** Devuelve el cliente del usuario; si no tiene, usa uno con su correo o crea uno nuevo */
    public static function asegurar($user)
    {
        $customer = $user->customer_id ? CustomerProxy::find($user->customer_id) : null;

        if (!$customer) {
            $customer = CustomerProxy::where('email', $user->email)->first();
        }

        if (!$customer) {
            $partes = preg_split('/\s+/', trim((string) $user->name), 2);
            $customer = CustomerProxy::create([
                'type' => CustomerTypeProxy::create('individual'),
                'email' => $user->email,
                'firstname' => $partes[0] ?? '',
                'lastname' => $partes[1] ?? '',
            ]);
        }

        if ($user->customer_id != $customer->id) {
            $user->forceFill(['customer_id' => $customer->id])->saveQuietly();
        }

        return $customer;
    }
}
