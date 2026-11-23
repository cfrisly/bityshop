<?php

namespace App\Factories;

use App\Support\TarjetasRegalo;
use Vanilo\Contracts\CheckoutSubject;
use Vanilo\Foundation\Factories\OrderFactory as VaniloOrderFactory;
use Vanilo\Order\Contracts\Order;
use Vanilo\Order\Contracts\OrderItem;

/**
 * Igual que la de Vanilo, pero las tarjetas de regalo del carrito pasan al pedido
 * con su monto y su nombre (Vanilo tomaría el precio del producto interno).
 */
class OrderFactory extends VaniloOrderFactory
{
    private const TARJETA = '__tarjeta_regalo';

    protected function convertCartItemsToDataArray(CheckoutSubject $cart)
    {
        $items = parent::convertCartItemsToDataArray($cart);
        $porId = $cart->getItems()->keyBy('id');

        foreach ($items as &$item) {
            $cartItem = $porId[$item['ref']] ?? null;
            if ($cartItem && TarjetasRegalo::esTarjeta($cartItem)) {
                $item[self::TARJETA] = [
                    'price' => (float) $cartItem->price,
                    'name' => TarjetasRegalo::nombreArticulo((float) $cartItem->price, (string) $cartItem->configuration['tarjeta_regalo']['recipient_name']),
                ];
            }
        }

        return $items;
    }

    protected function createItem(Order $order, array $item): OrderItem
    {
        $tarjeta = $item[self::TARJETA] ?? null;
        unset($item[self::TARJETA]);

        $orderItem = parent::createItem($order, $item);
        if ($tarjeta) {
            $orderItem->update($tarjeta);
        }

        return $orderItem;
    }
}
