<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TableroPreferencia;
use App\Support\Tablero;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Tablero: indicadores y gráficas que se actualizan solas.
 * La página pide los datos a «datos» cada pocos segundos (lo elige cada usuario).
 */
class TableroController extends Controller
{
    public function index(Request $request)
    {
        $pref = TableroPreferencia::de($request->user());
        $periodo = array_key_exists((string) $request->query('periodo'), Tablero::PERIODOS) ? $request->query('periodo') : $pref['periodo'];

        return view('admin.tablero.index', [
            'pref' => $pref,
            'periodo' => $periodo,
            'datos' => Tablero::datos($request->user(), $periodo, $pref['secciones']),
        ]);
    }

    public function datos(Request $request)
    {
        $pref = TableroPreferencia::de($request->user());
        $periodo = array_key_exists((string) $request->query('periodo'), Tablero::PERIODOS) ? $request->query('periodo') : $pref['periodo'];

        return response()->json(Tablero::datos($request->user(), $periodo, $pref['secciones']))
            ->header('Cache-Control', 'no-store');
    }

    public function preferencias(Request $request)
    {
        $data = $request->validate([
            'secciones' => ['nullable', 'array'],
            'secciones.*' => [Rule::in(array_keys(Tablero::SECCIONES))],
            'periodo' => ['required', Rule::in(array_keys(Tablero::PERIODOS))],
            'intervalo' => ['required', 'integer', Rule::in(array_keys(Tablero::INTERVALOS))],
        ]);

        TableroPreferencia::updateOrCreate(['user_id' => $request->user()->id], [
            'secciones' => array_values(array_unique($data['secciones'] ?? [])),
            'periodo' => $data['periodo'],
            'intervalo' => (int) $data['intervalo'],
        ]);
        flash()->success(__('Tablero guardado.'));

        return redirect()->route('tienda.admin.tablero');
    }
}
