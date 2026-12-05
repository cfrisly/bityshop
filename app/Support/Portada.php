<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Vanilo\Product\Models\ProductProxy;

/**
 * Página de inicio: carrusel de categorías (círculos con imagen).
 * Usa las categorías principales activas. La imagen es la que se le subió a la categoría en el admin;
 * si no tiene, la de un producto activo de esa categoría o de sus subcategorías; si tampoco, su inicial.
 */
class Portada
{
    /** @return Collection<int, object{nombre: string, url: string, imagen: ?string, inicial: string}> */
    public static function categorias(): Collection
    {
        // 10 minutos: evita una consulta por categoría en cada visita a la página de inicio
        return collect(\Illuminate\Support\Facades\Cache::remember('portada.categorias.' . app()->getLocale(), 600, fn () => self::calcular()->all()));
    }

    /**
     * Si todavía no se subieron banners, el carrusel se arma solo con productos:
     * los de mayor descuento (con foto) y, si faltan, los más nuevos. Máximo 5.
     */
    public static function productosParaCarrusel(int $max = 5): Collection
    {
        $base = fn () => ProductProxy::actives()->where('price', '>', 0)->whereHas('media')->with('media')
            ->tap(fn ($q) => Existencias::conExistencias($q));

        $ofertas = $base()->whereColumn('original_price', '>', 'price')
            ->orderByRaw('(original_price - price) / original_price DESC')->limit($max)->get();
        $nuevos = $base()->whereNotIn('id', $ofertas->pluck('id'))->latest('id')->limit($max - $ofertas->count())->get();

        return $ofertas->concat($nuevos)->values();
    }

    /** Banners laterales automáticos (si no se subieron): Ofertas y Lo + nuevo, con la foto de un producto */
    public static function lateralesAutomaticos(Collection $productos): Collection
    {
        $oferta = $productos->first(fn ($p) => $p->original_price > $p->price);
        $nuevo = $productos->reject(fn ($p) => $p === $oferta)->first() ?? $productos->first();

        return collect([
            (object) ['titulo' => __('Ofertas especiales'), 'texto' => __('Precios bajos por tiempo limitado'), 'url' => route('product.ofertas'), 'producto' => $oferta ?? $nuevo, 'color' => 'rojo'],
            (object) ['titulo' => __('Lo + nuevo'), 'texto' => __('Recién llegados a la tienda'), 'url' => route('product.nuevo'), 'producto' => $nuevo, 'color' => 'verde'],
        ]);
    }

    private static function calcular(): Collection
    {
        $raices = MenuCategorias::arbol()->flatMap(fn ($taxonomy) => $taxonomy->raices);

        return $raices->map(function ($taxon) {
            $imagen = $taxon->hasImage() ? $taxon->getImageUrl('thumbnail') : self::imagenDeProducto($taxon);

            return (object) [
                'nombre' => $taxon->name,
                'url' => route('product.category', [$taxon->taxonomy->slug ?? $taxon->taxonomy->name, $taxon]),
                'imagen' => $imagen,
                'inicial' => mb_strtoupper(mb_substr($taxon->name, 0, 1)),
            ];
        })->values();
    }

    private static function imagenDeProducto($taxon): ?string
    {
        $ids = self::conDescendientes($taxon);
        $producto = ProductProxy::actives()
            ->whereHas('taxons', fn ($q) => $q->whereIn('taxons.id', $ids))
            ->whereHas('media')
            ->with('media')
            ->latest('id')
            ->first();

        return $producto?->getThumbnailUrl();
    }

    private static function conDescendientes($taxon): array
    {
        $ids = [$taxon->id];
        foreach ($taxon->children as $hijo) {
            $ids = array_merge($ids, self::conDescendientes($hijo));
        }

        return $ids;
    }
}
