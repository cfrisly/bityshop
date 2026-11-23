{{--
    Formulario para comprar una tarjeta de regalo (página de tarjetas y Mi cuenta)
    Variables: $montos, $minimo, $maximo, $vigencia, $paymentMethods
--}}
<style>
    .tr-montos { display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: 10px; }
    .tr-monto input { position: absolute; opacity: 0; pointer-events: none; }
    .tr-monto span { display: block; text-align: center; padding: 14px 8px; border: 2px solid #dfe3e8; border-radius: 12px; font-weight: 800; font-size: 20px; cursor: pointer; background: #fff; color: #292942; }
    .tr-monto input:checked + span { border-color: #12808c; background: #e3f4f5; color: #0b5f69; }
    .tr-monto span:hover { border-color: #12808c; }
    .tr-tarjeta { background: linear-gradient(135deg, #12808c, #0b5f69); color: #fff; border-radius: 16px; padding: 22px; min-height: 170px; display: flex; flex-direction: column; justify-content: space-between; box-shadow: 0 10px 24px rgba(11,95,105,.25); }
    .tr-tarjeta .tr-valor { font-size: 34px; font-weight: 800; }
    .tr-carrito:hover:not(:disabled) { background: #e9ecef !important; }
</style>

@guest
    <div class="alert alert-info d-flex flex-wrap align-items-center gap-2">
        {{ __('Para comprar una tarjeta de regalo inicia sesión o crea tu cuenta.') }}
        <a href="{{ route('login') }}" class="btn btn-sm btn-primary">{{ __('Inicia sesión') }}</a>
        <a href="{{ route('register') }}" class="btn btn-sm btn-outline-primary">{{ __('Crea tu cuenta') }}</a>
    </div>
@endguest

@php
    // Formas de pago que piden transferencia: al elegirlas se muestran las cuentas
    $pagosTransferencia = $paymentMethods->filter(fn ($pm) => \App\Support\Pagos::pideComprobante($pm))->pluck('id')->map(fn ($id) => (string) $id)->values();
@endphp
<form method="POST" action="{{ route('gift-cards.review') }}" id="tr-form">
    <span id="comprar"></span>
    @csrf
    <div class="row g-4">
        <div class="col-lg-7">
            <h3 class="h5 fw-bold">{{ __('1. Elige el monto') }}</h3>
            <div class="tr-montos mb-2">
                @foreach($montos as $m)
                    <label class="tr-monto">
                        <input type="radio" name="monto" value="{{ $m }}" @checked((float) old('monto', $montos[1] ?? $montos[0] ?? 0) == $m)>
                        <span>Q{{ number_format($m, 0) }}</span>
                    </label>
                @endforeach
            </div>
            @if($minimo > 0)
                <div class="input-group mb-1" style="max-width: 320px;">
                    <span class="input-group-text">{{ __('Otro monto') }} Q</span>
                    <input type="number" class="form-control" id="tr-otro" min="{{ $minimo }}" max="{{ $maximo }}" step="1"
                           placeholder="{{ number_format($minimo, 0) }} - {{ number_format($maximo, 0) }}"
                           value="{{ in_array((float) old('monto'), $montos) ? '' : old('monto') }}">
                </div>
                <div class="form-text mb-2">{{ __('Entre :min y :max.', ['min' => 'Q' . number_format($minimo, 0), 'max' => 'Q' . number_format($maximo, 0)]) }}</div>
            @endif
            @error('monto') <div class="text-danger small mb-2">{{ $message }}</div> @enderror

            <h3 class="h5 fw-bold mt-4">{{ __('2. ¿Para quién es?') }}</h3>
            <div class="row g-2">
                <div class="col-md-6">
                    <input type="text" name="recipient_name" class="form-control" maxlength="100" value="{{ old('recipient_name') }}" placeholder="{{ __('Nombre de quien la recibe') }}">
                </div>
                <div class="col-md-6">
                    <input type="email" name="recipient_email" class="form-control @error('recipient_email') is-invalid @enderror" maxlength="150" value="{{ old('recipient_email') }}" placeholder="{{ __('Correo de quien la recibe') }}">
                    @error('recipient_email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12">
                    <textarea name="message" class="form-control" rows="2" maxlength="300" placeholder="{{ __('Mensaje (opcional)') }}">{{ old('message') }}</textarea>
                    <div class="form-text">{{ __('Si la dejas vacía, la tarjeta te llega a ti.') }}</div>
                </div>
            </div>

            <h3 class="h5 fw-bold mt-4">{{ __('3. Forma de pago') }}</h3>
            <div class="form-text mt-0 mb-2">{{ __('Si la agregas al carrito, la forma de pago se elige al pagar el carrito.') }}</div>
            @foreach($paymentMethods as $pm)
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="paymentMethod" value="{{ $pm->id }}" id="tr-pago-{{ $pm->id }}" @checked((string) old('paymentMethod') === (string) $pm->id)>
                    <label class="form-check-label" for="tr-pago-{{ $pm->id }}">{{ $pm->name }}</label>
                </div>
            @endforeach
            @error('paymentMethod') <div class="text-danger small">{{ $message }}</div> @enderror
            @if($pagosTransferencia->isNotEmpty() && \App\Models\BankAccount::where('is_active', true)->exists())
                <div id="tr-cuentas" class="p-3 mt-3" style="display:none; background:#e3f4f5; border:1px solid #b9e2e5; border-radius:12px;">
                    <div class="fw-bold mb-1" style="color:#0b5f69;">{{ __('Cuentas para tu transferencia') }}</div>
                    <div class="small mb-1">{{ __('Transfiere el monto de la tarjeta a cualquiera de estas cuentas y usa tu número de pedido como referencia.') }}</div>
                    @include('checkout._cuentas_bancarias')
                </div>
            @endif
        </div>

        <div class="col-lg-5">
            <div class="tr-tarjeta mb-3">
                <div class="d-flex justify-content-between align-items-start">
                    <strong>{{ config('app.name') }}</strong>
                    <span>🎁 {{ __('Tarjeta de regalo') }}</span>
                </div>
                <div class="tr-valor" id="tr-valor">Q0</div>
                <div class="small" id="tr-para">{{ __('Para: :nombre', ['nombre' => auth()->user()->name ?? '—']) }}</div>
            </div>
            <ul class="small text-muted ps-3">
                <li>{{ __('Se activa cuando confirmemos tu pago y la enviamos por correo con su código.') }}</li>
                <li>{{ __('Se puede usar en varias compras hasta agotar el saldo.') }}</li>
                @if($vigencia > 0)
                    <li>{{ __('Vence :meses meses después de activarse.', ['meses' => $vigencia]) }}</li>
                @endif
            </ul>
            <button type="submit" class="btn btn-lg w-100 fw-bold" style="background:#ffd43b; color:#292942; border-radius:999px;" @guest disabled @endguest>
                {{ __('Comprar') }}
            </button>
            <button type="submit" formaction="{{ route('gift-cards.cart') }}" class="btn btn-lg w-100 mt-2 tr-carrito" style="background:#fff; border:1px solid #ced4da; color:#292942; border-radius:999px;" @guest disabled @endguest>
                🛒 {{ __('Agregar al carrito') }}
            </button>
            <div class="form-text text-center">{{ __('Antes de comprar podrás revisar y confirmar.') }}</div>
        </div>
    </div>
</form>

@push('scripts')
<script>
(function () {
    var form = document.getElementById('tr-form');
    if (!form) { return; }
    var otro = document.getElementById('tr-otro');
    var valor = document.getElementById('tr-valor');
    var para = document.getElementById('tr-para');
    var nombreDefecto = para.textContent;
    var paraTexto = {!! json_encode(__('Para: :nombre'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};
    function monto() {
        if (otro && otro.value) { return parseFloat(otro.value) || 0; }
        var r = form.querySelector('input[name="monto"]:checked');
        return r ? parseFloat(r.value) : 0;
    }
    function pintar() {
        valor.textContent = 'Q' + monto().toLocaleString('en-US', { maximumFractionDigits: 2 });
        var n = form.querySelector('input[name="recipient_name"]').value.trim();
        para.textContent = n ? paraTexto.replace(':nombre', n) : nombreDefecto;
    }
    var cuentas = document.getElementById('tr-cuentas');
    var transferencia = {!! json_encode($pagosTransferencia) !!};
    function mostrarCuentas() {
        if (!cuentas) { return; }
        var pago = form.querySelector('input[name="paymentMethod"]:checked');
        cuentas.style.display = pago && transferencia.indexOf(pago.value) !== -1 ? '' : 'none';
    }
    form.addEventListener('change', function (e) { if (e.target.name === 'monto' && otro) { otro.value = ''; } pintar(); mostrarCuentas(); });
    mostrarCuentas();
    form.addEventListener('input', pintar);
    if (otro) {
        otro.addEventListener('input', function () { form.querySelectorAll('input[name="monto"]').forEach(function (r) { r.checked = false; }); pintar(); });
    }
    // El monto libre se envía como "monto"
    form.addEventListener('submit', function () {
        if (otro && otro.value) {
            var h = document.createElement('input'); h.type = 'hidden'; h.name = 'monto'; h.value = otro.value; form.appendChild(h);
        }
    });
    pintar();
})();
</script>
@endpush
