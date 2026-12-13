<?php

namespace App\Http\Controllers\Admin;

use App\Models\CuponPersonal;
use Vanilo\Admin\Http\Controllers\PromotionController as Base;
use Vanilo\Promotion\Models\PromotionProxy;

/**
 * Admin → Promociones sin las promociones internas de los cupones personales
 * (esas se ven y se administran en Admin → Tienda → Cupones personales).
 */
class PromotionController extends Base
{
    public function index()
    {
        $internas = CuponPersonal::whereNotNull('promotion_id')->select('promotion_id');

        return view('vanilo::promotion.index', [
            'promotions' => PromotionProxy::with(['actions', 'rules'])->whereNotIn('id', $internas)->orderBy('priority')->paginate(100),
            'ocultas' => CuponPersonal::whereNotNull('promotion_id')->count(),
        ]);
    }
}
