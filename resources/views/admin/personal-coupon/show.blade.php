@extends('appshell::layouts.private')

@section('title')
    {{ __('Cupón para :nombre', ['nombre' => $cupon->user?->name]) }}
@stop

@section('content')
<div class="row">
    <div class="col-lg-7">
        <x-appshell::card accent="secondary">
            <x-slot:title>{{ __('Detalles') }}</x-slot:title>
            <table class="table table-sm mb-0">
                <tr><th class="w-40">{{ __('Cliente') }}</th><td>{{ $cupon->user?->name }} &lt;{{ $cupon->user?->email }}&gt;</td></tr>
                <tr><th>{{ __('Beneficio') }}</th><td class="fw-bold">{{ $cupon->beneficioTexto() }}</td></tr>
                <tr><th>{{ __('Estado') }}</th><td><span class="badge bg-{{ $cupon->estadoColor() }}">{{ $cupon->estadoTexto() }}</span></td></tr>
                <tr><th>{{ __('Código') }}</th><td>@if($cupon->coupon)<code class="fs-6">{{ $cupon->coupon->code }}</code> <small class="text-muted">({{ __('solo lo puede usar este cliente') }})</small>@else — @endif</td></tr>
                <tr><th>{{ __('Vigencia') }}</th><td>{{ $cupon->expires_at ? __('Del :desde al :hasta', ['desde' => $cupon->starts_at?->format('d/m/Y'), 'hasta' => $cupon->expires_at->format('d/m/Y')]) : trans_choice('{1} 1 día desde que se autorice|[2,*] :count días desde que se autorice', $cupon->dias) }}</td></tr>
                <tr><th>{{ __('Motivo') }}</th><td>{{ $cupon->origen === \App\Models\CuponPersonal::CUMPLEANOS ? '🎂 ' : '' }}{{ $cupon->motivo }}</td></tr>
                <tr><th>{{ __('Pedido por') }}</th><td>{{ $cupon->issuer?->name ?? __('Automático') }} · {{ $cupon->created_at->format('d/m/Y H:i') }}</td></tr>
                @if($cupon->approved_at)<tr><th>{{ __('Autorizado por') }}</th><td>{{ $cupon->approver?->name ?? __('Automático') }} · {{ $cupon->approved_at->format('d/m/Y H:i') }}</td></tr>@endif
                @if($cupon->rejection_reason)<tr><th>{{ __('Motivo del rechazo') }}</th><td>{{ $cupon->rejection_reason }}</td></tr>@endif
            </table>
        </x-appshell::card>
    </div>
    <div class="col-lg-5">
        @if($cupon->status === \App\Models\CuponPersonal::PENDIENTE)
            <x-appshell::card accent="warning">
                <x-slot:title>{{ __('Autorización') }}</x-slot:title>
                @if($motivoNoAutoriza)
                    <div class="alert alert-light border mb-0">🔒 {{ $motivoNoAutoriza }}</div>
                @else
                    <form method="POST" action="{{ route('tienda.admin.personal-coupon.approve', $cupon) }}" data-un-solo-envio class="mb-3" onsubmit="return confirm(@js(__('¿Autorizar este cupón y enviarlo al cliente?')))">
                        @csrf
                        <button class="btn btn-success w-100">✔ {{ __('Autorizar y enviar') }}</button>
                    </form>
                    <form method="POST" action="{{ route('tienda.admin.personal-coupon.reject', $cupon) }}">
                        @csrf
                        <textarea name="rejection_reason" class="form-control form-control-sm mb-2" rows="2" placeholder="{{ __('Motivo del rechazo') }}" required maxlength="500"></textarea>
                        <button class="btn btn-outline-danger w-100">✖ {{ __('No autorizar') }}</button>
                    </form>
                @endif
            </x-appshell::card>
        @endif
        @can('edit personal coupons')
            @if(in_array($cupon->status, [\App\Models\CuponPersonal::PENDIENTE, \App\Models\CuponPersonal::ACTIVO], true) && !$cupon->usado() && !$cupon->vencido())
                <x-appshell::card accent="danger">
                    <x-slot:title>{{ __('Cancelar cupón') }}</x-slot:title>
                    <form method="POST" action="{{ route('tienda.admin.personal-coupon.cancel', $cupon) }}" onsubmit="return confirm(@js(__('¿Cancelar este cupón? El cliente ya no lo podrá usar.')))">
                        @csrf
                        <button class="btn btn-sm btn-outline-danger">{{ __('Cancelar cupón') }}</button>
                    </form>
                </x-appshell::card>
            @endif
        @endcan
        <a href="{{ route('tienda.admin.personal-coupon.index') }}" class="btn btn-link">&larr; {{ __('Volver a los cupones') }}</a>
    </div>
</div>
    @include('admin._un-solo-envio')
@stop
