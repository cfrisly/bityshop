<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GiftCard;
use App\Support\TarjetasRegalo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin → Tienda → Tarjetas de regalo.
 *
 * Emitir: cualquier usuario con "create gift cards" (rol admin). La tarjeta queda
 * PENDIENTE DE AUTORIZACIÓN y no se puede usar.
 * Autorizar / rechazar: solo con el permiso "approve gift cards", y nunca quien la
 * emitió o la compró (tampoco el superusuario). Al autorizarla se activa y se envía por correo.
 */
class GiftCardController extends Controller
{
    /** Misma tarjeta (emisor, destinatario y monto) dentro de estos minutos = clic repetido */
    public const MINUTOS_REPETIDA = 2;

    public const PERMISO_AUTORIZAR = 'approve gift cards';

    public function index(Request $request)
    {
        $estado = $request->input('estado');
        $buscar = trim((string) $request->input('buscar'));

        $tarjetas = GiftCard::query()
            ->with(['issuer', 'approver', 'purchaser', 'comprobante'])
            ->when($estado, fn ($q) => $q->where('status', $estado))
            ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w
                // Código completo o los últimos 4: buscar por partes permitiría adivinarlo
                ->where('code', GiftCard::normalizarCodigo($buscar))
                ->when(preg_match('/^[A-Za-z0-9]{4}$/', $buscar), fn ($c) => $c->orWhere('code', 'like', '%-' . strtoupper($buscar)))
                ->orWhere('recipient_email', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $buscar) . '%')
                ->orWhere('recipient_name', 'like', '%' . str_replace(['%', '_'], ['\%', '\_'], $buscar) . '%')))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.gift-card.index', [
            'tarjetas' => $tarjetas,
            'estado' => $estado,
            'buscar' => $buscar,
            'pendientes' => GiftCard::where('status', GiftCard::PENDIENTE_AUTORIZACION)->count(),
        ]);
    }

    public function create()
    {
        // Usuarios a los que se les puede asignar (también uno mismo: esa la autoriza otra persona)
        $usuarios = \App\User::where('is_active', true)
            ->orderBy('name')->limit(1000)->get(['id', 'name', 'email']);

        return view('admin.gift-card.create', ['usuarios' => $usuarios, 'empresas' => GiftCard::empresasAnteriores()]);
    }

    /** Emite una tarjeta: queda pendiente hasta que un gerente la autorice */
    public function store(Request $request)
    {
        $data = $request->validate([
            'monto' => ['required', 'numeric', 'min:1', 'max:100000'],
            'recipient_name' => ['required', 'string', 'max:100'],
            // Para uno mismo sí se puede emitir, pero la tiene que autorizar otra persona
            'recipient_email' => ['required', 'email', 'max:150'],
            'message' => ['nullable', 'string', 'max:300'],
            'issue_reason' => ['required', 'string', 'min:5', 'max:500'],
            // A nombre de una empresa (opcional): nombre obligatorio; logo nuevo o el de una empresa anterior
            'de_empresa' => ['nullable', 'boolean'],
            'empresa_nombre' => ['nullable', 'required_if_accepted:de_empresa', 'string', 'max:120'],
            'empresa_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=40,min_height=40,max_width=4000,max_height=4000'],
            'empresa_anterior' => ['nullable', 'integer', 'exists:gift_cards,id'],
        ], [
            'empresa_nombre.required_if_accepted' => __('Escribe el nombre de la empresa.'),
            'empresa_logo.image' => __('El logo tiene que ser una imagen PNG, JPG o WEBP.'),
            'empresa_logo.mimes' => __('El logo tiene que ser una imagen PNG, JPG o WEBP.'),
            'empresa_logo.max' => __('El logo no puede pesar más de 2 MB.'),
            'empresa_logo.dimensions' => __('El logo tiene que medir entre 40 y 4000 píxeles por lado.'),
            'issue_reason.required' => __('Indica el motivo de la emisión (quien autorice lo verá).'),
            'issue_reason.min' => __('Describe un poco más el motivo de la emisión.'),
        ]);

        // Una sola tarjeta aunque se presione «Emitir» varias veces: mientras se envían los correos
        // (tarda unos segundos) los demás clics esperan y, si ya existe la misma tarjeta, se abre esa.
        $monto = round((float) $data['monto'], 2);
        $empresa = $this->empresaDe($request, $data);
        try {
            return \Illuminate\Support\Facades\Cache::lock('emitir-tarjeta:' . $request->user()->id, 60)->block(45, function () use ($request, $data, $monto, $empresa) {
                // Solo cuentan las pendientes o activas: una rechazada o cancelada se puede volver a emitir
                $repetida = GiftCard::where('source', GiftCard::ADMIN)
                    ->whereIn('status', [GiftCard::PENDIENTE_AUTORIZACION, GiftCard::ACTIVA])
                    ->where('issued_by', $request->user()->id)
                    ->where('recipient_email', $data['recipient_email'])
                    ->where('initial_amount', $monto)
                    ->where('created_at', '>=', now()->subMinutes(self::MINUTOS_REPETIDA))
                    ->latest('id')->first();
                if ($repetida) {
                    $this->borrarLogoNuevo($empresa, $repetida);
                    flash()->info(__('Esta tarjeta ya se había emitido hace un momento (:codigo); no se creó otra. Si de verdad necesitas una igual, espera :min minutos.', ['codigo' => $repetida->codigoOculto(), 'min' => self::MINUTOS_REPETIDA]));

                    return redirect()->route('tienda.admin.gift-card.show', $repetida);
                }

                $card = GiftCard::create([
                    'code' => GiftCard::generarCodigo(),
                    'initial_amount' => $monto,
                    'balance' => 0,
                    'status' => GiftCard::PENDIENTE_AUTORIZACION,
                    'source' => GiftCard::ADMIN,
                    'recipient_name' => $data['recipient_name'],
                    'recipient_email' => $data['recipient_email'],
                    'message' => $data['message'] ?? null,
                    'empresa_nombre' => $empresa['nombre'],
                    'empresa_logo' => $empresa['logo'],
                    'issued_by' => $request->user()->id,
                    'issue_reason' => $data['issue_reason'],
                ]);

                TarjetasRegalo::avisarAutorizadores($card);

                flash()->info(GiftCard::mismoCorreo($card->recipient_email, $request->user()->email)
                    ? __('La tarjeta :codigo es para ti: quedó pendiente hasta que otra persona autorizada (gerente, administrador o superusuario) la autorice.', ['codigo' => $card->codigoOculto()])
                    : __('La tarjeta :codigo quedó pendiente de autorización. Puedes autorizarla tú mismo confirmando tu contraseña, o esperar a que la autorice otra persona.', ['codigo' => $card->codigoOculto()]));

                return redirect()->route('tienda.admin.gift-card.show', $card);
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            $this->borrarLogoNuevo($empresa);
            flash()->warning(__('La tarjeta se está emitiendo. Espera unos segundos y revisa la lista antes de intentarlo de nuevo.'));

            return redirect()->route('tienda.admin.gift-card.index');
        }
    }

    public function show(Request $request, GiftCard $giftCard)
    {
        $giftCard->load(['transactions.user', 'issuer', 'approver', 'rejecter', 'purchaser']);

        return view('admin.gift-card.show', [
            'card' => $giftCard,
            'puedeAutorizar' => $this->puedeAutorizar($request->user(), $giftCard),
            'motivoNoAutoriza' => $this->motivoNoAutoriza($request->user(), $giftCard),
            'pideContrasena' => $this->pideContrasena($request->user(), $giftCard),
            'order' => $giftCard->order_id ? \Vanilo\Order\Models\OrderProxy::find($giftCard->order_id) : null,
        ]);
    }

    public function approve(Request $request, GiftCard $giftCard)
    {
        // Segundo clic en «Autorizar» (o recarga): ya quedó autorizada, se muestra sin error ni otro correo
        if ($giftCard->status === GiftCard::ACTIVA && (int) $giftCard->approved_by === (int) $request->user()->id) {
            flash()->info(__('Esta tarjeta ya estaba autorizada y enviada.'));

            return redirect()->route('tienda.admin.gift-card.show', $giftCard);
        }
        abort_unless($this->puedeAutorizar($request->user(), $giftCard), 403, $this->motivoNoAutoriza($request->user(), $giftCard));

        $nota = __('Autorizada por :nombre', ['nombre' => $request->user()->name]);
        if ($this->pideContrasena($request->user(), $giftCard)) {
            $this->verificarContrasena($request);
            $nota = __('Autorizada por :nombre, quien la emitió (confirmó su contraseña)', ['nombre' => $request->user()->name]);
        }

        $giftCard->update(['approved_by' => $request->user()->id, 'approved_at' => now()]);
        if ($giftCard->activar($request->user()->id, $nota)) {
            TarjetasRegalo::enviar($giftCard->fresh());
        }

        flash()->success(__('Tarjeta autorizada y enviada a :correo.', ['correo' => $giftCard->recipient_email]));

        return redirect()->route('tienda.admin.gift-card.show', $giftCard);
    }

    public function reject(Request $request, GiftCard $giftCard)
    {
        abort_unless($this->puedeAutorizar($request->user(), $giftCard), 403, $this->motivoNoAutoriza($request->user(), $giftCard));
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'min:3', 'max:500']], [
            'rejection_reason.required' => __('Indica por qué no se autoriza.'),
        ]);

        $giftCard->update([
            'status' => GiftCard::RECHAZADA,
            'rejected_by' => $request->user()->id,
            'rejection_reason' => $data['rejection_reason'],
        ]);

        flash()->warning(__('La tarjeta :codigo no fue autorizada.', ['codigo' => $giftCard->codigoOculto()]));

        return redirect()->route('tienda.admin.gift-card.show', $giftCard);
    }

    /** Reenvía el código a quien recibe la tarjeta (el personal no lo ve) */
    public function resend(Request $request, GiftCard $giftCard)
    {
        abort_unless($giftCard->sePuedeUsar(), 422, __('Esta tarjeta ya no está vigente.'));
        TarjetasRegalo::enviar($giftCard);
        $giftCard->registrar('resend', 0, null, $request->user()->id);
        flash()->success(__('Código reenviado a :correo.', ['correo' => $giftCard->recipient_email ?: $giftCard->purchaser?->email]));

        return redirect()->route('tienda.admin.gift-card.show', $giftCard);
    }

    /** Anula una tarjeta: deja de poder usarse y su saldo se pierde */
    public function cancel(Request $request, GiftCard $giftCard)
    {
        $data = $request->validate(['nota' => ['required', 'string', 'min:3', 'max:250']], [
            'nota.required' => __('Indica por qué se anula la tarjeta.'),
        ]);
        abort_if(in_array($giftCard->status, [GiftCard::CANCELADA, GiftCard::RECHAZADA], true), 422, __('Esta tarjeta ya no está vigente.'));

        DB::transaction(function () use ($giftCard, $request, $data) {
            $card = GiftCard::whereKey($giftCard->id)->lockForUpdate()->first();
            $saldo = (float) $card->balance;
            $card->update(['status' => GiftCard::CANCELADA, 'balance' => 0]);
            $card->registrar('cancel', -$saldo, null, $request->user()->id, $data['nota']);
        });

        flash()->info(__('La tarjeta :codigo fue anulada.', ['codigo' => $giftCard->codigoOculto()]));

        return redirect()->route('tienda.admin.gift-card.show', $giftCard);
    }

    /** ['nombre' => ?, 'logo' => ruta|null, 'nuevo' => bool] de la empresa elegida al emitir */
    private function empresaDe(Request $request, array $data): array
    {
        if (!$request->boolean('de_empresa') || trim((string) ($data['empresa_nombre'] ?? '')) === '') {
            return ['nombre' => null, 'logo' => null, 'nuevo' => false];
        }
        $nombre = trim($data['empresa_nombre']);
        if ($request->hasFile('empresa_logo')) {
            return ['nombre' => $nombre, 'logo' => $request->file('empresa_logo')->store(GiftCard::CARPETA_LOGOS, 'public'), 'nuevo' => true];
        }
        // Sin archivo nuevo: el logo de la empresa anterior elegida (solo si es de esa carpeta)
        $anterior = !empty($data['empresa_anterior']) ? GiftCard::find($data['empresa_anterior']) : null;
        $logo = $anterior?->empresa_logo && str_starts_with($anterior->empresa_logo, GiftCard::CARPETA_LOGOS . '/') ? $anterior->empresa_logo : null;

        return ['nombre' => $nombre, 'logo' => $logo, 'nuevo' => false];
    }

    /** Si al final no se creó la tarjeta (doble clic), no se deja el logo recién subido sin usar */
    private function borrarLogoNuevo(array $empresa, ?GiftCard $existente = null): void
    {
        if ($empresa['nuevo'] && $empresa['logo'] && $empresa['logo'] !== $existente?->empresa_logo) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete($empresa['logo']);
        }
    }

    private function puedeAutorizar($user, GiftCard $card): bool
    {
        return $this->motivoNoAutoriza($user, $card) === null;
    }

    /**
     * Quien emitió la tarjeta en el admin puede autorizarla confirmando su contraseña, salvo que
     * sea para él mismo: en ese caso la autoriza otra persona. Las que vienen de una compra
     * (quien la compró confirmó su propio pago) siguen necesitando a otra persona.
     */
    private function motivoNoAutoriza($user, GiftCard $card): ?string
    {
        if ($card->status !== GiftCard::PENDIENTE_AUTORIZACION) {
            return __('Esta tarjeta no está pendiente de autorización.');
        }
        if (!$user->can(self::PERMISO_AUTORIZAR)) {
            return __('Solo un gerente, administrador o superusuario puede autorizar tarjetas de regalo.');
        }
        if (GiftCard::mismoCorreo($card->recipient_email, $user->email) && $this->laEmitio($user, $card)) {
            return __('Esta tarjeta es para ti: la tiene que autorizar otra persona autorizada (gerente, administrador o superusuario).');
        }
        if ($this->pideContrasena($user, $card)) {
            return null;
        }

        return $card->conflictoCon($user);
    }

    private function laEmitio($user, GiftCard $card): bool
    {
        return $card->issued_by !== null && (int) $card->issued_by === (int) $user->id;
    }

    /** Emitida por este usuario en el admin para otra persona: la puede autorizar él con su contraseña */
    private function pideContrasena($user, GiftCard $card): bool
    {
        return $this->laEmitio($user, $card)
            && $card->source === GiftCard::ADMIN
            && ($card->purchaser_id === null || (int) $card->purchaser_id !== (int) $user->id)
            && !GiftCard::mismoCorreo($card->recipient_email, $user->email);
    }

    /** Confirma que quien autoriza es quien inició sesión: pide su contraseña (5 intentos cada 5 minutos) */
    private function verificarContrasena(Request $request): void
    {
        $llave = 'autorizar-tarjeta:' . $request->user()->id;
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($llave, 5)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'password' => __('Demasiados intentos. Espera :min minutos e inténtalo de nuevo.', ['min' => ceil(\Illuminate\Support\Facades\RateLimiter::availableIn($llave) / 60)]),
            ]);
        }
        $request->validate(['password' => ['required', 'string']], ['password.required' => __('Escribe tu contraseña para confirmar que eres tú.')]);
        if (!\Illuminate\Support\Facades\Hash::check($request->input('password'), $request->user()->password)) {
            \Illuminate\Support\Facades\RateLimiter::hit($llave, 300);
            throw \Illuminate\Validation\ValidationException::withMessages(['password' => __('La contraseña no es correcta.')]);
        }
        \Illuminate\Support\Facades\RateLimiter::clear($llave);
    }
}
