{{-- Admin → Pedido: Envío y entrega (pasos, cobro contra entrega y liquidación). Variable: $order. Ver App\Support\Entregas --}}
@php
    use App\Support\Entregas;
    $historial = Entregas::historial($order);
    $etapa = Entregas::etapa($order, $historial);
    $r = Entregas::resumen($order);
    $acciones = auth()->user()->can('edit orders') ? Entregas::acciones($order, $historial) : [];
    $envio = Entregas::envioActual($historial);
    $cobro = $historial->where('etapa', Entregas::ENTREGADO)->last();
    $liquidacion = $historial->where('etapa', Entregas::LIQUIDADO)->last();
    $q = fn ($n) => 'Q' . number_format((float) $n, 2);
    $pasos = $etapa === Entregas::CANCELADO ? [Entregas::RECIBIDO, Entregas::CANCELADO]
        : ($etapa === Entregas::NO_ENTREGADO ? [Entregas::RECIBIDO, Entregas::PREPARANDO, Entregas::EN_RUTA, Entregas::NO_ENTREGADO] : Entregas::LINEA);
    $orden = array_flip($pasos);
    $actual = $orden[$etapa === Entregas::LIQUIDADO ? Entregas::ENTREGADO : $etapa] ?? 0;
    $mensajeriaSugerida = $envio?->mensajeria ?? $r['metodoEnvio']?->carrier?->name ?? '';
@endphp
<style>
    .ent-linea { display: flex; gap: 0; margin: .25rem 0 1rem; }
    .ent-paso { flex: 1; text-align: center; position: relative; font-size: .8rem; color: #8ea1a4; }
    .ent-paso::before { content: ''; position: absolute; top: 17px; left: -50%; width: 100%; height: 3px; background: #e3e8ec; z-index: 0; }
    .ent-paso:first-child::before { display: none; }
    .ent-paso .ent-bola { position: relative; z-index: 1; width: 36px; height: 36px; border-radius: 50%; margin: 0 auto .3rem; display: flex; align-items: center; justify-content: center; background: #eef1f2; font-size: 1rem; border: 3px solid #fff; }
    .ent-paso.hecho { color: #16202d; font-weight: 600; }
    .ent-paso.hecho::before { background: #29c79c; }
    .ent-paso.hecho .ent-bola { background: #d4f4eb; }
    .ent-paso.actual .ent-bola { background: #385170; box-shadow: 0 0 0 4px rgba(56,81,112,.18); }
    .ent-paso.alerta .ent-bola { background: #fff3cd; }
    .ent-paso.cancelado .ent-bola { background: #fde0df; }
    .ent-cobro { border-radius: 12px; padding: .9rem 1rem; background: #f6f8f9; }
    .ent-cobro.pendiente { background: #fff8e6; border: 1px solid #f6d58a; }
    .ent-cobro table td { padding: .15rem 0; }
    .ent-cobro .ent-total { font-size: 1.35rem; font-weight: 800; }
    .ent-acciones .ent-form { border: 1px solid #e3e8ec; border-radius: 12px; padding: .8rem; margin-bottom: .6rem; background: #fff; }
    .ent-historial { font-size: .85rem; }
    .ent-historial li { padding: .35rem 0; border-top: 1px solid #f0f2f4; }
    .ent-historial li:first-child { border-top: 0; }
</style>

<x-appshell::card accent="{{ Entregas::color($etapa) }}">
    <x-slot:title>🚚 {{ __('Envío y entrega') }}</x-slot:title>

    @if(!Entregas::requiereEnvio($order))
        <p class="text-muted mb-0">{{ __('Este pedido solo tiene tarjetas de regalo: se entregan por correo, no se envían.') }}</p>
    @else
        <div class="ent-linea" aria-label="{{ __('Seguimiento') }}">
            @foreach($pasos as $i => $p)
                <div @class(['ent-paso', 'hecho' => $i <= $actual, 'actual' => $i === $actual, 'alerta' => $p === Entregas::NO_ENTREGADO, 'cancelado' => $p === Entregas::CANCELADO])>
                    <div class="ent-bola">{{ Entregas::icono($p) }}</div>
                    {{ Entregas::nombre($p) }}
                </div>
            @endforeach
        </div>

        @error('entrega') <div class="alert alert-danger">{{ $message }}</div> @enderror

        <div class="row g-3">
            {{-- Cuánto es y quién cobra --}}
            <div class="col-lg-4">
                <div @class(['ent-cobro', 'pendiente' => $r['aCobrar'] > 0 && $etapa !== Entregas::CANCELADO])>
                    <div class="small fw-bold text-uppercase text-muted mb-1">
                        {{ $r['contraEntrega'] ? __('Pago contra entrega') : __('Pago') }}
                    </div>
                    <table class="w-100 small">
                        <tr><td>{{ __('Productos') }}</td><td class="text-end">{{ $q($r['productos']) }}</td></tr>
                        <tr><td>{{ __('Envío') }} @if($r['metodoEnvio'])<span class="text-muted">({{ $r['metodoEnvio']->carrier?->name ?? $r['metodoEnvio']->name }})</span>@endif</td>
                            <td class="text-end">@if($r['envio'] > 0){{ $q($r['envio']) }}@else<span class="text-muted">{{ $r['metodoEnvio'] ? __('Gratis') : __('No se cobró') }}</span>@endif</td></tr>
                        @if($r['descuentos'] < 0)<tr><td>{{ __('Descuentos') }}</td><td class="text-end text-success">{{ $q($r['descuentos']) }}</td></tr>@endif
                        @if($r['otros'] > 0)<tr><td>{{ __('Otros cargos') }}</td><td class="text-end">{{ $q($r['otros']) }}</td></tr>@endif
                    </table>
                    <hr class="my-2">
                    @if($r['aCobrar'] > 0 && $etapa !== Entregas::CANCELADO)
                        <div class="small">{{ __('La mensajería le cobra al cliente al entregar:') }}</div>
                        <div class="ent-total">{{ $q($r['aCobrar']) }}</div>
                        <div class="small text-muted">{{ __('En efectivo, al mensajero. Luego la mensajería le deposita a la tienda.') }}</div>
                    @else
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="small">{{ __('Total') }}</span><span class="ent-total">{{ $q($r['total']) }}</span>
                        </div>
                        <div class="small {{ $r['pagado'] ? 'text-success' : 'text-muted' }}">
                            {{ $r['pagado'] ? __('✔ Pagado') : ($etapa === Entregas::CANCELADO ? __('Pedido cancelado') : __('Pago pendiente')) }}
                        </div>
                    @endif
                    @if(!$r['metodoEnvio'] && $r['envio'] <= 0)
                        <div class="small text-muted mt-2">ⓘ {{ __('Este pedido no tiene método de envío: no se cobró envío. Configúralos en Admin → Métodos de envío.') }}</div>
                    @endif

                    @if($cobro && $cobro->monto !== null)
                        <hr class="my-2">
                        <div class="small">💵 {{ __('Cobrado por la mensajería: :monto', ['monto' => $q($cobro->monto)]) }}</div>
                        @if($liquidacion)
                            <div class="small text-success">✔ {{ __('Depositado a la tienda: :monto', ['monto' => $q($liquidacion->monto)]) }}@if($liquidacion->comision) · {{ __('comisión :c', ['c' => $q($liquidacion->comision)]) }}@endif</div>
                        @else
                            <div class="small text-warning-emphasis">⏳ {{ __('Falta que la mensajería deposite este dinero.') }}</div>
                        @endif
                    @endif
                </div>
            </div>

            {{-- Siguiente paso --}}
            <div class="col-lg-4 ent-acciones">
                @if($envio && in_array($etapa, [Entregas::EN_RUTA, Entregas::NO_ENTREGADO, Entregas::ENTREGADO, Entregas::LIQUIDADO], true))
                    <div class="small mb-2">
                        <strong>{{ __('Lo lleva:') }}</strong> {{ $envio->mensajeria }}
                        @if($envio->guia) · {{ __('Guía') }} <span class="user-select-all fw-bold">{{ $envio->guia }}</span>@endif
                        @if($envio->fecha_estimada) · {{ __('llega aprox. :f', ['f' => $envio->fecha_estimada->format('d/m/Y')]) }}@endif
                    </div>
                @endif

                @forelse($acciones as $accion => $texto)
                    <form method="POST" action="{{ route('tienda.admin.order.entrega', $order->id) }}" class="ent-form" data-un-solo-envio
                          @if($accion === Entregas::CANCELADO) onsubmit="return confirm(@js(__('¿Cancelar el pedido :numero? El producto regresa al inventario.', ['numero' => $order->number])))" @endif>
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
            </div>

            {{-- Historial --}}
            <div class="col-lg-4">
                <div class="small fw-bold text-uppercase text-muted mb-1">{{ __('Historial') }}</div>
                <ul class="list-unstyled ent-historial mb-0">
                    <li>{{ Entregas::icono(Entregas::RECIBIDO) }} <strong>{{ Entregas::nombre(Entregas::RECIBIDO) }}</strong>
                        <div class="text-muted">{{ ($order->ordered_at ?? $order->created_at)?->format('d/m/Y H:i') }}</div></li>
                    @foreach($historial as $h)
                        <li>{{ Entregas::icono($h->etapa) }} <strong>{{ Entregas::nombre($h->etapa) }}</strong>
                            @if($h->monto !== null) · {{ $q($h->monto) }}@endif
                            @if($h->mensajeria && $h->etapa === Entregas::EN_RUTA) · {{ $h->mensajeria }}@endif
                            <div class="text-muted">{{ $h->created_at->format('d/m/Y H:i') }} · {{ $h->user?->name ?? '—' }}</div>
                            @if($h->nota)<div class="fst-italic">“{{ $h->nota }}”</div>@endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif
</x-appshell::card>
@include('admin._un-solo-envio')
