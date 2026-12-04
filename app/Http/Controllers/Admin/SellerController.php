<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Seller;
use App\Notifications\SolicitudVendedor;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin → CRM → Vendedores. Permisos «sellers» (por ahora solo Superusuario y Admin).
 * Los clientes piden ser vendedores desde Mi cuenta; aquí se aprueban o rechazan.
 * Al aprobar, la cuenta recibe el rol «vendedor» y se le habilita «Mi negocio».
 */
class SellerController extends Controller
{
    public function index(Request $request)
    {
        $conteo = Seller::query()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $estado = $request->query('estado');
        if (!array_key_exists((string) $estado, Seller::ESTADOS)) {
            $estado = ($conteo[Seller::PENDIENTE] ?? 0) > 0 ? Seller::PENDIENTE : Seller::APROBADO;
        }

        $buscar = trim((string) $request->query('buscar', ''));
        $consulta = Seller::with(['user', 'revisor'])->where('status', $estado)
            ->orderByDesc($estado === Seller::PENDIENTE ? 'updated_at' : 'reviewed_at')->orderByDesc('id');
        if ($buscar !== '') {
            $like = '%' . addcslashes($buscar, '%_\\') . '%';
            $consulta->where(fn ($q) => $q->where('business_name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('tax_nr', 'like', $like)
                ->orWhereIn('user_id', User::query()->where('name', 'like', $like)->orWhere('email', 'like', $like)->select('id')));
        }

        return view('admin.seller.index', [
            'vendedores' => $consulta->paginate(50)->withQueryString(),
            'buscar' => $buscar,
            'estado' => $estado,
            'conteo' => $conteo,
        ]);
    }

    public function edit(Seller $seller)
    {
        return view('admin.seller.edit', ['vendedor' => $seller->load('user'), 'usuario' => $seller->user]);
    }

    public function update(Request $request, Seller $seller)
    {
        $datos = $request->validate([
            'business_name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\- ]+$/'],
            'tax_nr' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'phone.regex' => __('El teléfono solo puede tener números, espacios, guiones, paréntesis y +.'),
        ], [
            'business_name' => __('nombre del negocio'), 'phone' => __('teléfono'), 'tax_nr' => __('NIT'),
            'address' => __('dirección'), 'description' => __('qué quiere vender'), 'notes' => __('notas'),
        ]);
        // Activo/pausado solo aplica a vendedores aprobados
        if ($seller->aprobado()) {
            $datos['is_active'] = $request->boolean('is_active');
        }
        $seller->update($datos + ['updated_by' => $request->user()->id]);
        flash()->success(__('Vendedor «:negocio» actualizado.', ['negocio' => $seller->business_name]));

        return redirect()->route('tienda.admin.seller.index', ['estado' => $seller->status]);
    }

    public function approve(Request $request, Seller $seller)
    {
        if (!$seller->pendiente()) {
            flash()->warning(__('Esa solicitud ya fue revisada.'));

            return redirect()->route('tienda.admin.seller.index', ['estado' => $seller->status]);
        }
        $usuario = $seller->user;
        if (!$usuario || $usuario->type?->isAdmin()) {
            flash()->error(__('Esa solicitud no tiene una cuenta de cliente válida.'));

            return redirect()->route('tienda.admin.seller.index');
        }

        DB::transaction(function () use ($seller, $usuario, $request) {
            $seller->forceFill([
                'status' => Seller::APROBADO, 'is_active' => true,
                'reviewed_at' => now(), 'reviewed_by' => $request->user()->id, 'rejection_reason' => null,
                'updated_by' => $request->user()->id,
            ])->save();
            if (!$usuario->hasRole(Seller::ROL)) {
                $usuario->syncRoles(...$usuario->roles()->pluck('name')->push(Seller::ROL)->unique()->all());
            }
        });
        $this->avisar($seller, 'aprobada');
        flash()->success(__('Aprobado: «:negocio» ya es vendedor. Le avisamos por correo a :correo.', ['negocio' => $seller->business_name, 'correo' => $usuario->email]));

        return redirect()->route('tienda.admin.seller.index', ['estado' => Seller::PENDIENTE]);
    }

    public function reject(Request $request, Seller $seller)
    {
        $motivo = $request->validate(['rejection_reason' => ['required', 'string', 'min:5', 'max:500']], [], ['rejection_reason' => __('motivo')])['rejection_reason'];
        if (!$seller->pendiente()) {
            flash()->warning(__('Esa solicitud ya fue revisada.'));

            return redirect()->route('tienda.admin.seller.index', ['estado' => $seller->status]);
        }

        $seller->forceFill([
            'status' => Seller::RECHAZADO, 'is_active' => false,
            'reviewed_at' => now(), 'reviewed_by' => $request->user()->id, 'rejection_reason' => $motivo,
            'updated_by' => $request->user()->id,
        ])->save();
        $this->avisar($seller, 'rechazada');
        flash()->info(__('Solicitud de «:negocio» rechazada. Le avisamos por correo.', ['negocio' => $seller->business_name]));

        return redirect()->route('tienda.admin.seller.index', ['estado' => Seller::PENDIENTE]);
    }

    private function avisar(Seller $seller, string $tipo): void
    {
        try {
            $seller->user?->notify(new SolicitudVendedor($seller, $tipo));
        } catch (\Throwable $e) {
            report($e);
            flash()->warning(__('No se pudo enviar el correo al cliente.'));
        }
    }
}
