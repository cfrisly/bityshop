<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CuponPersonal;
use App\Models\GiftCard;
use App\Support\CuponesPersonales;
use App\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Tienda → Cupones personales: un cupón para un cliente (compensación, fidelización).
 * Lo pide una persona y lo autoriza otra; nadie lo autoriza para sí mismo.
 */
class PersonalCouponController extends Controller
{
    public function index(Request $request)
    {
        $estado = $request->input('estado');
        $buscar = trim((string) $request->input('buscar'));

        $cupones = CuponPersonal::with(['user', 'issuer', 'coupon'])
            ->when($estado, fn ($q) => $q->where('status', $estado))
            ->when($buscar !== '', fn ($q) => $q->whereHas('user', fn ($u) => $u
                ->where('name', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $buscar) . '%')
                ->orWhere('email', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $buscar) . '%')))
            ->latest('id')->paginate(25)->withQueryString();

        return view('admin.personal-coupon.index', [
            'cupones' => $cupones, 'estado' => $estado, 'buscar' => $buscar,
            'pendientes' => CuponPersonal::where('status', CuponPersonal::PENDIENTE)->count(),
        ]);
    }

    public function create(Request $request)
    {
        return view('admin.personal-coupon.create', [
            'clientes' => User::where('type', 'client')->where('is_active', true)->where('id', '!=', $request->user()->id)
                ->orderBy('name')->limit(1000)->get(['id', 'name', 'email']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'cliente' => ['required', 'email', function ($attr, $valor, $fail) use ($request) {
                $cliente = User::where('email', $valor)->first();
                if (!$cliente || !$cliente->is_active) {
                    $fail(__('No hay un cliente activo con ese correo.'));
                } elseif ((int) $cliente->id === (int) $request->user()->id || GiftCard::mismoCorreo($valor, $request->user()->email)) {
                    $fail(__('No puedes darte un cupón a ti mismo.'));
                }
            }],
            'tipo' => ['required', Rule::in(array_keys(CuponPersonal::TIPOS))],
            'valor' => ['nullable', 'required_unless:tipo,' . CuponPersonal::ENVIO, 'numeric', 'min:0.01',
                Rule::when($request->input('tipo') === CuponPersonal::PORCENTAJE, ['max:100'], ['max:100000'])],
            'minimo' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'dias' => ['required', 'integer', 'min:1', 'max:365'],
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'motivo.required' => __('Indica el motivo (quien autorice lo verá).'),
            'valor.required_unless' => __('Indica el porcentaje o el monto.'),
        ]);

        // Un solo cupón aunque se presione el botón varias veces (mientras se envían los avisos)
        $clienteId = User::where('email', $data['cliente'])->value('id');
        $valor = $data['tipo'] === CuponPersonal::ENVIO ? null : round((float) $data['valor'], 2);
        try {
            return \Illuminate\Support\Facades\Cache::lock('pedir-cupon:' . $request->user()->id, 60)->block(45, function () use ($request, $data, $clienteId, $valor) {
                // Solo cuentan los pendientes o activos: uno rechazado o cancelado se puede volver a pedir
                $repetido = CuponPersonal::where('origen', CuponPersonal::MANUAL)
                    ->whereIn('status', [CuponPersonal::PENDIENTE, CuponPersonal::ACTIVO])
                    ->where('issued_by', $request->user()->id)
                    ->where('user_id', $clienteId)
                    ->where('tipo', $data['tipo'])
                    ->where(fn ($q) => $valor === null ? $q->whereNull('valor') : $q->where('valor', $valor))
                    ->where('created_at', '>=', now()->subMinutes(GiftCardController::MINUTOS_REPETIDA))
                    ->latest('id')->first();
                if ($repetido) {
                    flash()->info(__('Este cupón ya se había pedido hace un momento; no se creó otro. Si de verdad necesitas uno igual, espera :min minutos.', ['min' => GiftCardController::MINUTOS_REPETIDA]));

                    return redirect()->route('tienda.admin.personal-coupon.show', $repetido);
                }

                $cupon = CuponPersonal::create([
                    'user_id' => $clienteId,
                    'tipo' => $data['tipo'],
                    'valor' => $valor,
                    'minimo' => ($data['minimo'] ?? 0) > 0 ? round((float) $data['minimo'], 2) : null,
                    'dias' => (int) $data['dias'],
                    'motivo' => $data['motivo'],
                    'origen' => CuponPersonal::MANUAL,
                    'status' => CuponPersonal::PENDIENTE,
                    'issued_by' => $request->user()->id,
                ]);
                CuponesPersonales::avisarAutorizadores($cupon);
                flash()->info(__('El cupón para :cliente quedó pendiente de autorización.', ['cliente' => $cupon->user->name]));

                return redirect()->route('tienda.admin.personal-coupon.show', $cupon);
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            flash()->warning(__('El cupón se está creando. Espera unos segundos y revisa la lista antes de intentarlo de nuevo.'));

            return redirect()->route('tienda.admin.personal-coupon.index');
        }
    }

    public function show(Request $request, CuponPersonal $personalCoupon)
    {
        return view('admin.personal-coupon.show', [
            'cupon' => $personalCoupon->load(['user', 'issuer', 'approver', 'coupon']),
            'motivoNoAutoriza' => $this->motivoNoAutoriza($request->user(), $personalCoupon),
        ]);
    }

    public function approve(Request $request, CuponPersonal $personalCoupon)
    {
        // Segundo clic en «Autorizar» (o recarga): ya quedó autorizado, se muestra sin error ni otro correo
        if ($personalCoupon->status === CuponPersonal::ACTIVO && (int) $personalCoupon->approved_by === (int) $request->user()->id) {
            flash()->info(__('Este cupón ya estaba autorizado y enviado.'));

            return redirect()->route('tienda.admin.personal-coupon.show', $personalCoupon);
        }
        abort_if($motivo = $this->motivoNoAutoriza($request->user(), $personalCoupon), 403, $motivo);
        $personalCoupon->activar($request->user()->id);
        CuponesPersonales::avisarCliente($personalCoupon->fresh());
        flash()->success(__('Cupón autorizado y enviado a :correo.', ['correo' => $personalCoupon->user->email]));

        return redirect()->route('tienda.admin.personal-coupon.show', $personalCoupon);
    }

    public function reject(Request $request, CuponPersonal $personalCoupon)
    {
        abort_if($motivo = $this->motivoNoAutoriza($request->user(), $personalCoupon), 403, $motivo);
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'min:3', 'max:500']]);
        $personalCoupon->update(['status' => CuponPersonal::RECHAZADO, 'rejected_by' => $request->user()->id, 'rejection_reason' => $data['rejection_reason']]);
        flash()->warning(__('El cupón no fue autorizado.'));

        return redirect()->route('tienda.admin.personal-coupon.show', $personalCoupon);
    }

    public function cancel(CuponPersonal $personalCoupon)
    {
        abort_unless(in_array($personalCoupon->status, [CuponPersonal::PENDIENTE, CuponPersonal::ACTIVO], true) && !$personalCoupon->usado(), 422, __('Este cupón ya no se puede cancelar.'));
        $personalCoupon->cancelar();
        flash()->info(__('Cupón cancelado.'));

        return redirect()->route('tienda.admin.personal-coupon.show', $personalCoupon);
    }

    private function motivoNoAutoriza($user, CuponPersonal $cupon): ?string
    {
        if ($cupon->status !== CuponPersonal::PENDIENTE) {
            return __('Este cupón no está pendiente de autorización.');
        }
        if (!$user->can(CuponesPersonales::PERMISO_AUTORIZAR)) {
            return __('Solo un gerente, administrador o superusuario puede autorizar cupones.');
        }

        return $cupon->conflictoCon($user);
    }
}
