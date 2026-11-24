<div id="payment" class="mb-4">
    <h3>{{ __('Payment Method') }}</h3>
    <hr>

    <div class="mb-3 row">

        <div class="col-md-11 offset-md-1">
        @forelse($paymentMethods as $paymentMethod)
            <div class="form-check">
                {{ Form::radio('paymentMethod', $paymentMethod->id, false, [
                        'class' => 'form-check-input' . ($errors->has('paymentMethod') ? ' is-invalid' : ''),
                        'id' => 'payment_method_' . $paymentMethod->id
                    ])
                }}
                <label class="form-check-label" for="{{ 'payment_method_' . $paymentMethod->id }}">
                    {{ $paymentMethod->name }}
                </label>
            </div>
        @empty
        @endforelse

        @if(\App\Support\CarritoSinTarjetas::tarjetas(\Vanilo\Cart\Facades\Cart::model())->isNotEmpty() && $paymentMethods->count() < \App\Support\Pagos::formasDePago()->count())
            <div class="form-text">🎁 {{ __('Las tarjetas de regalo llegan por correo, por eso no se pueden pagar contra entrega.') }}</div>
        @endif

        {{-- Al elegir transferencia o depósito se muestran las cuentas en quetzales y dólares --}}
        @php $pagosTransferencia = $paymentMethods->filter(fn ($pm) => \App\Support\Pagos::pideComprobante($pm))->pluck('id')->map(fn ($id) => (string) $id)->values(); @endphp
        @if($pagosTransferencia->isNotEmpty() && \App\Models\BankAccount::where('is_active', true)->exists())
            <div id="checkout-cuentas" class="p-3 mt-3" style="display:none; background:#e3f4f5; border:1px solid #b9e2e5; border-radius:12px;">
                <div class="fw-bold mb-1" style="color:#0b5f69;">{{ __('Cuentas para tu transferencia') }}</div>
                <div class="small mb-1">{{ __('Al confirmar el pedido te daremos tu número de pedido: úsalo como referencia. Después sube tu comprobante en Mi cuenta → Mis pedidos.') }}</div>
                @include('checkout._cuentas_bancarias')
            </div>
            <script>
            (function () {
                var caja = document.getElementById('checkout-cuentas');
                var transferencia = {!! json_encode($pagosTransferencia) !!};
                function mostrar() {
                    var pago = document.querySelector('input[name="paymentMethod"]:checked');
                    caja.style.display = pago && transferencia.indexOf(pago.value) !== -1 ? '' : 'none';
                }
                document.querySelectorAll('input[name="paymentMethod"]').forEach(function (r) { r.addEventListener('change', mostrar); });
                mostrar();
            })();
            </script>
        @endif
        </div>

        @if ($errors->has('paymentMethod'))
            <div class="col-12 mt-2">
                <div class="alert alert-danger">{{ $errors->first('paymentMethod') }}</div>
            </div>
        @endif
    </div>
</div>

