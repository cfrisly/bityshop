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
