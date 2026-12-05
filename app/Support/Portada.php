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
    /**
     * Todo lo que necesita la página de inicio. Si algo falla, devuelve null (y lo anota en el log)
     * para que la tienda siga mostrando los productos sin el carrusel, en vez de un error.
     */
    public static function datos(): ?array
    {
        try {
            [$principales, $laterales] = \App\Models\Banner::portada();
            // Sin banners subidos todavía: el carrusel y los laterales se arman solos con productos
            $productosCarrusel = ($principales->isEmpty() || $laterales->isEmpty()) ? self::productosParaCarrusel() : collect();
            $diapositivas = $principales->isNotEmpty() ? $principales : $productosCarrusel;
            $lateralesAuto = ($laterales->isEmpty() && $productosCarrusel->isNotEmpty()) ? self::lateralesAutomaticos($productosCarrusel) : collect();

            return [
                'laterales' => $laterales,
                'diapositivas' => $diapositivas,
                'lateralesAuto' => $lateralesAuto,
                'hayLaterales' => $laterales->isNotEmpty() || $lateralesAuto->isNotEmpty(),
                'categoriasPortada' => self::categorias(),
            ];
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @return Collection<int, object{nombre: string, url: string, imagen: ?string, inicial: string}> */
    public static function categorias(): Collection
    {
        // 10 minutos: evita consultas en cada visita a la página de inicio
        $clave = 'portada.categorias.' . app()->getLocale();
        $guardadas = \Illuminate\Support\Facades\Cache::get($clave);
        $validas = is_array($guardadas) && collect($guardadas)->every(fn ($c) => is_object($c) && isset($c->nombre, $c->url));
        if (!$validas) {
            // Sin caché o con datos dañados: se vuelve a calcular
            $guardadas = self::calcular()->all();
            \Illuminate\Support\Facades\Cache::put($clave, $guardadas, 600);
        }

        return collect($guardadas);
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
        // La imagen propia de cada categoría, en una sola consulta
        (new \Illuminate\Database\Eloquent\Collection($raices->all()))->loadMissing('media');
        $fotos = self::imagenesDeProductos($raices->reject(fn ($taxon) => $taxon->hasImage()));

        return $raices->map(fn ($taxon) => (object) [
            'nombre' => $taxon->name,
            'url' => route('product.category', [$taxon->taxonomy->slug ?? $taxon->taxonomy->name, $taxon]),
            'imagen' => $taxon->hasImage() ? $taxon->getImageUrl('thumbnail') : $fotos->get($taxon->id),
            'inicial' => mb_strtoupper(mb_substr($taxon->name, 0, 1)),
        ])->values();
    }

    /**
     * Foto del producto activo más nuevo de cada categoría (o de sus subcategorías).
     * Todo en 3 consultas, no 2 por categoría como antes.
     *
     * @return Collection<int, string> id de la categoría => url de la foto
     */
    private static function imagenesDeProductos(Collection $raices): Collection
    {
        if ($raices->isEmpty()) {
            return collect();
        }

        // Cada categoría (y sus subcategorías del árbol ya cargado) apunta a su categoría raíz
        $raizDe = [];
        foreach ($raices as $raiz) {
            foreach (self::conDescendientes($raiz) as $id) {
                $raizDe[$id] = $raiz->id;
            }
        }

        $producto = ProductProxy::modelClass();
        $tipo = (new $producto())->getMorphClass();
        $filas = \Illuminate\Support\Facades\DB::table('model_taxons')
            ->where('model_type', $tipo)
            ->whereIn('taxon_id', array_keys($raizDe))
            ->orderByDesc('model_id')
            ->get(['taxon_id', 'model_id']);

        // Productos activos con foto entre los candidatos
        $productos = ProductProxy::actives()->whereIn('id', $filas->pluck('model_id')->unique())
            ->whereHas('media')->with('media')->get()->keyBy('id');

        $fotos = collect();
        foreach ($filas as $fila) {
            $raiz = $raizDe[$fila->taxon_id];
            if (!$fotos->has($raiz) && $productos->has($fila->model_id)) {
                $fotos->put($raiz, $productos[$fila->model_id]->getThumbnailUrl());
            }
        }

        return $fotos;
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
