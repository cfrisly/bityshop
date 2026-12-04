<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Konekt\AppShell\Http\Controllers\CustomerController as Base;
use Konekt\Customer\Models\CustomerProxy;

/**
 * Admin → Clientes con buscador:
 * - "buscar": nombre, apellido, empresa, correo (también el de su cuenta), teléfono o NIT.
 *   Con varias palabras ("ana lópez") cada una tiene que aparecer en algún dato.
 * - "desde" / "hasta": clientes creados en ese rango de fechas (ambos días incluidos).
 * - "is_active": activos, inactivos o todos (como antes).
 * Lo más nuevo primero. Los permisos siguen siendo los de AppShell (list customers).
 */
class CustomerController extends Base
{
    public function index(Request $request)
    {
        $buscar = trim((string) $request->query('buscar', ''));
        $desde = $this->fecha($request->query('desde'));
        $hasta = $this->fecha($request->query('hasta'));
        if ($desde && $hasta && $desde->gt($hasta)) {
            [$desde, $hasta] = [$hasta, $desde];
        }
        $estado = $request->query('is_active');
        $estado = in_array($estado, ['0', '1'], true) ? $estado : null;

        $consulta = self::filtrar(CustomerProxy::query(), $buscar, $desde, $hasta, $estado);

        return view('appshell::customer.index', $this->processViewData(Base::class . '::index', [
            'customers' => $consulta->orderByDesc('created_at')->orderByDesc('id')->paginate(100)->withQueryString(),
            'table' => widget('appshell::customer.index.table'),
            'buscar' => $buscar,
            'desde' => $desde,
            'hasta' => $hasta,
            'estado' => $estado,
        ]));
    }

    /**
     * Detalle del cliente: la gráfica «Compras» abre desde su primera compra (antes solo
     * mostraba el mes actual y parecía vacía) y abajo se listan todos sus pedidos.
     */
    public function show(Request $request, \Konekt\Customer\Contracts\Customer $customer): \Illuminate\Contracts\View\View
    {
        if (!$request->filled('start_date') || !$request->filled('end_date')) {
            $primera = $customer->purchases()->min('purchase_date');
            $desde = $primera ? Carbon::parse($primera)->startOfMonth() : now()->startOfMonth();
            $hasta = now()->endOfMonth();
            $request->merge(['start_date' => $desde->toDateString(), 'end_date' => $hasta->toDateString()]);
            if (!$request->filled('resolution') && $desde->diffInDays($hasta) > 62) {
                $request->merge(['resolution' => 'monthly']);
            }
        }

        return parent::show($request, $customer)->with([
            'pedidos' => \App\Support\ComprasDeCliente::pedidos($customer)->limit(100)->get(),
        ]);
    }

    public static function filtrar(Builder $consulta, string $buscar, ?Carbon $desde, ?Carbon $hasta, ?string $estado): Builder
    {
        foreach (array_slice(preg_split('/\s+/u', $buscar, -1, PREG_SPLIT_NO_EMPTY), 0, 5) as $palabra) {
            $like = '%' . addcslashes($palabra, '%_\\') . '%';
            $consulta->where(function (Builder $q) use ($like) {
                foreach (['firstname', 'lastname', 'company_name', 'email', 'phone', 'tax_nr'] as $campo) {
                    $q->orWhere($campo, 'like', $like);
                }
                // El correo de su cuenta de usuario (si es distinto)
                $q->orWhereIn('id', \App\User::query()->whereNotNull('customer_id')->where('email', 'like', $like)->select('customer_id'));
            });
        }

        if ($desde) {
            $consulta->where('created_at', '>=', $desde->copy()->startOfDay());
        }
        if ($hasta) {
            $consulta->where('created_at', '<=', $hasta->copy()->endOfDay());
        }
        if ($estado !== null) {
            $consulta->where('is_active', (bool) $estado);
        }

        return $consulta;
    }

    private function fecha($valor): ?Carbon
    {
        if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $valor);
        } catch (\Throwable) {
            return null;
        }
    }
}
