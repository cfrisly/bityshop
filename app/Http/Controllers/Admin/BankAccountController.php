<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Notifications\CuentaBancariaModificada;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/**
 * Admin → Tienda → Cuentas bancarias. Solo quien tenga los permisos "bank accounts"
 * (por defecto el rol gerente). Cada cambio se avisa por correo a los demás autorizados.
 */
class BankAccountController extends Controller
{
    public function index()
    {
        return view('admin.bank-account.index', [
            'cuentas' => BankAccount::with(['creador', 'editor'])->orderByRaw("currency = 'GTQ' desc")->orderBy('sort')->orderBy('id')->get(),
        ]);
    }

    public function create()
    {
        return view('admin.bank-account.create', ['cuenta' => new BankAccount(['is_active' => true, 'currency' => 'GTQ', 'account_type' => 'monetaria', 'holder' => config('app.name')])]);
    }

    public function store(Request $request)
    {
        $cuenta = BankAccount::create($this->validar($request) + ['created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);
        $this->avisar($request, $cuenta, __('agregó'));
        flash()->success(__('Cuenta :banco :numero guardada.', ['banco' => $cuenta->bank_name, 'numero' => $cuenta->number]));

        return redirect()->route('tienda.admin.bank-account.index');
    }

    public function edit(BankAccount $bankAccount)
    {
        return view('admin.bank-account.edit', ['cuenta' => $bankAccount]);
    }

    public function update(Request $request, BankAccount $bankAccount)
    {
        $antes = $bankAccount->only(['bank_name', 'account_type', 'currency', 'number', 'holder', 'is_active']);
        $bankAccount->update($this->validar($request) + ['updated_by' => $request->user()->id]);
        $this->avisar($request, $bankAccount, __('modificó'), $antes);
        flash()->success(__('Cuenta :banco :numero actualizada.', ['banco' => $bankAccount->bank_name, 'numero' => $bankAccount->number]));

        return redirect()->route('tienda.admin.bank-account.index');
    }

    public function destroy(Request $request, BankAccount $bankAccount)
    {
        $copia = $bankAccount->replicate();
        $bankAccount->delete();
        $this->avisar($request, $copia, __('eliminó'));
        flash()->info(__('Cuenta eliminada.'));

        return redirect()->route('tienda.admin.bank-account.index');
    }

    private function validar(Request $request): array
    {
        $data = $request->validate([
            'bank_name' => ['required', 'string', 'max:100'],
            'account_type' => ['required', Rule::in(array_keys(BankAccount::TIPOS))],
            'currency' => ['required', Rule::in(array_keys(BankAccount::MONEDAS))],
            'number' => ['required', 'string', 'max:40', 'regex:/^[0-9][0-9 \-]*[0-9]$/'],
            'holder' => ['required', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'number.regex' => __('El número de cuenta solo puede tener números, guiones y espacios.'),
        ]);
        $data['number'] = preg_replace('/\s+/', ' ', trim($data['number']));
        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    /** Correo a los demás autorizados: un cambio en las cuentas es delicado (posible fraude) */
    private function avisar(Request $request, BankAccount $cuenta, string $accion, array $antes = []): void
    {
        try {
            $otros = \App\User::where('id', '!=', $request->user()->id)->get()
                ->filter(function ($u) {
                    try {
                        return $u->is_active && $u->hasPermissionTo('list bank accounts');
                    } catch (\Throwable) {
                        return false;
                    }
                });
            if ($otros->isNotEmpty()) {
                Notification::send($otros, new CuentaBancariaModificada($cuenta, $request->user()->name, $accion, $antes));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
