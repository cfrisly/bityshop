<?php

use App\Support\ClienteDeUsuario;
use App\User;
use Illuminate\Database\Migrations\Migration;

/**
 * Los clientes que se registraron antes y todavía no llenaron sus datos no
 * aparecían en Admin → Clientes: se les crea su cliente (o se enlaza el que
 * ya exista con su correo). No toca a las cuentas del personal.
 */
return new class extends Migration {
    public function up(): void
    {
        User::whereNull('customer_id')->get()
            ->reject(fn (User $u) => $u->type?->isAdmin())
            ->each(fn (User $u) => ClienteDeUsuario::asegurar($u));
    }

    public function down(): void
    {
        // No se borran clientes: pueden tener direcciones o pedidos
    }
};
