{{--
    Mis pedidos: estado del pago y siguiente paso para pagos por transferencia.
    Variables: $order, $comprobantes (del pedido, el más reciente primero)
--}}
@php
    $metodoPago = \App\Support\Pagos::metodoDe($order);
    $pagado = \App\Support\Pagos::estaPagado($order);
    $pideComprobante = \App\Support\Pagos::puedeSubirComprobante($order);
    $ultimo = $comprobantes->first();
    $enRevision = $ultimo && $ultimo->status === \App\Models\PaymentReceipt::EN_REVISION;
    $rechazado = $ultimo && $ultimo->status === \App\Models\PaymentReceipt::RECHAZADO;
    $maxMb = round(config('tienda.comprobante.max_kb', 5120) / 1024);
@endphp

@if($pagado && $comprobantes->isNotEmpty())
    <div class="alert alert-success d-flex gap-2 align-items-start mb-0 rounded-0 border-0 border-bottom">
        <span>✅</span>
        <div>
            <strong>{{ __('Pago confirmado') }}</strong>
            <div class="small">{{ __('Recibimos tu pago. Te avisaremos cuando tu pedido vaya en camino.') }}</div>
        </div>
    </div>
@elseif($pideComprobante)
    <div class="p-3 border-bottom" style="background:#f4fbfb;">
        @if($enRevision)
            <div class="d-flex gap-2 align-items-start">
                <span class="fs-4">🕑</span>
                <div>
                    <strong>{{ __('Comprobante en revisión') }}</strong>
                    <div class="small text-muted">
                        {{ __('Lo subiste el :fecha (boleta :boleta). Estamos confirmando que el dinero llegó a nuestra cuenta; te avisaremos por correo, normalmente en menos de 24 horas hábiles.', ['fecha' => $ultimo->created_at->format('d/m/Y H:i'), 'boleta' => $ultimo->reference]) }}
                    </div>
                    <a class="small" href="{{ route('receipts.file', $ultimo) }}" target="_blank" rel="noopener">{{ __('Ver el comprobante que subí') }}</a>
                </div>
            </div>
        @else
            @if($rechazado)
                <div class="alert alert-danger py-2 small mb-3">
                    <strong>{{ __('No pudimos confirmar tu comprobante.') }}</strong>
                    {{ __('Motivo: :motivo', ['motivo' => $ultimo->review_note]) }}
                    {{ __('Sube uno nuevo abajo.') }}
                </div>
            @endif

            <h6 class="fw-bold mb-2" style="color:#0b5f69;">{{ __('Siguiente paso: paga y sube tu comprobante') }}</h6>
            <ol class="small ps-3 mb-2">
                <li>{{ __('Transfiere o deposita :total a una de nuestras cuentas, usando tu número de pedido :numero como referencia.', ['total' => 'Q' . number_format((float) $order->total(), 2), 'numero' => $order->number]) }}</li>
                <li>{{ __('Toma una foto o captura del comprobante (o descarga el PDF de tu banco).') }}</li>
                <li>{{ __('Presiona "Ya transferí", adjúntalo y escribe el número de boleta.') }}</li>
                <li>{{ __('Revisamos el pago y te avisamos por correo. Luego preparamos tu pedido.') }}</li>
            </ol>

            <div class="d-flex flex-wrap gap-2">
                <button class="btn btn-warning fw-bold" type="button" data-bs-toggle="collapse" data-bs-target="#subir-{{ $order->id }}" aria-expanded="{{ $errors->any() && old('pedido') == $order->id ? 'true' : 'false' }}">
                    {{ __('Ya transferí — subir comprobante') }}
                </button>
                <button class="btn btn-outline-secondary" type="button" data-bs-toggle="collapse" data-bs-target="#datos-{{ $order->id }}">
                    {{ __('Cuentas para pagar') }}
                </button>
            </div>

            <div class="collapse {{ $comprobantes->isEmpty() ? 'show' : '' }}" id="datos-{{ $order->id }}">
                @include('checkout._instrucciones_pago', ['order' => $order, 'paymentMethod' => $metodoPago])
            </div>

            <div class="collapse {{ $errors->any() && old('pedido') == $order->id ? 'show' : '' }}" id="subir-{{ $order->id }}">
                <form class="mt-3 p-3 bg-white border rounded" method="POST" enctype="multipart/form-data" action="{{ route('orders.receipt.store', $order->id) }}">
                    @csrf
                    <input type="hidden" name="pedido" value="{{ $order->id }}">
                    @if($errors->any() && old('pedido') == $order->id)
                        <div class="alert alert-danger small py-2">
                            @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                        </div>
                    @endif
                    <div class="mb-2">
                        <label class="form-label small fw-bold" for="comprobante-{{ $order->id }}">{{ __('Comprobante (foto o PDF)') }}</label>
                        <input class="form-control" type="file" id="comprobante-{{ $order->id }}" name="comprobante" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" required>
                        <div class="form-text">{{ __('Formatos aceptados: JPG, PNG, WEBP o PDF. Máximo :max MB.', ['max' => $maxMb]) }}</div>
                    </div>
                    <div class="row g-2">
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold" for="reference-{{ $order->id }}">{{ __('Número de boleta o transferencia') }}</label>
                            <input class="form-control" id="reference-{{ $order->id }}" name="reference" maxlength="60" required value="{{ old('pedido') == $order->id ? old('reference') : '' }}">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold" for="amount-{{ $order->id }}">{{ __('Monto transferido (opcional)') }}</label>
                            <input class="form-control" id="amount-{{ $order->id }}" name="amount" type="number" step="0.01" min="0.01" placeholder="{{ number_format((float) $order->total(), 2, '.', '') }}" value="{{ old('pedido') == $order->id ? old('amount') : '' }}">
                        </div>
                    </div>
                    <div class="mt-2">
                        <label class="form-label small fw-bold" for="note-{{ $order->id }}">{{ __('Nota (opcional)') }}</label>
                        <input class="form-control" id="note-{{ $order->id }}" name="note" maxlength="300" value="{{ old('pedido') == $order->id ? old('note') : '' }}">
                    </div>
                    <button class="btn btn-warning fw-bold mt-3" type="submit">{{ __('Enviar comprobante') }}</button>
                </form>
            </div>
        @endif
    </div>
@elseif(!$pagado && $metodoPago && $metodoPago->gateway === 'null' && $order->status->value() === 'pending' && (float) $order->total() > 0.004)
    {{-- Otras formas manuales (p. ej. contra entrega) --}}
    <div class="p-3 border-bottom small" style="background:#f8f9fa;">
        <strong>{{ __('Forma de pago: :metodo', ['metodo' => $metodoPago->name]) }}.</strong>
        {{ __('Pagarás :total al recibir tu pedido.', ['total' => 'Q' . number_format((float) $order->total(), 2)]) }}
    </div>
@endif
