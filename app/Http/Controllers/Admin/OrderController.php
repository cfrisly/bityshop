<?php

namespace App\Http\Controllers\Admin;

use Vanilo\Admin\Contracts\Requests\UpdateOrder;
use Vanilo\Admin\Http\Controllers\OrderController as VaniloOrderController;
use Vanilo\Order\Contracts\Order;

/**
 * Pedidos en el admin. El estado ya no se cambia a mano: avanza en orden con el panel
 * «Envío y entrega» (Recibido → Preparando → En ruta → Entregado), así no se salta pasos.
 * Los datos de facturación y la dirección de envío se siguen modificando como siempre.
 */
class OrderController extends VaniloOrderController
{
    public function update(Order $order, UpdateOrder $request)
    {
        if ($request->has('status') && $request->input('status') !== $order->status->value()) {
            flash()->warning(__('El estado del pedido no se cambia a mano: usa los pasos del panel «Envío y entrega», en orden.'));

            return redirect()->route('vanilo.admin.order.show', $order);
        }

        return parent::update($order, $request);
    }
}
