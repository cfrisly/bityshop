<?php

namespace App\Support;

use App\Exceptions\SinExistencias;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Vanilo\Cart\Facades\Cart;
use Vanilo\Contracts\Stockable;

/**
 * Existencias de los productos: no se vende más de lo que hay.
 *
 * - Se descuentan al crear el pedido (bloqueando el producto, para que dos personas
 *   no puedan comprar la última unidad al mismo tiempo) y regresan si se cancela.
 * - Vender sin existencias ("backorder") solo si en el admin se puso una cantidad mayor que 0.
 *   Vacío significa que no se permite (para Vanilo sería ilimitado).
 */
class Existencias
{
    private const TABLA = 'stock_reservations';

    /** Unidades que se pueden vender (null = no lleva existencias, por ejemplo un método de envío) */
    public static function disponibles($producto): ?int
    {
        if (!$producto instanceof Stockable) {
            return null;
        }
        if (!self::seVende($producto)) {
            return 0;
        }

        return max(0, (int) floor((float) $producto->stock + max(0.0, (float) $producto->backorder)));
    }

    /** ¿Está activo y tiene precio? */
    private static function seVende($producto): bool
    {
        return (float) $producto->price > 0 && (!method_exists($producto, 'isActive') || $producto->isActive());
    }

    public static function hay($producto): bool
    {
        // Producto con variantes: basta con que una tenga existencias
        if (!$producto instanceof Stockable) {
            return !$producto->variants || $producto->variants->isEmpty() || $producto->variants->contains(fn ($v) => self::hay($v));
        }

        return self::disponibles($producto) > 0;
    }

    /** ¿Quedan tan pocas que conviene avisar? (config/tienda.php → existencias.pocas) */
    public static function quedanPocas($producto): bool
    {
        $disponibles = $producto instanceof Stockable ? self::disponibles($producto) : null;

        return $disponibles !== null && $disponibles > 0 && $disponibles < (int) config('tienda.existencias.pocas', 2);
    }

    /** Solo los productos que se pueden comprar (para los listados de la tienda) */
    public static function soloDisponibles(Collection $productos): Collection
    {
        return $productos->filter(fn ($p) => self::hay($p))->values();
    }

    /** Lo mismo, dentro de una consulta de productos */
    public static function conExistencias($query)
    {
        return $query->whereRaw('stock + COALESCE(backorder, 0) >= 1');
    }

    // ---------------------------------------------------------------- carrito

    /** Unidades de este producto que ya están en el carrito */
    public static function enCarrito($producto): int
    {
        return Cart::isEmpty() ? 0 : (int) Cart::getItems()
            ->filter(fn ($i) => $i->product_type === $producto->morphTypeName() && (int) $i->product_id === (int) $producto->getId())
            ->sum('quantity');
    }

    /** Quita del carrito los productos que ya no existen en la tienda. Devuelve cuántos quitó */
    public static function quitarBorrados(): int
    {
        $borrados = Cart::isEmpty() ? collect() : Cart::getItems()->filter(fn ($i) => $i->product === null);
        $borrados->each(fn ($i) => Cart::removeItem($i));

        return $borrados->count();
    }

    /**
     * Artículos del carrito que no se pueden comprar como están.
     * @return Collection [clave => ['nombre', 'pedidas', 'disponibles']]
     */
    public static function faltantes(bool $bloquear = false): Collection
    {
        if (Cart::isEmpty()) {
            return collect();
        }

        return Cart::getItems()
            ->reject(fn ($i) => TarjetasRegalo::esTarjeta($i))
            ->groupBy(fn ($i) => self::clave($i))
            // Siempre en el mismo orden, para que dos compras no se bloqueen entre sí
            ->sortKeys()
            ->map(function ($items) use ($bloquear) {
                $producto = $items->first()->product;
                if (!$producto) {
                    return ['nombre' => __('Un producto que ya no existe'), 'pedidas' => (int) $items->sum('quantity'), 'disponibles' => 0];
                }
                // Se lee de la base: el carrito puede tener el dato viejo en memoria
                $actual = $producto->newQuery()->whereKey($producto->getKey())->when($bloquear, fn ($q) => $q->lockForUpdate())->first();
                $disponibles = $actual ? self::disponibles($actual) : 0;

                return ['nombre' => $producto->getName(), 'pedidas' => (int) $items->sum('quantity'), 'disponibles' => $disponibles];
            })
            ->filter(fn ($f) => $f['disponibles'] !== null && $f['pedidas'] > $f['disponibles']);
    }

    public static function clave($item): string
    {
        return $item->product_type . ':' . str_pad((string) $item->product_id, 12, '0', STR_PAD_LEFT);
    }

    public static function mensaje(Collection $faltantes): string
    {
        return $faltantes->map(fn ($f) => $f['disponibles'] > 0
            ? __('De ":producto" solo quedan :n.', ['producto' => $f['nombre'], 'n' => $f['disponibles']])
            : __('Ya no hay existencias de ":producto".', ['producto' => $f['nombre']]))->implode(' ');
    }

    /** Crea el pedido solo si alcanza para todo; si no, no se crea ni se descuenta nada */
    public static function vender(callable $crearPedido)
    {
        return DB::transaction(function () use ($crearPedido) {
            $faltantes = self::faltantes(true);
            if ($faltantes->isNotEmpty()) {
                throw new SinExistencias(self::mensaje($faltantes));
            }
            $pedido = $crearPedido();
            self::descontar($pedido);

            return $pedido;
        });
    }

    // ---------------------------------------------------------------- pedidos

    /** Descuenta las existencias de un pedido (cada artículo una sola vez) */
    public static function descontar($pedido): void
    {
        DB::transaction(function () use ($pedido) {
            $items = $pedido->items()->get()->sortBy(fn ($i) => self::clave($i));
            foreach ($items as $item) {
                $clase = Relation::getMorphedModel($item->product_type) ?? $item->product_type;
                if (TarjetasRegalo::esTarjeta($item) || !is_a($clase, Stockable::class, true)) {
                    continue;
                }
                $producto = $clase::query()->whereKey($item->product_id)->lockForUpdate()->first();
                if (!$producto || $producto->sku === TarjetasRegalo::SKU) {
                    continue;
                }
                $reserva = DB::table(self::TABLA)->where('order_item_id', $item->id)->lockForUpdate()->first();
                if ($reserva && $reserva->returned_at === null) {
                    continue; // ya se descontó
                }
                $alcanza = (float) $producto->stock + max(0.0, (float) $producto->backorder);
                if ((float) $item->quantity > $alcanza) {
                    throw new SinExistencias(self::mensaje(collect([['nombre' => $item->name, 'disponibles' => max(0, (int) floor($alcanza))]])));
                }
                // Directo en la base: otros datos del producto en memoria no se tocan
                $clase::query()->whereKey($producto->getKey())->decrement('stock', $item->quantity);
                DB::table(self::TABLA)->updateOrInsert(['order_item_id' => $item->id], [
                    'order_id' => $pedido->id,
                    'product_type' => $item->product_type,
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                    'returned_at' => null,
                    'created_at' => $reserva->created_at ?? now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    /** Pedido cancelado: regresa lo que descontó, una sola vez */
    public static function devolver($pedido): void
    {
        DB::transaction(function () use ($pedido) {
            $reservas = DB::table(self::TABLA)->where('order_id', $pedido->id)->whereNull('returned_at')
                ->orderBy('product_type')->orderBy('product_id')->lockForUpdate()->get();
            foreach ($reservas as $r) {
                $clase = Relation::getMorphedModel($r->product_type) ?? $r->product_type;
                $clase::query()->whereKey($r->product_id)->increment('stock', $r->quantity);
                DB::table(self::TABLA)->where('id', $r->id)->update(['returned_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    /** Sigue los cambios de estado de los pedidos, los haga el cliente o el administrador */
    public static function seguirPedidos(string $clase): void
    {
        $clase::updating(function ($pedido) {
            if (!$pedido->isDirty('status')) {
                return;
            }
            $antes = (string) $pedido->getRawOriginal('status');
            $ahora = $pedido->status->value();
            if ($antes !== 'cancelled' && $ahora === 'cancelled') {
                self::devolver($pedido);
            } elseif ($antes === 'cancelled' && $ahora !== 'cancelled') {
                // Se reactiva: si ya no hay existencias, no se permite
                self::descontar($pedido);
            }
        });

        $clase::updated(function ($pedido) {
            if ($pedido->wasChanged('status') && (string) ($pedido->getPrevious()['status'] ?? '') === 'cancelled') {
                TarjetasRegalo::alReactivarPedido($pedido);
            }
        });

        // Un pedido que se borra sin haberse completado ya no se va a entregar
        $clase::deleting(function ($pedido) {
            if (in_array($pedido->status->value(), ['pending', 'processing'], true)) {
                self::devolver($pedido);
            }
        });
    }
}
