<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Entregas;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Vanilo\Order\Models\OrderProxy;

/** Admin → Pedido → Envío y entrega: registra cada paso (ver App\Support\Entregas) */
class EntregaController extends Controller
{
    public function store(Request $request, $order)
    {
        // La ruta ya trae el pedido (Vanilo enlaza {order}); por si acaso llega solo el número
        $order = $order instanceof \Illuminate\Database\Eloquent\Model ? $order : OrderProxy::findOrFail($order);
        $accion = (string) $request->input('accion');
        $resumen = Entregas::resumen($order);
        $cobra = $accion === Entregas::ENTREGADO && $resumen['aCobrar'] > 0;

        $reglas = [
            'accion' => ['required', Rule::in(array_keys(Entregas::ETAPAS))],
            'nota' => [in_array($accion, [Entregas::NO_ENTREGADO, Entregas::CANCELADO], true) ? 'required' : 'nullable', 'string', 'max:500'],
        ];
        if ($accion === Entregas::EN_RUTA) {
            $reglas['mensajeria'] = ['required', 'string', 'max:100'];
            $reglas['guia'] = ['nullable', 'string', 'max:100'];
            $reglas['fecha_estimada'] = ['nullable', 'date', 'after_or_equal:today'];
        }
        if ($cobra || $accion === Entregas::LIQUIDADO) {
            $reglas['monto'] = ['required', 'numeric', 'min:0', 'max:1000000'];
            $reglas['comision'] = ['nullable', 'numeric', 'min:0', 'max:1000000'];
        }
        $data = $request->validate($reglas, [
            'nota.required' => $accion === Entregas::CANCELADO ? __('Escribe por qué se cancela.') : __('Escribe qué pasó (por ejemplo: no estaba en casa, dirección equivocada).'),
            'mensajeria.required' => __('Indica quién lleva el pedido (mensajería o repartidor).'),
            'monto.required' => $cobra ? __('Escribe cuánto cobró la mensajería.') : __('Escribe cuánto depositó la mensajería.'),
            'fecha_estimada.after_or_equal' => __('La fecha estimada no puede ser anterior a hoy.'),
        ]);

        // Si cobró otra cantidad, que quede explicado
        if ($cobra && abs((float) $data['monto'] - $resumen['aCobrar']) > 0.009 && blank($data['nota'] ?? null)) {
            return back()->withInput()->withErrors(['nota' => __('Cobró :cobrado y el total era :total: explica la diferencia en la nota.', [
                'cobrado' => 'Q' . number_format((float) $data['monto'], 2), 'total' => 'Q' . number_format($resumen['aCobrar'], 2),
            ])]);
        }

        Entregas::registrar($order, $accion, $data, $request->user());
        flash()->success(__('Pedido :numero: :paso.', ['numero' => $order->number, 'paso' => Entregas::nombre($accion)]));

        return redirect()->route('vanilo.admin.order.show', $order);
    }
}
