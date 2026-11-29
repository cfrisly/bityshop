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

@php
    $sumTarjetas = \App\Support\TarjetasRegalo::saldoAplicado();
    // Las tarjetas que se compran no se pagan con otra tarjeta
    $sumNoPagable = \App\Support\TarjetasRegalo::noPagableConTarjeta();
    $sumUsado = max(0, min($sumTarjetas, $sumBase - $sumNoPagable));
@endphp
@if($sumTarjetas > 0)
<table class="table table-borderless table-condensed mb-0">
    <tr class="text-success">
        <th class="pl-0">{{ __('Tarjeta de regalo') }}:</th>
        <td data-resumen-tarjeta>-{{ format_price($sumUsado) }}</td>
    </tr>
</table>
@endif

<h5>{{ __('Total') }}:</h5>
<h3 data-resumen-total data-base="{{ $sumBase }}" data-tarjeta="{{ $sumTarjetas }}" data-envio-gratis="{{ \App\Support\Cupones::envioGratis() ? 1 : 0 }}" data-no-pagable="{{ $sumNoPagable }}">{{ format_price($sumBase - $sumUsado) }}</h3>

<hr>
