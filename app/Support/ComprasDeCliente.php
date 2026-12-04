<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Konekt\Customer\Models\CustomerProxy;
use Konekt\Customer\Models\CustomerPurchaseProxy;
use Vanilo\Order\Models\OrderProxy;
use Vanilo\Order\Models\OrderStatus;

/**
 * Compras del cliente (Admin → Clientes → detalle):
 * - Cada pedido Completado es una compra (gráfica «Compras», valor total y última compra).
 * - Si el pedido se cancela, la compra se quita.
 * - El pedido es del cliente si tiene su customer_id o lo hizo su cuenta de usuario.
 */
class ComprasDeCliente
{
    /** Todos los pedidos del cliente, lo más nuevo primero */
    public static function pedidos($customer): Builder
    {
        $usuarios = \App\User::withTrashed()->where('customer_id', $customer->id)->pluck('id');

        return OrderProxy::query()
            ->where(fn ($q) => $q->where('customer_id', $customer->id)->orWhereIn('user_id', $usuarios))
            ->orderByDesc('created_at')->orderByDesc('id');
    }

    /** De qué cliente es el pedido */
    public static function clienteDe($order)
    {
        if ($order->customer_id) {
            return CustomerProxy::find($order->customer_id);
        }
        $user = $order->user_id ? \App\User::withTrashed()->find($order->user_id) : null;

        return $user?->customer_id ? CustomerProxy::find($user->customer_id) : null;
    }

    /** Pedido completado → compra; cualquier otro estado → no es compra */
    public static function sincronizar($order, bool $borrado = false): void
    {
        $cliente = self::clienteDe($order);
        $existente = CustomerPurchaseProxy::where('purchasable_type', $order->getMorphClass())->where('purchasable_id', $order->id)->get();
        $anteriores = $existente->pluck('customer_id');

        if ($cliente && !$borrado && self::esCompra($order)) {
            $compra = $existente->first() ?? CustomerPurchaseProxy::make();
            $compra->forceFill([
                'customer_id' => $cliente->id,
                'purchase_date' => ($order->ordered_at ?? $order->created_at)?->toDateString(),
                'purchase_value' => $order->total(),
                'currency' => $order->currency,
                'purchasable_type' => $order->getMorphClass(),
                'purchasable_id' => $order->id,
            ])->save();
            $existente->slice(1)->each->delete();
        } else {
            $existente->each->delete();
        }

        foreach ($anteriores->push($cliente?->id)->filter()->unique() as $id) {
            self::recalcular(CustomerProxy::find($id));
        }
    }

    /** Valor total del cliente y fecha de su última compra */
    public static function recalcular($customer): void
    {
        if (!$customer) {
            return;
        }
        $compras = CustomerPurchaseProxy::where('customer_id', $customer->id);
        $customer->forceFill([
            'ltv' => (float) (clone $compras)->sum('purchase_value'),
            'last_purchase_at' => (clone $compras)->max('purchase_date'),
        ])->saveQuietly();
    }

    private static function esCompra($order): bool
    {
        $estado = $order->status instanceof OrderStatus ? $order->status->value() : (string) $order->status;

        return $estado === OrderStatus::COMPLETED && !(method_exists($order, 'trashed') && $order->trashed());
    }
}
