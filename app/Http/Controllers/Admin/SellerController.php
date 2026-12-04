<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Seller;
use App\Notifications\BienvenidaVendedor;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Admin → CRM → Vendedores. Permisos «sellers» (por ahora solo Superusuario y Admin).
 * Alta: con un correo nuevo se crea su cuenta y le llega un correo para crear su contraseña;
 * con el correo de un cliente que ya existe, esa misma cuenta pasa a ser también vendedor.
 */
class SellerController extends Controller
{
    public function index(Request $request)
    {
        $buscar = trim((string) $request->query('buscar', ''));
        $consulta = Seller::with(['user', 'creador'])->orderByDesc('created_at')->orderByDesc('id');
        if ($buscar !== '') {
            $like = '%' . addcslashes($buscar, '%_\\') . '%';
            $consulta->where(fn ($q) => $q->where('business_name', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('tax_nr', 'like', $like)
                ->orWhereIn('user_id', User::query()->where('name', 'like', $like)->orWhere('email', 'like', $like)->select('id')));
        }

        return view('admin.seller.index', ['vendedores' => $consulta->paginate(50)->withQueryString(), 'buscar' => $buscar]);
    }

    public function create()
    {
        return view('admin.seller.create', ['vendedor' => new Seller(['is_active' => true]), 'usuario' => new User()]);
    }

    public function store(Request $request)
    {
        $datos = $this->validar($request, [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:191'],
        ]);
        $persona = ['name' => $datos['name'], 'email' => $datos['email']];
        unset($datos['name'], $datos['email']);
        $email = mb_strtolower(trim($persona['email']));

        $existente = User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($existente?->trashed()) {
            throw ValidationException::withMessages(['email' => __('Ese correo es de una cuenta eliminada. Restáurala en Usuarios o usa otro correo.')]);
        }
        if ($existente?->type?->isAdmin()) {
            throw ValidationException::withMessages(['email' => __('Ese correo es de un empleado de la tienda. Usa otro correo para el vendedor.')]);
        }
        if ($existente && Seller::where('user_id', $existente->id)->exists()) {
            throw ValidationException::withMessages(['email' => __('Esa cuenta ya es vendedor.')]);
        }

        [$vendedor, $usuario] = DB::transaction(function () use ($existente, $persona, $email, $datos, $request) {
            $usuario = $existente ?? User::create([
                'name' => $persona['name'],
                'email' => $email,
                'password' => bcrypt(Str::random(40)), // nadie la conoce: el vendedor crea la suya con el enlace del correo
                'type' => 'client',
                'is_active' => true,
            ]);
            if (!$usuario->hasRole(Seller::ROL)) {
                $usuario->syncRoles(...$usuario->roles()->pluck('name')->push(Seller::ROL)->unique()->all());
            }
            $vendedor = Seller::create($datos + [
                'user_id' => $usuario->id,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            return [$vendedor, $usuario];
        });

        try {
            $usuario->notify(new BienvenidaVendedor($vendedor->business_name, $existente === null));
            flash()->success(__('Vendedor «:negocio» dado de alta. Le enviamos un correo a :correo.', ['negocio' => $vendedor->business_name, 'correo' => $usuario->email]));
        } catch (\Throwable $e) {
            report($e);
            flash()->warning(__('Vendedor «:negocio» dado de alta, pero no se pudo enviar el correo. Puede crear su contraseña con «¿Olvidaste tu contraseña?».', ['negocio' => $vendedor->business_name]));
        }

        return redirect()->route('tienda.admin.seller.index');
    }

    public function edit(Seller $seller)
    {
        return view('admin.seller.edit', ['vendedor' => $seller->load('user'), 'usuario' => $seller->user]);
    }

    public function update(Request $request, Seller $seller)
    {
        $seller->update($this->validar($request) + ['updated_by' => $request->user()->id]);
        flash()->success(__('Vendedor «:negocio» actualizado.', ['negocio' => $seller->business_name]));

        return redirect()->route('tienda.admin.seller.index');
    }

    private function validar(Request $request, array $extra = []): array
    {
        $data = $request->validate($extra + [
            'business_name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\- ]+$/'],
            'tax_nr' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'phone.regex' => __('El teléfono solo puede tener números, espacios, guiones, paréntesis y +.'),
        ], [
            'name' => __('nombre de la persona'), 'email' => __('correo'), 'business_name' => __('nombre del negocio'),
            'phone' => __('teléfono'), 'tax_nr' => __('NIT'), 'address' => __('dirección'), 'notes' => __('notas'),
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
