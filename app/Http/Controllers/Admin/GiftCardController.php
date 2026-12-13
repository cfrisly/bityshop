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
        // Otros usuarios a los que se les puede asignar (uno mismo no)
        $usuarios = \App\User::where('is_active', true)->where('id', '!=', request()->user()->id)
            ->orderBy('name')->limit(1000)->get(['id', 'name', 'email'])
            ->reject(fn ($u) => GiftCard::mismoCorreo($u->email, request()->user()->email));

        return view('admin.gift-card.create', ['usuarios' => $usuarios]);
    }

    /** Emite una tarjeta: queda pendiente hasta que un gerente la autorice */
    public function store(Request $request)
    {
        $data = $request->validate([
            'monto' => ['required', 'numeric', 'min:1', 'max:100000'],
            'recipient_name' => ['required', 'string', 'max:100'],
            'recipient_email' => ['required', 'email', 'max:150', function ($attr, $valor, $fail) use ($request) {
                if (GiftCard::mismoCorreo($valor, $request->user()->email)) {
                    $fail(__('No puedes emitir una tarjeta para ti mismo. Asígnala a otro usuario.'));
                }
            }],
            'message' => ['nullable', 'string', 'max:300'],
            'issue_reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [
            'issue_reason.required' => __('Indica el motivo de la emisión (quien autorice lo verá).'),
            'issue_reason.min' => __('Describe un poco más el motivo de la emisión.'),
        ]);

        // Una sola tarjeta aunque se presione «Emitir» varias veces: mientras se envían los correos
        // (tarda unos segundos) los demás clics esperan y, si ya existe la misma tarjeta, se abre esa.
        $monto = round((float) $data['monto'], 2);
        try {
            return \Illuminate\Support\Facades\Cache::lock('emitir-tarjeta:' . $request->user()->id, 60)->block(45, function () use ($request, $data, $monto) {
                // Solo cuentan las pendientes o activas: una rechazada o cancelada se puede volver a emitir
                $repetida = GiftCard::where('source', GiftCard::ADMIN)
                    ->whereIn('status', [GiftCard::PENDIENTE_AUTORIZACION, GiftCard::ACTIVA])
                    ->where('issued_by', $request->user()->id)
                    ->where('recipient_email', $data['recipient_email'])
                    ->where('initial_amount', $monto)
                    ->where('created_at', '>=', now()->subMinutes(self::MINUTOS_REPETIDA))
                    ->latest('id')->first();
                if ($repetida) {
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
                    'issued_by' => $request->user()->id,
                    'issue_reason' => $data['issue_reason'],
                ]);

                TarjetasRegalo::avisarAutorizadores($card);

                flash()->info(__('La tarjeta :codigo quedó pendiente de autorización (gerente, administrador o superusuario).', ['codigo' => $card->codigoOculto()]));

                return redirect()->route('tienda.admin.gift-card.show', $card);
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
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

        $giftCard->update(['approved_by' => $request->user()->id, 'approved_at' => now()]);
        if ($giftCard->activar($request->user()->id, __('Autorizada por :nombre', ['nombre' => $request->user()->name]))) {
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

    private function puedeAutorizar($user, GiftCard $card): bool
    {
        return $this->motivoNoAutoriza($user, $card) === null;
    }

    private function motivoNoAutoriza($user, GiftCard $card): ?string
    {
        if ($card->status !== GiftCard::PENDIENTE_AUTORIZACION) {
            return __('Esta tarjeta no está pendiente de autorización.');
        }
        if (!$user->can(self::PERMISO_AUTORIZAR)) {
            return __('Solo un gerente, administrador o superusuario puede autorizar tarjetas de regalo.');
        }

        return $card->conflictoCon($user);
    }
}
