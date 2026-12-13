{{-- Mis pedidos: dónde va el pedido y cuánto paga al recibir. Variable: $order. Ver App\Support\Entregas --}}
@php
    use App\Support\Entregas;
    $historialEnt = Entregas::historial($order);
    $etapaEnt = Entregas::etapa($order, $historialEnt);
    $resEnt = Entregas::resumen($order);
    $envioEnt = Entregas::envioActual($historialEnt);
@endphp
@if(Entregas::requiereEnvio($order))
    <div class="px-3 pt-3 seg-pedido">
        @include('entregas._linea', ['etapa' => $etapaEnt])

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
