{{-- Botones del siguiente paso (parte del panel «Envío y entrega»). Usa las variables del panel --}}
@php
    use App\Support\Entregas;
    $soloTarjetas = !Entregas::requiereEnvio($order);
@endphp
@forelse($acciones as $accion => $texto)
    <form method="POST" action="{{ route('tienda.admin.order.entrega', $order->id) }}" class="ent-form" data-un-solo-envio
          @if($accion === Entregas::CANCELADO) onsubmit="return confirm(@js(__('¿Cancelar el pedido :numero? El producto regresa al inventario. No se puede deshacer.', ['numero' => $order->number])))"
          @elseif($accion === Entregas::ENTREGADO && $soloTarjetas) onsubmit="return confirm(@js(__('¿Confirmas que el pago del pedido :numero ya está en tu cuenta? Las tarjetas se activan y se envían por correo. No se puede deshacer.', ['numero' => $order->number])))"
          @elseif($accion === Entregas::ENTREGADO) onsubmit="return confirm(@js(__('¿Confirmas que el pedido :numero ya fue entregado? Quedará completado y no se puede deshacer.', ['numero' => $order->number])))"
          @elseif($accion === Entregas::LIQUIDADO) onsubmit="return confirm(@js(__('¿Confirmas que el depósito de la mensajería ya está en tu cuenta?')))" @endif>
        @csrf
        <input type="hidden" name="accion" value="{{ $accion }}">
        @php $abierto = old('accion') === $accion; @endphp

        @if($accion === Entregas::EN_RUTA)
            <div class="row g-2 mb-2">
                <div class="col-12">
                    <input name="mensajeria" class="form-control form-control-sm @if($abierto) @error('mensajeria') is-invalid @enderror @endif" maxlength="100" required
                           placeholder="{{ __('Mensajería o repartidor (ej. Guatex)') }}" value="{{ $abierto ? old('mensajeria') : $mensajeriaSugerida }}">
                    @if($abierto) @error('mensajeria') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>
                <div class="col-7"><input name="guia" class="form-control form-control-sm" maxlength="100" placeholder="{{ __('No. de guía (opcional)') }}" value="{{ $abierto ? old('guia') : ($envio?->guia ?? '') }}"></div>
                <div class="col-5"><input type="date" name="fecha_estimada" class="form-control form-control-sm @if($abierto) @error('fecha_estimada') is-invalid @enderror @endif" min="{{ now()->format('Y-m-d') }}" title="{{ __('Fecha estimada de entrega (opcional)') }}" value="{{ $abierto ? old('fecha_estimada') : '' }}"></div>
            </div>
        @elseif($accion === Entregas::ENTREGADO && $r['aCobrar'] > 0)
            <label class="small fw-bold mb-1">{{ __('¿Cuánto cobró la mensajería?') }}</label>
            <input type="number" step="0.01" min="0" name="monto" required class="form-control form-control-sm mb-2 @if($abierto) @error('monto') is-invalid @enderror @endif" value="{{ $abierto ? old('monto') : number_format($r['aCobrar'], 2, '.', '') }}">
        @elseif($accion === Entregas::LIQUIDADO)
            <div class="row g-2 mb-2">
                <div class="col-6">
                    <label class="small fw-bold mb-1">{{ __('Depositó') }}</label>
                    <input type="number" step="0.01" min="0" name="monto" required class="form-control form-control-sm" value="{{ $abierto ? old('monto') : number_format((float) ($cobro?->monto ?? $r['total']), 2, '.', '') }}">
                </div>
                <div class="col-6">
                    <label class="small fw-bold mb-1">{{ __('Comisión') }}</label>
                    <input type="number" step="0.01" min="0" name="comision" class="form-control form-control-sm" placeholder="0.00" value="{{ $abierto ? old('comision') : '' }}">
                </div>
            </div>
        @endif

        @if(in_array($accion, [Entregas::NO_ENTREGADO, Entregas::CANCELADO], true))
            <input name="nota" required maxlength="500" class="form-control form-control-sm mb-2 @if($abierto) @error('nota') is-invalid @enderror @endif" value="{{ $abierto ? old('nota') : '' }}"
                   placeholder="{{ $accion === Entregas::CANCELADO ? __('Motivo de la cancelación') : __('¿Qué pasó? (no estaba, dirección equivocada…)') }}">
        @elseif($accion !== Entregas::PREPARANDO)
            <input name="nota" maxlength="500" class="form-control form-control-sm mb-2 @if($abierto) @error('nota') is-invalid @enderror @endif" value="{{ $abierto ? old('nota') : '' }}" placeholder="{{ __('Nota (opcional)') }}">
        @endif
        @if($abierto) @error('nota') <div class="invalid-feedback d-block mb-2">{{ $message }}</div> @enderror @if($errors->has('monto')) <div class="invalid-feedback d-block mb-2">{{ $errors->first('monto') }}</div> @endif @endif

        <button @class(['btn btn-sm w-100',
            'btn-primary' => in_array($accion, [Entregas::PREPARANDO, Entregas::EN_RUTA], true),
            'btn-success' => in_array($accion, [Entregas::ENTREGADO, Entregas::LIQUIDADO], true),
            'btn-outline-warning' => $accion === Entregas::NO_ENTREGADO,
            'btn-outline-danger' => $accion === Entregas::CANCELADO,
        ]) data-enviando-texto="{{ __('Guardando…') }}">
            {{ Entregas::icono($accion) }} {{ $texto }}
        </button>
    </form>
@empty
    <p class="text-muted small mb-0">
        @if(in_array($etapa, [Entregas::ENTREGADO, Entregas::LIQUIDADO], true)) ✅ {{ __('Pedido entregado. No hay más pasos.') }}
        @elseif($etapa === Entregas::CANCELADO) {{ __('Pedido cancelado.') }}
        @else {{ __('No tienes permiso para cambiar la entrega de este pedido.') }} @endif
    </p>
@endforelse
