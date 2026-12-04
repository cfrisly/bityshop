<?php

use App\Support\ComprasDeCliente;
use Illuminate\Database\Migrations\Migration;
use Vanilo\Order\Models\OrderProxy;

/**
 * Admin → Clientes → «Compras» salía vacío: la tabla customer_purchases nunca se llenó.
 * Ahora cada pedido completado es una compra; aquí se pasan los pedidos que ya existían
 * (y se recalculan el valor total y la última compra de cada cliente).
 */
return new class extends Migration {
    public function up(): void
    {
        OrderProxy::query()->orderBy('id')->each(fn ($order) => ComprasDeCliente::sincronizar($order));
    }

    public function down(): void
    {
        // Las compras se pueden volver a calcular; no se borra nada
    }
};
