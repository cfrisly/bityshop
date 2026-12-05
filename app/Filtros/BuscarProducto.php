<?php

namespace App\Filtros;

use App\Http\Controllers\Admin\ProductController;
use Illuminate\Database\Eloquent\Builder;
use Konekt\AppShell\Filters\Generic\PartialMatch;

/** Admin → Productos: «buscar» por nombre o código (SKU) en un solo campo */
class BuscarProducto extends PartialMatch
{
    public function __construct()
    {
        parent::__construct('buscar', __('Buscar'));
        $this->displayAsTextField();
        $this->setPlaceholder(__('Nombre o código'));
    }

    public function apply(Builder $query, $criteria): Builder
    {
        $buscar = ProductController::limpiar($criteria);

        return $buscar === '' ? $query : ProductController::filtrar($query, $buscar);
    }
}
