<?php

namespace Tests\Support;

use Vanilo\Order\Contracts\Order;
use Vanilo\Order\Events\OrderProcessingStarted;
use Vanilo\Order\Events\OrderStateChangedToPending;
use Vanilo\Order\Events\OrderWasCancelled;
use Vanilo\Order\Events\OrderWasCompleted;
use Vanilo\Order\Events\OrderWasWithdrawn;
use Vanilo\Order\Models\OrderProxy;
use Vanilo\Order\Models\OrderStatus;

/**
 * Cambia el estado de un pedido igual que la tienda por dentro (estado + evento), para probar las reglas
 * de tarjetas de regalo e inventario en cualquier transición. En el admin ya no hay menú «Actualizar
 * estado»: el pedido avanza con el panel «Envío y entrega».
 */
trait CambiaEstadoPedido
{
    protected function cambiarEstado(int|Order $order, string $estado): void
    {
        $order = $order instanceof Order ? $order->fresh() : OrderProxy::findOrFail($order);
        if ($order->status->value() === $estado) {
            return;
        }
        try {
            $order->update(['status' => $estado]);
        } catch (\Exception) {
            return; // la tienda lo rechazó (p. ej. reactivar sin existencias)
        }
        $evento = match ($estado) {
            OrderStatus::CANCELLED => new OrderWasCancelled($order),
            OrderStatus::COMPLETED => new OrderWasCompleted($order),
            OrderStatus::PROCESSING => new OrderProcessingStarted($order),
            OrderStatus::PENDING => new OrderStateChangedToPending($order),
            OrderStatus::WITHDRAWN => new OrderWasWithdrawn($order),
            default => null,
        };
        if ($evento) {
            event($evento);
        }
    }
}
