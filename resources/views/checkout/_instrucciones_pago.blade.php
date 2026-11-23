{{--
    Cómo pagar: total, forma de pago e instrucciones (Admin → Formas de pago → Descripción).
    Variables: $order, $paymentMethod
--}}
@php $totalPagar = (float) $order->total(); @endphp
<div class="p-4 my-3" style="background:#e3f4f5; border:1px solid #b9e2e5; border-radius:14px;">
    @if($totalPagar <= 0.004)
        <h4 class="h5 fw-bold mb-1" style="color:#0b5f69;">{{ __('No tienes nada que pagar') }}</h4>
        <p class="mb-0">{{ __('El total lo cubrió tu tarjeta de regalo.') }}</p>
    @else
        <h4 class="h5 fw-bold mb-2" style="color:#0b5f69;">{{ __('Cómo pagar') }}</h4>
        <div class="d-flex flex-wrap gap-4 mb-2">
            <div><div class="small text-muted">{{ __('Total a pagar') }}</div><div class="fs-4 fw-bold">Q{{ number_format($totalPagar, 2) }}</div></div>
            <div><div class="small text-muted">{{ __('Referencia') }}</div><div class="fs-4 fw-bold user-select-all">{{ $order->getNumber() }}</div></div>
            @if($paymentMethod)
                <div><div class="small text-muted">{{ __('Forma de pago') }}</div><div class="fs-5 fw-bold">{{ $paymentMethod->name }}</div></div>
            @endif
        </div>
        @php $conCuentas = \App\Support\Pagos::pideComprobante($paymentMethod) && \App\Models\BankAccount::where('is_active', true)->exists(); @endphp
        @if($conCuentas)
            @include('checkout._cuentas_bancarias')
        @endif
        @if($paymentMethod && trim((string) $paymentMethod->description) !== '')
            <div class="p-3 mb-2" style="background:#fff; border-radius:10px; white-space: pre-line;">{{ trim($paymentMethod->description) }}</div>
            <p class="small mb-0">{{ __('Usa tu número de pedido como referencia. Cuando confirmemos el pago te avisaremos por correo.') }}</p>
        @elseif($conCuentas)
            <p class="small mb-0">{{ __('Usa tu número de pedido como referencia. Luego sube tu comprobante en Mi cuenta → Mis pedidos.') }}</p>
        @else
            <p class="small mb-0">{{ __('Te enviamos un correo con el detalle de tu pedido. Cuando confirmemos el pago te avisaremos.') }}</p>
        @endif
    @endif
</div>
