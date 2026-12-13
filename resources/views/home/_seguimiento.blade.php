{{-- Mis pedidos: dónde va el pedido y cuánto paga al recibir. Variable: $order. Ver App\Support\Entregas --}}
@php
    use App\Support\Entregas;
    $historialEnt = Entregas::historial($order);
    $etapaEnt = Entregas::etapa($order, $historialEnt);
    $resEnt = Entregas::resumen($order);
    $envioEnt = Entregas::envioActual($historialEnt);
    $pasosEnt = $etapaEnt === Entregas::NO_ENTREGADO ? [Entregas::RECIBIDO, Entregas::PREPARANDO, Entregas::EN_RUTA, Entregas::NO_ENTREGADO] : Entregas::LINEA;
    $actualEnt = array_flip($pasosEnt)[$etapaEnt === Entregas::LIQUIDADO ? Entregas::ENTREGADO : $etapaEnt] ?? 0;
@endphp
@if(Entregas::requiereEnvio($order) && $etapaEnt !== Entregas::CANCELADO)
    <div class="px-3 pt-3 seg-pedido">
        <style>
            .seg-linea { display: flex; margin-bottom: .75rem; }
            .seg-paso { flex: 1; text-align: center; position: relative; font-size: .78rem; color: #8a9499; }
            .seg-paso::before { content: ''; position: absolute; top: 14px; left: -50%; width: 100%; height: 3px; background: #e5e9ec; }
            .seg-paso:first-child::before { display: none; }
            .seg-bola { position: relative; width: 30px; height: 30px; border-radius: 50%; margin: 0 auto .25rem; background: #eef1f3; display: flex; align-items: center; justify-content: center; font-size: .9rem; border: 3px solid #fff; }
            .seg-paso.hecho { color: #1d2a33; font-weight: 600; }
            .seg-paso.hecho::before { background: #12808c; }
            .seg-paso.hecho .seg-bola { background: #d8f0f2; }
            .seg-paso.actual .seg-bola { background: #12808c; box-shadow: 0 0 0 4px rgba(18,128,140,.2); }
        </style>
        <div class="seg-linea" aria-label="{{ __('Seguimiento del pedido') }}">
            @foreach($pasosEnt as $i => $p)
                <div @class(['seg-paso', 'hecho' => $i <= $actualEnt, 'actual' => $i === $actualEnt])>
                    <div class="seg-bola">{{ Entregas::icono($p) }}</div>
                    {{ Entregas::nombre($p) }}
                </div>
            @endforeach
        </div>

        @if($envioEnt && in_array($etapaEnt, [Entregas::EN_RUTA, Entregas::NO_ENTREGADO], true))
            <div class="small mb-2">
                🚚 {{ __('Lo lleva :mensajeria', ['mensajeria' => $envioEnt->mensajeria]) }}
                @if($envioEnt->guia) · {{ __('Guía') }} <strong class="user-select-all">{{ $envioEnt->guia }}</strong>@endif
                @if($envioEnt->fecha_estimada) · {{ __('Llega aprox. el :f', ['f' => $envioEnt->fecha_estimada->format('d/m/Y')]) }}@endif
            </div>
        @endif
        @if($etapaEnt === Entregas::NO_ENTREGADO)
            <div class="alert alert-warning small py-2 mb-2">{{ __('No pudimos entregar tu pedido. Te contactaremos para coordinar otra entrega.') }}</div>
        @endif

        @if($resEnt['aCobrar'] > 0)
            <div class="alert alert-info small py-2 mb-0 d-flex flex-wrap justify-content-between gap-2">
                <span>💵 {{ __('Pago contra entrega: paga al mensajero cuando recibas tu pedido.') }}
                    <span class="text-muted">{{ __('Productos :p', ['p' => 'Q' . number_format($resEnt['productos'] + $resEnt['descuentos'], 2)]) }}@if($resEnt['envio'] > 0) + {{ __('envío :e', ['e' => 'Q' . number_format($resEnt['envio'], 2)]) }}@endif</span></span>
                <strong>{{ __('Total a pagar: :t', ['t' => 'Q' . number_format($resEnt['aCobrar'], 2)]) }}</strong>
            </div>
        @endif
    </div>
@endif
