{{-- Código de la tarjeta de regalo comprada en el pedido. Variable: $tarjetasDelArticulo --}}
@foreach ($tarjetasDelArticulo as $t)
    <div class="small mt-1">
        @if ($t->status === \App\Models\GiftCard::ACTIVA)
            @if (\App\Models\GiftCard::mismoCorreo($t->recipient_email, auth()->user()->email))
                {{ __('Código de la tarjeta:') }} <code class="fs-6 fw-bold user-select-all">{{ $t->code }}</code>
                @unless ($t->sePuedeUsar()) <span class="badge bg-{{ $t->estadoColor() }}">{{ $t->estadoTexto() }}</span> @endunless
                <div class="text-muted">{{ __('Escríbelo en el carrito, en "Aplicar tarjeta de regalo". Saldo: :saldo', ['saldo' => 'Q' . number_format($t->balance, 2)]) }}</div>
            @else
                {{ __('Enviada a :nombre', ['nombre' => $t->recipient_name ?: $t->recipient_email]) }}
            @endif
        @elseif (in_array($t->status, [\App\Models\GiftCard::PENDIENTE_PAGO, \App\Models\GiftCard::PENDIENTE_AUTORIZACION], true) && $order->status->value() !== 'cancelled')
            <span class="text-muted">{{ __('El código aparecerá aquí cuando la tarjeta esté activa.') }}</span>
        @else
            <span class="badge bg-{{ $t->estadoColor() }}">{{ $t->estadoTexto() }}</span>
        @endif
    </div>
@endforeach
