{{-- Cupones personales del cliente (compensación, cumpleaños). Variable: $cupones --}}
@php $disponibles = $cupones->filter->disponible(); $otros = $cupones->reject->disponible(); @endphp
@if(!auth()->user()->birth_date)
    <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>🎂 {{ __('Agrega tu fecha de cumpleaños y te regalamos un cupón ese día.') }}</span>
        <a class="btn btn-sm btn-outline-primary" href="{{ route('home', ['section' => 'profile', 'edit' => 1]) }}">{{ __('Agregar mi fecha') }}</a>
    </div>
@endif
@if($cupones->isEmpty())
    <p class="text-muted mb-0">{{ __('Por ahora no tienes cupones.') }}</p>
@else
    <div class="mtr-lista" style="display:grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr)); gap: 16px;">
        @foreach($disponibles->concat($otros) as $c)
            <div class="p-3" style="border: 2px dashed {{ $c->disponible() ? '#12808c' : '#ced4da' }}; border-radius: 14px; background: {{ $c->disponible() ? '#f1fafb' : '#f8f9fa' }};">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <strong>{{ $c->origen === \App\Models\CuponPersonal::CUMPLEANOS ? '🎂 ' . __('Tu regalo de cumpleaños') : '🎟️ ' . __('Un regalo para ti') }}</strong>
                    <span class="badge text-bg-{{ $c->estadoColor() }}">{{ $c->estadoTexto() }}</span>
                </div>
                <div class="fs-4 fw-bold my-2" style="color:#0b5f69;">{{ $c->beneficioTexto() }}</div>
                @if($c->disponible() && $c->coupon)
                    <div class="d-flex align-items-center justify-content-between gap-2 p-2 bg-white border rounded">
                        <code class="fs-6 fw-bold user-select-all">{{ $c->coupon->code }}</code>
                        <button type="button" class="btn btn-sm btn-outline-secondary js-copiar-cupon" data-codigo="{{ $c->coupon->code }}">{{ __('Copiar') }}</button>
                    </div>
                    <div class="small text-muted mt-2">{{ __('Escríbelo en «Aplicar cupón» en tu carrito. Sirve una vez.') }}</div>
                @endif
                @if($c->expires_at)
                    <div class="small mt-1">{{ $c->vencido() ? __('Venció el :fecha', ['fecha' => $c->expires_at->format('d/m/Y')]) : __('Vence el :fecha', ['fecha' => $c->expires_at->format('d/m/Y')]) }}</div>
                @endif
            </div>
        @endforeach
    </div>
    <script>
    document.querySelectorAll('.js-copiar-cupon').forEach(function (b) {
        if (!navigator.clipboard) { b.style.display = 'none'; return; }
        b.addEventListener('click', function () { var t = b.textContent; navigator.clipboard.writeText(b.dataset.codigo).then(function () { b.textContent = {!! json_encode(__('¡Copiado!'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}; setTimeout(function () { b.textContent = t; }, 1800); }); });
    });
    </script>
@endif
