{{-- Tarjetas que el cliente compró o recibió, con el diseño de la tarjeta. Variable: $tarjetas --}}
@if($tarjetas->isEmpty())
    <div class="alert alert-light border">{{ __('Todavía no tienes tarjetas de regalo.') }}</div>
@else
    <style>
        .mtr-lista { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr)); gap: 20px; margin-bottom: 16px; }
        .mtr { background: linear-gradient(135deg, #12808c, #0b5f69); color: #fff; border-radius: 16px; padding: 22px; min-height: 230px; max-width: 460px; display: flex; flex-direction: column; justify-content: space-between; gap: 14px; box-shadow: 0 10px 24px rgba(11,95,105,.25); }
        .mtr--inactiva { background: linear-gradient(135deg, #6c757d, #495057); box-shadow: 0 10px 24px rgba(73,80,87,.2); }
        .mtr-valor { font-size: 34px; font-weight: 800; line-height: 1.1; }
        .mtr-dato { font-size: 12px; color: rgba(255,255,255,.85); }
        .mtr-codigo { display: flex; align-items: center; justify-content: space-between; gap: 8px; background: rgba(255,255,255,.16); border-radius: 10px; padding: 8px 12px; }
        .mtr-codigo code { color: #fff; font-size: 17px; font-weight: 700; letter-spacing: .04em; overflow-wrap: anywhere; }
        .mtr-copiar { flex: none; border: 1px solid rgba(255,255,255,.7); background: none; color: #fff; border-radius: 999px; font-size: 13px; font-weight: 600; padding: 2px 12px; }
        .mtr-copiar:hover { background: rgba(255,255,255,.2); }
        .mtr-pie { display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; font-size: 15px; }
        .mtr a { color: #fff; text-decoration: underline; }
        .mtr-empresa { display: flex; align-items: center; gap: 10px; background: rgba(255,255,255,.14); border-radius: 12px; padding: 8px 10px; }
        .mtr-empresa-logo { flex: none; background: #fff; border-radius: 8px; padding: 4px 6px; height: 46px; max-width: 120px; display: flex; align-items: center; justify-content: center; }
        .mtr-empresa-logo img { max-height: 38px; max-width: 108px; object-fit: contain; }
        .mtr-empresa strong { display: block; font-size: 15px; line-height: 1.2; overflow-wrap: anywhere; }
    </style>
    <div class="mtr-lista">
        @foreach($tarjetas as $t)
            @php
                $activa = $t->status === \App\Models\GiftCard::ACTIVA;
                $veCodigo = $t->puedeVerCodigo(auth()->user());
            @endphp
            <div class="mtr {{ $t->sePuedeUsar() || in_array($t->status, [\App\Models\GiftCard::PENDIENTE_PAGO, \App\Models\GiftCard::PENDIENTE_AUTORIZACION], true) ? '' : 'mtr--inactiva' }}">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <strong>{{ config('app.name') }}</strong>
                    <span>🎁 {{ __('Tarjeta de regalo') }}</span>
                </div>

                @if($t->esDeEmpresa())
                    <div class="mtr-empresa">
                        @if($t->urlLogoEmpresa())
                            <span class="mtr-empresa-logo"><img src="{{ $t->urlLogoEmpresa() }}" alt="{{ $t->empresa_nombre }}"></span>
                        @endif
                        <div>
                            <div class="mtr-dato">{{ __('De parte de') }}</div>
                            <strong>{{ $t->empresa_nombre }}</strong>
                        </div>
                    </div>
                @endif

                <div class="d-flex justify-content-between align-items-end gap-2">
                    <div>
                        <div class="mtr-dato">{{ __('Saldo') }}</div>
                        <div class="mtr-valor">Q{{ number_format($t->balance, 2) }}</div>
                    </div>
                    <div class="text-end">
                        <div class="mtr-dato">{{ __('Monto') }}</div>
                        <div class="fw-bold">Q{{ number_format($t->initial_amount, 2) }}</div>
                    </div>
                </div>

                <div>
                    <div class="mtr-dato mb-1">{{ __('Código') }}</div>
                    <div class="mtr-codigo">
                        @if($veCodigo)
                            <code class="user-select-all">{{ $t->code }}</code>
                            <button type="button" class="mtr-copiar" data-codigo="{{ $t->code }}">{{ __('Copiar') }}</button>
                        @else
                            <code>{{ $t->codigoOculto() }}</code>
                        @endif
                    </div>
                    @if($activa && !$veCodigo)
                        <div class="mtr-dato mt-1">🎁 {{ __('La regalaste: el código solo lo ve :nombre.', ['nombre' => $t->recipient_name ?: $t->recipient_email]) }}</div>
                    @endif
                </div>

                <div class="mtr-pie">
                    <div>
                        <div class="mtr-dato">{{ __('Para') }}</div>
                        <div class="fw-bold text-break">{{ $t->recipient_name ?: $t->recipient_email }}</div>
                    </div>
                    <div>
                        <div class="mtr-dato">{{ __('Estado') }}</div>
                        <span class="badge text-bg-{{ $t->estadoColor() }}">{{ $t->estadoTexto() }}</span>
                    </div>
                    <div>
                        <div class="mtr-dato">{{ __('Vence') }}</div>
                        <div class="fw-bold">{{ $t->expires_at?->format('d/m/Y') ?? ($activa ? __('No vence') : '—') }}</div>
                    </div>
                </div>

                @if($t->status === \App\Models\GiftCard::PENDIENTE_PAGO && $t->order_id && auth()->id() === (int) $t->purchaser_id)
                    @php $reciboTarjeta = $t->comprobante; @endphp
                    <div class="small">
                        @if($reciboTarjeta && $reciboTarjeta->status === \App\Models\PaymentReceipt::EN_REVISION)
                            {{ __('Recibimos tu comprobante. Te avisaremos cuando confirmemos el pago.') }}
                        @else
                            <a href="{{ route('home', ['section' => 'orders']) }}#pedido-{{ $t->order_id }}">{{ $reciboTarjeta ? __('Sube otro comprobante') : __('Siguiente paso: sube tu comprobante') }} →</a>
                        @endif
                    </div>
                    @php $pedidoTarjeta = \Vanilo\Order\Models\OrderProxy::find($t->order_id); @endphp
                    @if($pedidoTarjeta && \App\Support\Pagos::motivoNoCancela($pedidoTarjeta) === null)
                        @if($pedidoTarjeta->items->count() === 1 && (int) $pedidoTarjeta->items->first()->quantity === 1)
                            <form action="{{ route('orders.cancel', $t->order_id) }}" method="POST" onsubmit="return confirm(@js(__('¿Cancelar la compra de esta tarjeta de regalo de :monto?', ['monto' => 'Q' . number_format($t->initial_amount, 2)])));">
                                @csrf
                                <input type="hidden" name="desde" value="tarjetas">
                                <button class="mtr-copiar">✕ {{ __('Cancelar compra') }}</button>
                            </form>
                        @else
                            {{-- Se compró junto con otros artículos: se cancela el pedido completo --}}
                            <a class="small" href="{{ route('home', ['section' => 'orders']) }}#pedido-{{ $t->order_id }}">{{ __('Cancelar desde el pedido (incluye otros artículos)') }}</a>
                        @endif
                    @endif
                @endif
            </div>
        @endforeach
    </div>
    @php
        // Tarjetas que esta persona compró por transferencia y todavía no ha pagado
        $porPagar = $tarjetas->filter(fn ($t) => $t->status === \App\Models\GiftCard::PENDIENTE_PAGO && $t->order_id && auth()->id() === (int) $t->purchaser_id)
            ->map(fn ($t) => \Vanilo\Order\Models\OrderProxy::find($t->order_id))->filter()->unique('id')
            ->filter(fn ($o) => \App\Support\Pagos::puedeSubirComprobante($o)
                && !\App\Models\PaymentReceipt::where('order_id', $o->id)->where('status', \App\Models\PaymentReceipt::EN_REVISION)->exists());
    @endphp
    @if($porPagar->isNotEmpty())
        <div class="p-3 mb-3" style="background:#e3f4f5; border:1px solid #b9e2e5; border-radius:14px;">
            <div class="fw-bold mb-1" style="color:#0b5f69;">{{ __('Cuentas para pagar tu tarjeta de regalo') }}</div>
            @foreach($porPagar as $o)
                <div class="small">{{ __('Pedido :numero', ['numero' => $o->number]) }}: <strong>Q{{ number_format((float) $o->total(), 2) }}</strong> · <a href="{{ route('home', ['section' => 'orders']) }}#pedido-{{ $o->id }}">{{ __('Siguiente paso: sube tu comprobante') }} →</a></div>
            @endforeach
            <div class="mt-2">@include('checkout._cuentas_bancarias')</div>
        </div>
    @endif
    <p class="small text-muted">{{ __('El código se muestra cuando la tarjeta ya está pagada, y solo a quien la recibe.') }} {{ __('Si pagaste por transferencia, sube el comprobante en Mis pedidos.') }}</p>

    <script>
    (function () {
        var copiado = {!! json_encode(__('¡Copiado!'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};
        document.querySelectorAll('.mtr-copiar[data-codigo]').forEach(function (b) {
            if (!navigator.clipboard) { b.style.display = 'none'; return; }   // sin permiso del navegador se copia seleccionando
            b.addEventListener('click', function () {
                var texto = b.textContent;
                navigator.clipboard.writeText(b.dataset.codigo).then(function () {
                    b.textContent = copiado;
                    setTimeout(function () { b.textContent = texto; }, 1800);
                }).catch(function () {});
            });
        });
    })();
    </script>
@endif
