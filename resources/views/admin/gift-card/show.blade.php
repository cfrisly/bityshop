@extends('appshell::layouts.private')

@section('title')
    {{ __('Tarjeta de regalo') }} {{ $card->codigoOculto() }}
@stop

@section('content')
<div class="row">
    <div class="col-lg-7">
        <x-appshell::card accent="secondary">
            <x-slot:title>{{ __('Detalles') }}</x-slot:title>
            <table class="table table-sm mb-0">
                <tr><th class="w-40">{{ __('Código') }}</th><td>
                    <code>{{ $card->codigoOculto() }}</code> <small class="text-muted">({{ __('el código completo solo lo ve quien recibe la tarjeta') }})</small>
                </td></tr>
                <tr><th>{{ __('Estado') }}</th><td><span class="badge bg-{{ $card->estadoColor() }}">{{ $card->estadoTexto() }}</span></td></tr>
                <tr><th>{{ __('Monto') }}</th><td>Q{{ number_format($card->initial_amount, 2) }}</td></tr>
                <tr><th>{{ __('Saldo') }}</th><td class="fw-bold">Q{{ number_format($card->balance, 2) }}</td></tr>
                <tr><th>{{ __('Para') }}</th><td>{{ $card->recipient_name }} &lt;{{ $card->recipient_email }}&gt;</td></tr>
                @if($card->message)<tr><th>{{ __('Mensaje') }}</th><td>“{{ $card->message }}”</td></tr>@endif
                @if($card->esDeEmpresa())
                    <tr><th>{{ __('A nombre de') }}</th><td>
                        <div class="d-flex align-items-center gap-2">
                            @if($card->urlLogoEmpresa())
                                <img src="{{ $card->urlLogoEmpresa() }}" alt="{{ $card->empresa_nombre }}" class="border rounded bg-white p-1" style="max-height: 48px; max-width: 120px; object-fit: contain">
                            @endif
                            <strong>🏢 {{ $card->empresa_nombre }}</strong>
                        </div>
                    </td></tr>
                @endif
                <tr><th>{{ __('Origen') }}</th><td>
                    @if($card->source === \App\Models\GiftCard::COMPRA)
                        {{ __('Comprada en la tienda por :nombre', ['nombre' => $card->purchaser?->name ?? '—']) }}
                        @if($order) · <a href="{{ route('vanilo.admin.order.show', $order) }}">{{ __('Pedido :numero', ['numero' => $order->number]) }}</a>@endif
                    @else
                        {{ __('Emitida por :nombre el :fecha', ['nombre' => $card->issuer?->name ?? '—', 'fecha' => $card->created_at->format('d/m/Y H:i')]) }}
                    @endif
                </td></tr>
                @if($card->issue_reason)<tr><th>{{ __('Motivo de la emisión') }}</th><td>{{ $card->issue_reason }}</td></tr>@endif
                @if($card->approved_at)<tr><th>{{ __('Autorizada por') }}</th><td>{{ $card->approver?->name }} · {{ $card->approved_at->format('d/m/Y H:i') }}</td></tr>@endif
                @if($card->rejected_by)<tr><th>{{ __('Rechazada por') }}</th><td>{{ $card->rejecter?->name }} · {{ $card->rejection_reason }}</td></tr>@endif
                <tr><th>{{ __('Activada') }}</th><td>{{ $card->activated_at?->format('d/m/Y H:i') ?? '—' }}</td></tr>
                <tr><th>{{ __('Vence') }}</th><td>{{ $card->expires_at?->format('d/m/Y') ?? ($card->activated_at ? __('No vence') : '—') }}</td></tr>
            </table>
        </x-appshell::card>

        <x-appshell::card accent="secondary">
            <x-slot:title>{{ __('Movimientos') }}</x-slot:title>
            @if($card->transactions->isEmpty())
                <p class="text-muted mb-0">{{ __('Todavía no hay movimientos.') }}</p>
            @else
                <table class="table table-sm mb-0">
                    <thead><tr><th>{{ __('Fecha') }}</th><th>{{ __('Movimiento') }}</th><th class="text-end">{{ __('Monto') }}</th><th class="text-end">{{ __('Saldo') }}</th><th>{{ __('Detalle') }}</th></tr></thead>
                    <tbody>
                    @foreach($card->transactions as $tx)
                        <tr>
                            <td>{{ $tx->created_at->format('d/m/Y H:i') }}</td>
                            <td>{{ $tx->tipoTexto() }}</td>
                            <td class="text-end {{ $tx->amount < 0 ? 'text-danger' : 'text-success' }}">{{ $tx->amount < 0 ? '-' : '+' }}Q{{ number_format(abs($tx->amount), 2) }}</td>
                            <td class="text-end">Q{{ number_format($tx->balance_after, 2) }}</td>
                            <td class="small">
                                @if($tx->order_id) {{ __('Pedido') }} #{{ \Vanilo\Order\Models\OrderProxy::find($tx->order_id)?->number }} @endif
                                {{ $tx->note }} @if($tx->user) <span class="text-muted">· {{ $tx->user->name }}</span> @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </x-appshell::card>
    </div>

    <div class="col-lg-5">
        @if($card->status === \App\Models\GiftCard::PENDIENTE_AUTORIZACION)
            <x-appshell::card accent="warning">
                <x-slot:title>{{ __('Autorización') }}</x-slot:title>
                @if($puedeAutorizar)
                    <p>{{ __('Revisa el monto, el destinatario y el motivo. Al autorizarla se activa y se envía por correo.') }}</p>
                    <form method="POST" action="{{ route('tienda.admin.gift-card.approve', $card) }}" data-un-solo-envio class="mb-3"
                          onsubmit="return confirm(@js(__('¿Autorizar la tarjeta de :monto para :nombre?', ['monto' => 'Q' . number_format($card->initial_amount, 2), 'nombre' => $card->recipient_name])))">
                        @csrf
                        @if($pideContrasena)
                            {{-- La emitió quien la autoriza: se confirma con su contraseña que es esa persona --}}
                            <div class="alert alert-info small py-2 mb-2">🔐 {{ __('Tú emitiste esta tarjeta. Para autorizarla confirma tu contraseña.') }}</div>
                            <label class="form-label small fw-bold mb-1" for="password-autorizar">{{ __('Tu contraseña') }}</label>
                            <input type="password" name="password" id="password-autorizar" autocomplete="current-password" required
                                   class="form-control form-control-sm mb-2 @error('password') is-invalid @enderror">
                            @error('password') <div class="invalid-feedback d-block mb-2">{{ $message }}</div> @enderror
                        @endif
                        <button class="btn btn-success w-100">✔ {{ __('Autorizar y enviar') }}</button>
                    </form>
                    <form method="POST" action="{{ route('tienda.admin.gift-card.reject', $card) }}">
                        @csrf
                        <textarea name="rejection_reason" class="form-control form-control-sm mb-2 @error('rejection_reason') is-invalid @enderror" rows="2" placeholder="{{ __('Motivo del rechazo') }}" required maxlength="500"></textarea>
                        @error('rejection_reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <button class="btn btn-outline-danger w-100">✖ {{ __('No autorizar') }}</button>
                    </form>
                @else
                    <div class="alert alert-light border mb-0">🔒 {{ $motivoNoAutoriza }}</div>
                @endif
            </x-appshell::card>
        @endif

        @can('edit gift cards')
            @if($card->sePuedeUsar())
                <x-appshell::card accent="info">
                    <x-slot:title>{{ __('Reenviar al cliente') }}</x-slot:title>
                    <p class="small text-muted">{{ __('Envía otra vez el código por correo a :correo.', ['correo' => $card->recipient_email ?: $card->purchaser?->email]) }}</p>
                    <form method="POST" action="{{ route('tienda.admin.gift-card.resend', $card) }}">
                        @csrf
                        <button class="btn btn-sm btn-outline-primary">{{ __('Reenviar código') }}</button>
                    </form>
                </x-appshell::card>
            @endif
            @if(!in_array($card->status, [\App\Models\GiftCard::CANCELADA, \App\Models\GiftCard::RECHAZADA], true))
                <x-appshell::card accent="danger">
                    <x-slot:title>{{ __('Anular tarjeta') }}</x-slot:title>
                    <p class="small text-muted">{{ __('La tarjeta deja de poder usarse y su saldo se pierde. Queda registrado quién la anuló.') }}</p>
                    <form method="POST" action="{{ route('tienda.admin.gift-card.cancel', $card) }}"
                          onsubmit="return confirm(@js(__('¿Anular esta tarjeta? No se puede deshacer.')))">
                        @csrf
                        <input type="text" name="nota" class="form-control form-control-sm mb-2 @error('nota') is-invalid @enderror" placeholder="{{ __('Motivo de la anulación') }}" required maxlength="250">
                        @error('nota') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <button class="btn btn-sm btn-outline-danger">{{ __('Anular') }}</button>
                    </form>
                </x-appshell::card>
            @endif
        @endcan

        <a href="{{ route('tienda.admin.gift-card.index') }}" class="btn btn-link">&larr; {{ __('Volver a las tarjetas') }}</a>
    </div>
</div>
    @include('admin._un-solo-envio')
@stop
