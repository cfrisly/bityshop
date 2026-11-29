<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Konekt\Customer\Models\CustomerProxy;
use Konekt\Customer\Models\CustomerTypeProxy;
use Konekt\Address\Models\AddressProxy;
use Konekt\Address\Models\AddressTypeProxy;
use Konekt\Address\Models\CountryProxy;
use Vanilo\Order\Models\OrderStatus;

class HomeController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware(['auth', 'verified']);
    }

    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        // Si le toca, se crea su cupón de cumpleaños
        \App\Support\CuponesPersonales::cumpleanos($user);

        // Mis pedidos: compras pendientes (todas) y las últimas realizadas.
        // Los cancelados solo se ven en el historial, que tiene todos los pedidos.
        $pedidos = fn () => $user->orders()->with('items')->latest()->latest('id');
        $historial = $pendientes = $realizadas = null;
        if ($request->query('ver') === 'historial') {
            $historial = $pedidos()->paginate(10)->withQueryString();
        } else {
            $pendientes = $pedidos()->whereIn('status', [OrderStatus::PENDING, OrderStatus::PROCESSING])->get();
            $realizadas = $pedidos()->where('status', OrderStatus::COMPLETED)->take(5)->get();
        }
        $visibles = $historial ? $historial->getCollection() : $pendientes->concat($realizadas);

            $customer = $this->findCustomer($user);

            $address = ($customer && $customer->default_billing_address_id)
            ? AddressProxy::find($customer->default_billing_address_id)
            : null;
        
        return view('home', [
            'user' => $user,
            'historial' => $historial,
            'pendientes' => $pendientes,
            'realizadas' => $realizadas,
            'totalRealizadas' => $user->orders()->where('status', OrderStatus::COMPLETED)->count(),
            'customer' =>$customer,
            'address' => $address,
            'addresses' => $customer ? $customer->addresses()->latest()->get() : collect(),
            'countries' => CountryProxy::orderBy('name')->get(),
            'favorites' => $user->favoriteProducts()->orderBy('favorites.created_at', 'desc')->get(),
            'giftCards' => GiftCardShopController::tarjetasDe($user),
            // Solo los autorizados (los pendientes o rechazados no se le muestran al cliente)
            'misCupones' => \App\Models\CuponPersonal::with('coupon')->where('user_id', $user->id)->whereIn('status', [\App\Models\CuponPersonal::ACTIVO])->latest('id')->get(),
            'comprobantes' => \App\Models\PaymentReceipt::whereIn('order_id', $visibles->pluck('id'))->latest('id')->get()->groupBy('order_id'),
            'tarjetasPedido' => \App\Models\GiftCard::whereIn('order_id', $visibles->pluck('id'))->get()->groupBy('order_id'),
            'giftCardForm' => app(GiftCardShopController::class)->datosCompra(),
        ]);
    }

    /** Actualiza los datos del cliente */
    public function updateProfile(Request $request){
        $user = Auth::user();

        $data = $request->validate([
            'firstname' => ['required', 'string', 'max:255'],
            'lastname' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'type' => ['required', Rule::in(['individual', 'organization'])],
            'company_name' => ['nullable', 'required_if:type,organization', 'string', 'max:255'],
            'tax_nr' => ['nullable', 'string', 'max:30'],
            // Direccion
            'address'      => ['nullable', 'string', 'max:255'],
            'address2'     => ['nullable', 'string', 'max:255'],
            'city'         => ['nullable', 'required_with:address', 'string', 'max:100'],
            'postalcode'   => ['nullable', 'string', 'max:20'],
            'country_id'   => ['nullable', 'required_with:address', 'exists:countries,id'],
            // Solo se registra una vez (si no, la cambiaría para tener otro cupón)
            'birth_date'   => ['nullable', 'date', 'before:-5 years', 'after:1900-01-01'],
            'province_id'  => ['nullable', Rule::requiredIf(fn () => $request->filled('address') && $request->input('country_id') === 'GT'), Rule::exists('provinces', 'id')->where('country_id', $request->input('country_id'))],
        ],[
            'firstname.required' => __('El nombre es obligatorio.'),
            'email.required' => __('El correo es obligatorio.'),
            'email.email' => __('El correo tiene un formato no valido'),
            'email.unique' => __('Ese correo ya esta registrado por otro usuario.'),
            'company_name.required_if' => __('Si eres empresa, indica el nombre de la empresa.'),
            'city.required_with'       => __('Si ingresas una dirección, indica también la ciudad.'),
            'country_id.required_with' => __('Si ingresas una dirección, selecciona el país.'),
            'country_id.exists'        => __('El país seleccionado no es válido.'),
            'province_id.required'     => __('Selecciona el departamento.'),
            'province_id.exists'       => __('El departamento no corresponde al país.'),
            'birth_date.before'        => __('Revisa tu fecha de cumpleaños.'),
            'birth_date.after'         => __('Revisa tu fecha de cumpleaños.'),
        ]);

        // Un correo nuevo se usa hasta que se confirma desde ese correo (si no, se podría usar el de otra persona)
        $correoNuevo = mb_strtolower($data['email']) !== mb_strtolower($user->email) ? $data['email'] : null;
        $data['email'] = $user->email;

        DB::transaction(function()use($user, $data) {

            $fullName = trim($data['firstname'].' '.($data['lastname'] ?? ''));
            // 1. Cliente: el existente o uno nuevo
            $customer = $this->findCustomer($user) ?? CustomerProxy::make([]);

            $customer->type = CustomerTypeProxy::create($data['type']);
            $customer->firstname = $data['firstname'];
            $customer->lastname = $data['lastname'] ?? '';
            $customer->email = $data['email'];
            $customer->phone = $data['phone'] ?? null;
            $customer->company_name = $data['type'] === 'organization' ? $data['company_name'] : null;
            $customer->tax_nr = $data['tax_nr'] ?? null;
            $customer->save();

            // 2. Usuario: nombre completo, correo y vinculo con el cliente
            $user->name = $fullName;
            $user->customer_id = $customer->id;
            if (!$user->birth_date && !empty($data['birth_date'])) {
                $user->birth_date = $data['birth_date'];
                $user->birth_date_set_at = now();
            }
            $user->save();

            // 3. Direccion (Solo si escribio una)
            if (! empty($data['address'])) {

                $address = $customer->default_billing_address_id
                    ? AddressProxy::find($customer->default_billing_address_id)
                    : null;
                
                if (! $address) {
                    $address = AddressProxy::make([]);
                    $address->type = AddressTypeProxy::create('billing');
                }

                $address->name         = $fullName;
                $address->firstname    = $data['firstname'];
                $address->lastname     = $data['lastname'] ?? '';
                $address->email        = $data['email'];
                $address->phone        = $data['phone'] ?? null;
                $address->company_name = $customer->company_name;
                $address->tax_nr       = $data['tax_nr'] ?? null;
                $address->address      = $data['address'];
                $address->address2     = $data['address2'] ?? null;
                $address->city         = $data['city'];
                $address->postalcode   = $data['postalcode'] ?? null;
                $address->country_id   = $data['country_id'];
                $address->province_id  = $data['province_id'] ?? null;
                // Ligar la dirección al cliente
                $address->model_type   = $customer->getMorphClass();
                $address->model_id     = $customer->id;
                $address->save();

                $customer->default_billing_address_id = $address->id;
                $customer->save();
                
            }
        });

        $volver = redirect()->route('home', ['section' => 'profile']);
        if ($correoNuevo !== null) {
            return EmailChangeController::pedir($user, $correoNuevo)
                ? $volver->with('success', __('Tus datos se guardaron. Para cambiar tu correo, abre el enlace que enviamos a :correo.', ['correo' => $correoNuevo]))
                : $volver->with('error', __('Tus datos se guardaron, pero pediste cambiar el correo demasiadas veces. Intenta más tarde.'));
        }

        return $volver->with('success', __('Tus datos se encuentran actualizados correctamente.'));
    }

    /** Cliente ligado al usuario; si no tiene, busca uno con su mismo correo. */
    private function findCustomer($user){
        if ($user->customer_id) {
            $customer = CustomerProxy::find($user->customer_id);
            if ($customer){
                return $customer;
            }
        }

        return CustomerProxy::where('email', $user->email)->first();
    }
}
