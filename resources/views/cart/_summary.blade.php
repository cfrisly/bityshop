@php
    $sumSubtotal = \App\Support\Carrito::subtotal();
    $sumDescuento = \App\Support\Carrito::descuento();
    $sumBase = \App\Support\Carrito::totalSinEnvio();
@endphp
<table class="table table-borderless table-condensed">
    <tr>
        <th class="pl-0">{{ __('Products') }}:</th>
        <td>{{ format_price($sumSubtotal) }}</td>
    </tr>
    @if($sumDescuento < 0)
    <tr class="text-success">
        <th class="pl-0">{{ __('Descuento:') }}</th>
        <td>-{{ format_price(abs($sumDescuento)) }}</td>
    </tr>
    @endif
    @if(\App\Support\Carrito::regalo())
    <tr>
        <th class="pl-0">{{ __('Empaque regalo:') }}</th>
        <td>{{ \App\Support\Carrito::costoRegalo() > 0 ? format_price(\App\Support\Carrito::costoRegalo()) : 'Gratis' }}</td>
    </tr>
    @endif
    @if(isset($shippingOptions) && $shippingOptions->isNotEmpty())
    <tr>
        <th class="pl-0">{{ __('Envío:') }}</th>
        <td data-resumen-envio>{{ __('Elige una opción') }}</td>
    </tr>
    @endif
</table>

@php $sumTarjetas = \App\Support\TarjetasRegalo::saldoAplicado(); @endphp
@if($sumTarjetas > 0)
<table class="table table-borderless table-condensed mb-0">
    <tr class="text-success">
        <th class="pl-0">{{ __('Tarjeta de regalo') }}:</th>
        <td data-resumen-tarjeta>-{{ format_price(min($sumTarjetas, $sumBase)) }}</td>
    </tr>
</table>
@endif

<h5>{{ __('Total') }}:</h5>
<h3 data-resumen-total data-base="{{ $sumBase }}" data-tarjeta="{{ $sumTarjetas }}">{{ format_price(max(0, $sumBase - $sumTarjetas)) }}</h3>

<hr>
