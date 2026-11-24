{{-- Revisión antes de comprar una tarjeta: confirmar la compra o mandarla al carrito --}}
@extends('layouts.app')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('gift-cards.index') }}">{{ __('Tarjetas de regalo') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Confirmar compra') }}</li>
@stop

@section('content')
@php
    $camposOcultos = function () use ($datos) {
        $html = '';
        foreach (['monto', 'recipient_name', 'recipient_email', 'message', 'paymentMethod'] as $campo) {
            $html .= '<input type="hidden" name="' . $campo . '" value="' . e($datos[$campo] ?? '') . '">';
        }
        return $html;
    };
    $esTransferencia = \App\Support\Pagos::pideComprobante($paymentMethod);
@endphp
<div class="container py-2" style="max-width: 980px;">
    <h1 class="fw-bold mb-1">{{ __('Revisa tu compra') }}</h1>
    <p class="text-muted mb-4">{{ __('Todavía no se ha hecho ningún pedido. Confirma la compra o agrega la tarjeta al carrito para pagarla junto con otros productos.') }}</p>

    <div class="row g-4">
        <div class="col-md-5">
            <div style="background: linear-gradient(135deg, #12808c, #0b5f69); color: #fff; border-radius: 16px; padding: 22px; min-height: 170px; display: flex; flex-direction: column; justify-content: space-between; box-shadow: 0 10px 24px rgba(11,95,105,.25);">
                <div class="d-flex justify-content-between align-items-start">
                    <strong>{{ config('app.name') }}</strong>
                    <span>🎁 {{ __('Tarjeta de regalo') }}</span>
                </div>
                <div style="font-size: 34px; font-weight: 800;">Q{{ number_format($tarjeta['monto'], 2) }}</div>
                <div class="small">{{ __('Para: :nombre', ['nombre' => $tarjeta['recipient_name']]) }}</div>
            </div>
        </div>
        <div class="col-md-7">
            <table class="table mb-3">
                <tr><th class="w-40">{{ __('Monto') }}</th><td class="fw-bold">Q{{ number_format($tarjeta['monto'], 2) }}</td></tr>
                <tr><th>{{ __('Para') }}</th><td>{{ $tarjeta['recipient_name'] }}</td></tr>
                <tr><th>{{ __('Se envía a') }}</th><td>{{ $tarjeta['recipient_email'] }}</td></tr>
                @if($tarjeta['message'])<tr><th>{{ __('Mensaje') }}</th><td class="fst-italic">“{{ $tarjeta['message'] }}”</td></tr>@endif
                <tr><th>{{ __('Forma de pago') }}</th><td>{{ $paymentMethod->name }}</td></tr>
            </table>
            <p class="small text-muted mb-0">{{ __('La tarjeta se activa cuando confirmemos tu pago y se envía por correo con su código.') }}</p>
        </div>
    </div>

    @if($esTransferencia)
        <div class="p-4 my-4" style="background:#e3f4f5; border:1px solid #b9e2e5; border-radius:14px;">
            <h2 class="h5 fw-bold mb-1" style="color:#0b5f69;">{{ __('Cuentas para tu transferencia') }}</h2>
                <p class="small mb-2">{{ __('Al confirmar te daremos tu número de pedido para usarlo como referencia. Después sube tu comprobante en Mi cuenta → Mis pedidos.') }}</p>
                @include('checkout._cuentas_bancarias')
        </div>
    @endif

    <div class="d-flex flex-wrap gap-2 align-items-center mt-4">
        <form method="POST" action="{{ route('gift-cards.buy') }}" onsubmit="var f = this; if (f.dataset.enviado) { return false; } f.dataset.enviado = '1';" data-una-vez>
            @csrf
            {!! \App\Support\Compra::campo() !!}
            {!! $camposOcultos() !!}
            <input type="hidden" name="confirmado" value="1">
            <button class="btn btn-lg fw-bold px-4" style="background:#ffd43b; color:#292942; border-radius:999px;">{{ __('Confirmar compra') }}</button>
        </form>
        <form method="POST" action="{{ route('gift-cards.cart') }}">
            @csrf
            {!! $camposOcultos() !!}
            <button class="btn btn-lg btn-outline-secondary px-4" style="border-radius:999px;">🛒 {{ __('Agregar al carrito') }}</button>
        </form>
        <a href="{{ route('gift-cards.index') }}" onclick="if (history.length > 1) { history.back(); return false; }" class="btn btn-link">{{ __('Cambiar datos') }}</a>
    </div>
</div>
<script>
    window.addEventListener('pageshow', function () { document.querySelectorAll('[data-una-vez]').forEach(function (f) { delete f.dataset.enviado; }); });
</script>
@endsection
