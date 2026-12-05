<?php

namespace App\Http\Controllers;

use App\Models\Seller;
use App\Notifications\SolicitudVendedor;
use App\Support\Identificacion;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;

/**
 * Mi cuenta → Vender en la tienda: el cliente envía su solicitud para ser vendedor.
 * Si se la rechazaron, puede corregirla y enviarla otra vez.
 */
class SolicitudVendedorController extends Controller
{
    public const MAX_KB = 8192;

    public function __construct()
    {
        $this->middleware(['auth', 'verified']);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $volver = redirect()->route('home', ['section' => 'vender']);

        if ($user->type?->isAdmin()) {
            return $volver->with('error', __('Los empleados de la tienda no pueden ser vendedores (conflicto de interés).'));
        }
        $actual = Seller::de($user);
        if ($actual && !$actual->rechazado()) {
            return $volver->with('error', match (true) {
                $actual->pendiente() => __('Tu solicitud ya está en revisión.'),
                $actual->deBaja() => __('Tu cuenta de vendedor fue dada de baja. Comunícate con la tienda.'),
                default => __('Ya eres vendedor.'),
            });
        }

        $tipo = $request->input('id_type');
        $numero = Identificacion::normalizar((string) $tipo, $request->input('id_number'));
        $request->merge(['id_number' => $numero]);
        $faltaFoto = !$actual?->id_front_path || !$actual?->id_back_path;
        $foto = ['file', 'mimes:jpg,jpeg,png,webp', 'max:' . self::MAX_KB];

        $datos = $request->validate([
            'business_name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+()\- ]+$/'],
            'tax_nr' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'min:10', 'max:1000'],
            'legal_name' => ['required', 'string', 'min:5', 'max:150'],
            'id_type' => ['required', Rule::in(array_keys(Identificacion::TIPOS))],
            'id_number' => ['required', function ($campo, $valor, $falla) use ($tipo) {
                if ($tipo === 'dpi' && !Identificacion::dpiValido($valor)) {
                    $falla(__('El número de DPI no es válido. Revisa los 13 dígitos (CUI) de tu documento.'));
                } elseif ($tipo === 'pasaporte' && !Identificacion::pasaporteValido($valor)) {
                    $falla(__('El número de pasaporte debe tener de 5 a 20 letras o números.'));
                }
            }],
            'id_country' => ['nullable', 'required_if:id_type,pasaporte', 'string', 'max:60'],
            'id_front' => array_merge([$faltaFoto ? 'required' : 'nullable'], $foto),
            'id_back' => array_merge([$faltaFoto ? 'required' : 'nullable'], $foto),
            'acepto' => ['accepted'],
            'declaro' => ['accepted'],
        ], [
            'phone.regex' => __('El teléfono solo puede tener números, espacios, guiones, paréntesis y +.'),
            'acepto.accepted' => __('Confirma que tus datos son correctos y que la tienda puede revisar tu solicitud.'),
            'declaro.accepted' => __('Para vender en la tienda tienes que aceptar la declaración jurada.'),
            'id_front.required' => __('Sube la foto del frente de tu documento.'),
            'id_back.required' => __('Sube la foto del reverso de tu documento.'),
            'id_front.mimes' => __('La foto debe ser JPG, PNG o WEBP.'),
            'id_back.mimes' => __('La foto debe ser JPG, PNG o WEBP.'),
            'id_front.max' => __('Cada foto puede pesar hasta :max MB.', ['max' => self::MAX_KB / 1024]),
            'id_back.max' => __('Cada foto puede pesar hasta :max MB.', ['max' => self::MAX_KB / 1024]),
            'id_country.required_if' => __('Escribe el país que emitió tu pasaporte.'),
        ], [
            'business_name' => __('nombre del negocio'), 'phone' => __('teléfono'), 'tax_nr' => __('NIT'),
            'address' => __('dirección'), 'description' => __('qué quieres vender'),
            'legal_name' => __('nombre completo'), 'id_type' => __('tipo de documento'), 'id_number' => __('número de documento'),
            'id_country' => __('país'),
        ]);

        // Un documento solo puede estar en una cuenta (así, quien fue rechazado no vuelve con otra cuenta)
        $huella = Identificacion::huella($tipo, $numero);
        if (Seller::where('id_hash', $huella)->where('user_id', '!=', $user->id)->exists()) {
            return back()->withInput($request->except(['id_front', 'id_back']))
                ->withErrors(['id_number' => __('Este documento ya está registrado con otra cuenta. Si es un error, comunícate con la tienda.')]);
        }

        $vendedor = $actual ?? new Seller(['user_id' => $user->id, 'created_by' => $user->id]);
        $vendedor->forceFill([
            'business_name' => $datos['business_name'],
            'phone' => $datos['phone'],
            'tax_nr' => $datos['tax_nr'] ?? null,
            'address' => $datos['address'] ?? null,
            'description' => $datos['description'],
            'legal_name' => trim($datos['legal_name']),
            'id_type' => $tipo,
            'id_number' => $numero,
            'id_hash' => $huella,
            'id_country' => $tipo === 'pasaporte' ? trim((string) $datos['id_country']) : 'Guatemala',
            'declaration' => Identificacion::declaracion(),
            'declaration_at' => now(),
            'declaration_ip' => $request->ip(),
            'status' => Seller::PENDIENTE,
            'is_active' => false,
            'updated_by' => $user->id,
            'reviewed_at' => null,
            'reviewed_by' => null,
            'rejection_reason' => null,
        ])->save();

        // Fotos del documento (cifradas); si manda nuevas, se reemplazan las anteriores
        foreach (['id_front' => 'id_front_path', 'id_back' => 'id_back_path'] as $campo => $columna) {
            if ($request->hasFile($campo)) {
                $anterior = $vendedor->{$columna};
                $vendedor->{$columna} = Identificacion::guardarFoto($request->file($campo), $vendedor->id, $campo === 'id_front' ? 'frente' : 'reverso');
                $vendedor->save();
                Identificacion::borrarFoto($anterior);
            }
        }

        // Aviso a quienes pueden aprobarla
        try {
            $revisores = \App\User::where('is_active', true)->where('id', '!=', $user->id)->get()
                ->filter(function ($u) {
                    try {
                        return $u->type?->isAdmin() && $u->can('approve sellers');
                    } catch (\Throwable) {
                        return false;
                    }
                });
            if ($revisores->isNotEmpty()) {
                Notification::send($revisores, new SolicitudVendedor($vendedor->setRelation('user', $user), 'nueva'));
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $volver->with('success', __('¡Listo! Enviamos tu solicitud. Te avisaremos por correo cuando la revisemos.'));
    }
}
