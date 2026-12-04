<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de usuarios y clientes (Admin → detalle del usuario / del cliente):
 * quién cambió qué, cuándo y desde qué IP, más los inicios de sesión.
 *
 * - Las contraseñas nunca se guardan: solo queda "Contraseña cambiada".
 * - Los cambios que pasan justo al crear la cuenta (enlazar Google, verificar el
 *   correo) se juntan con "Cuenta creada" para no llenar el historial de ruido.
 */
class Historial
{
    public const TABLA = 'historial';

    /** Con qué entró o se registró en esta petición (Google, Facebook); si no, Correo */
    public static ?string $metodo = null;

    /** Registros creados en esta petición: "tipo:id" => [id de la fila "creado", hora] */
    private static array $creados = [];

    private static ?bool $tablaLista = null;

    /** Campos que no interesan (cambian solos) */
    private const IGNORAR = ['updated_at', 'created_at', 'remember_token', 'login_count', 'last_login_at', 'ltv', 'last_purchase_at', 'deleted_at'];

    /** Campos que se muestran sin su valor */
    private const OCULTAR = ['password', 'google_id', 'facebook_id'];

    public const ETIQUETAS = [
        'name' => 'Nombre', 'email' => 'Correo', 'pending_email' => 'Correo por confirmar', 'email_verified_at' => 'Correo verificado',
        'birth_date' => 'Fecha de nacimiento', 'birth_date_set_at' => 'Fecha de nacimiento fijada', 'password' => 'Contraseña',
        'type' => 'Tipo', 'is_active' => 'Activo', 'customer_id' => 'Cliente enlazado', 'google_id' => 'Google', 'facebook_id' => 'Facebook',
        'firstname' => 'Nombre', 'lastname' => 'Apellido', 'phone' => 'Teléfono', 'company_name' => 'Empresa', 'tax_nr' => 'NIT',
        'registration_nr' => 'Registro', 'currency' => 'Moneda', 'timezone' => 'Zona horaria', 'customer_number' => 'Número de cliente',
        'default_billing_address_id' => 'Dirección de facturación', 'default_shipping_address_id' => 'Dirección de envío',
        'acquired_via' => 'Origen', 'acquisition_details' => 'Detalle de origen', 'roles' => 'Roles',
    ];

    public const ACCIONES = [
        'creado' => 'Cuenta creada', 'actualizado' => 'Datos actualizados', 'eliminado' => 'Eliminado', 'restaurado' => 'Restaurado',
        'roles' => 'Roles cambiados', 'inicio_sesion' => 'Inicio de sesión', 'inicio_fallido' => 'Contraseña incorrecta',
    ];

    public static function tipo(Model $modelo): string
    {
        return $modelo instanceof \App\User ? 'usuario' : 'cliente';
    }

    public static function alCrear(Model $modelo): void
    {
        $tipo = self::tipo($modelo);
        $detalle = $tipo === 'usuario'
            ? (request()->is('admin/*') ? __('Desde el panel de administración') : __('Registro con :metodo', ['metodo' => self::$metodo ?? __('correo')]))
            : null;

        $id = self::guardar($tipo, $modelo->getKey(), 'creado', null, $detalle);
        if ($id) {
            self::$creados[$tipo . ':' . $modelo->getKey()] = [$id, time()];
        }
    }

    public static function alActualizar(Model $modelo): void
    {
        $cambios = [];
        foreach ($modelo->getChanges() as $campo => $nuevo) {
            if (in_array($campo, self::IGNORAR, true)) {
                continue;
            }
            $antes = $modelo->getRawOriginal($campo);
            if (in_array($campo, self::OCULTAR, true)) {
                $cambios[$campo] = [$antes ? 'sí' : 'no', $nuevo ? ($campo === 'password' ? 'cambiada' : 'enlazado') : 'quitado'];
                continue;
            }
            if ($campo === 'is_active') {
                $cambios[$campo] = [$antes ? 'sí' : 'no', $nuevo ? 'sí' : 'no'];
                continue;
            }
            $cambios[$campo] = [self::valor($antes), self::valor($nuevo)];
        }
        if (!$cambios) {
            return;
        }

        $tipo = self::tipo($modelo);
        $clave = $tipo . ':' . $modelo->getKey();
        if (isset(self::$creados[$clave]) && time() - self::$creados[$clave][1] < 30 && self::tablaLista()) {
            // Recién creado en esta misma petición: se junta con "Cuenta creada"
            $fila = DB::table(self::TABLA)->where('id', self::$creados[$clave][0])->first();
            if ($fila) {
                $todos = array_merge(json_decode((string) $fila->cambios, true) ?: [], $cambios);
                DB::table(self::TABLA)->where('id', $fila->id)->update(['cambios' => json_encode($todos, JSON_UNESCAPED_UNICODE)]);

                return;
            }
        }

        self::guardar($tipo, $modelo->getKey(), 'actualizado', $cambios);
    }

    public static function alEliminar(Model $modelo): void
    {
        self::guardar(self::tipo($modelo), $modelo->getKey(), 'eliminado');
    }

    public static function alRestaurar(Model $modelo): void
    {
        self::guardar(self::tipo($modelo), $modelo->getKey(), 'restaurado');
    }

    public static function roles(Model $user, array $antes, array $despues): void
    {
        sort($antes);
        sort($despues);
        if ($antes !== $despues) {
            self::guardar('usuario', $user->getKey(), 'roles', ['roles' => [implode(', ', $antes) ?: '—', implode(', ', $despues) ?: '—']]);
        }
    }

    public static function inicioSesion($user, bool $recordado = false): void
    {
        $metodo = self::$metodo ?? ($recordado ? __('Sesión recordada') : __('Correo y contraseña'));
        self::guardar('usuario', $user->getAuthIdentifier(), 'inicio_sesion', null, $metodo, $user->getAuthIdentifier());
    }

    public static function inicioFallido($user): void
    {
        self::guardar('usuario', $user->getAuthIdentifier(), 'inicio_fallido', null, null, null);
    }

    /**
     * Historial de un usuario y su cliente (o de un cliente y su cuenta), lo más nuevo primero.
     *
     * @return Collection<object> con ->fecha, ->autor, ->accion, ->detalle, ->cambios, ->ip, ->de
     */
    public static function de(?int $usuarioId, ?int $clienteId, int $limite = 100): Collection
    {
        if (!self::tablaLista() || (!$usuarioId && !$clienteId)) {
            return collect();
        }

        $filas = DB::table(self::TABLA)
            ->where(function ($q) use ($usuarioId, $clienteId) {
                if ($usuarioId) {
                    $q->orWhere(fn ($w) => $w->where('sujeto_tipo', 'usuario')->where('sujeto_id', $usuarioId));
                }
                if ($clienteId) {
                    $q->orWhere(fn ($w) => $w->where('sujeto_tipo', 'cliente')->where('sujeto_id', $clienteId));
                }
            })
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit($limite)->get();

        $autores = \App\User::withTrashed()->whereIn('id', $filas->pluck('autor_id')->filter()->unique())->pluck('name', 'id');

        return $filas->map(fn ($f) => (object) [
            'fecha' => \Illuminate\Support\Carbon::parse($f->created_at),
            'autor' => $f->autor_id ? ($autores[$f->autor_id] ?? __('Usuario #:id', ['id' => $f->autor_id])) : __('Sistema'),
            'propio' => $f->sujeto_tipo === 'usuario' ? (int) $f->autor_id === (int) $f->sujeto_id : false,
            'accion' => __(self::ACCIONES[$f->accion] ?? $f->accion),
            'tipo_accion' => $f->accion,
            'de' => $f->sujeto_tipo === 'usuario' ? __('Cuenta') : __('Cliente'),
            'detalle' => $f->detalle,
            'cambios' => collect(json_decode((string) $f->cambios, true) ?: [])
                ->map(fn ($par, $campo) => ['campo' => __(self::ETIQUETAS[$campo] ?? $campo), 'antes' => $par[0] ?? null, 'despues' => $par[1] ?? null])
                ->values(),
            'ip' => $f->ip,
        ]);
    }

    private static function guardar(string $tipo, $id, string $accion, ?array $cambios = null, ?string $detalle = null, $autor = false): ?int
    {
        if (!self::tablaLista()) {
            return null;
        }

        try {
            return DB::table(self::TABLA)->insertGetId([
                'sujeto_tipo' => $tipo,
                'sujeto_id' => $id,
                'autor_id' => $autor === false ? Auth::id() : $autor,
                'accion' => $accion,
                'cambios' => $cambios ? json_encode($cambios, JSON_UNESCAPED_UNICODE) : null,
                'detalle' => $detalle ? mb_substr($detalle, 0, 250) : null,
                'ip' => app()->runningInConsole() && !app()->runningUnitTests() ? null : request()->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e); // que el historial nunca impida guardar un cambio

            return null;
        }
    }

    private static function valor($v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if ($v instanceof \DateTimeInterface) {
            return $v->format('d/m/Y H:i');
        }
        if (is_bool($v)) {
            return $v ? 'sí' : 'no';
        }
        if ($v instanceof \BackedEnum) {
            return (string) $v->value;
        }
        if (is_object($v) && method_exists($v, 'value')) {
            return (string) $v->value();
        }
        if (is_array($v)) {
            return json_encode($v, JSON_UNESCAPED_UNICODE);
        }

        return mb_substr((string) $v, 0, 200);
    }

    private static function tablaLista(): bool
    {
        return self::$tablaLista ??= Schema::hasTable(self::TABLA);
    }

    /** Para pruebas: empezar limpio */
    public static function olvidar(): void
    {
        self::$creados = [];
        self::$metodo = null;
        self::$tablaLista = null;
    }
}
