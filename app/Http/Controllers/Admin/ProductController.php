<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Konekt\AppShell\Filters\Filters;
use Konekt\AppShell\Filters\Generic\ExactMatch;
use Vanilo\Admin\Filters\ChannelsFilter;
use Vanilo\Admin\Filters\ProductSorter;
use Vanilo\Admin\Http\Controllers\ProductController as Base;
use Vanilo\Product\Models\ProductStateProxy;
use Vanilo\Support\Features;

/**
 * Admin → Productos con buscador visible: por nombre o por código (SKU) en un solo campo.
 * Con varias palabras («audífonos jbl») cada una tiene que aparecer en el nombre o en el código.
 * En los productos con variantes también busca en el nombre y código de sus variantes.
 * El resto (estado, orden, permisos) sigue siendo el de Vanilo.
 */
class ProductController extends Base
{
    public function index(Request $request)
    {
        // El buscador es un filtro más de Vanilo (ver getFilters): se aplica con ?buscar=
        $buscar = self::limpiar($request->query('buscar'));
        $buscar === '' ? $request->query->remove('buscar') : $request->query->set('buscar', $buscar);

        $respuesta = parent::index($request);
        if ($respuesta instanceof \Illuminate\Contracts\View\View) {
            $respuesta->with('buscar', $buscar);
        }

        return $respuesta;
    }

    protected function getFilters(): Filters
    {
        // Nombre y SKU por separado se reemplazan por el buscador (busca en los dos)
        $filters = [
            new ExactMatch('state', __('State'), [null => __('Any state')] + ProductStateProxy::choices()),
        ];
        if (Features::isMultiChannelEnabled()) {
            $filters[] = new ChannelsFilter();
        }
        $filters[] = new ProductSorter();
        $filters[] = new \App\Filtros\BuscarProducto();

        return Filters::make($filters);
    }

    public static function limpiar($texto): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $texto)), 0, 100);
    }

    /** Cada palabra tiene que aparecer en el nombre o en el código (también de sus variantes) */
    public static function filtrar(Builder $consulta, string $buscar): Builder
    {
        foreach (array_slice(explode(' ', $buscar), 0, 5) as $palabra) {
            if ($palabra === '') {
                continue;
            }
            $like = '%' . addcslashes($palabra, '%_\\') . '%';
            $consulta->where(function (Builder $q) use ($like, $consulta) {
                $q->where('name', 'like', $like);
                if ($consulta->getModel()->getTable() === 'master_products') {
                    $q->orWhereHas('variants', fn ($v) => $v->where('sku', 'like', $like)->orWhere('name', 'like', $like));
                } else {
                    $q->orWhere('sku', 'like', $like);
                }
            });
        }

        return $consulta;
    }
}
