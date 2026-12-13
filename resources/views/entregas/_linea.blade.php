{{--
    Línea de pasos del pedido (Pedido recibido → Preparando → En ruta → Entregado).
    La misma en el admin (panel «Envío y entrega») y en «Mis pedidos» del cliente. Variable: $etapa (App\Support\Entregas)
--}}
@php
    $pasosLinea = match ($etapa) {
        \App\Support\Entregas::CANCELADO => [\App\Support\Entregas::RECIBIDO, \App\Support\Entregas::CANCELADO],
        \App\Support\Entregas::NO_ENTREGADO => [\App\Support\Entregas::RECIBIDO, \App\Support\Entregas::PREPARANDO, \App\Support\Entregas::EN_RUTA, \App\Support\Entregas::NO_ENTREGADO],
        default => \App\Support\Entregas::LINEA,
    };
    $actualLinea = array_flip($pasosLinea)[$etapa === \App\Support\Entregas::LIQUIDADO ? \App\Support\Entregas::ENTREGADO : $etapa] ?? 0;
@endphp
@once
<style>
    .ent-linea { display: flex; gap: 0; margin: .25rem 0 1rem; }
    .ent-paso { flex: 1; text-align: center; position: relative; font-size: .8rem; color: #8ea1a4; line-height: 1.25; }
    .ent-paso::before { content: ''; position: absolute; top: 17px; left: -50%; width: 100%; height: 3px; background: #e3e8ec; z-index: 0; }
    .ent-paso:first-child::before { display: none; }
    .ent-paso .ent-bola { position: relative; z-index: 1; width: 36px; height: 36px; border-radius: 50%; margin: 0 auto .3rem; display: flex; align-items: center; justify-content: center; background: #eef1f2; font-size: 1rem; border: 3px solid #fff; }
    .ent-paso.hecho { color: #16202d; font-weight: 600; }
    .ent-paso.hecho::before { background: #29c79c; }
    .ent-paso.hecho .ent-bola { background: #d4f4eb; }
    .ent-paso.actual .ent-bola { background: #385170; box-shadow: 0 0 0 4px rgba(56,81,112,.18); }
    .ent-paso.alerta .ent-bola { background: #fff3cd; }
    .ent-paso.cancelado .ent-bola { background: #fde0df; }
    @media (max-width: 420px) { .ent-paso { font-size: .7rem; } }
</style>
@endonce
<div class="ent-linea" aria-label="{{ __('Seguimiento del pedido') }}">
    @foreach($pasosLinea as $i => $p)
        <div @class(['ent-paso', 'hecho' => $i <= $actualLinea, 'actual' => $i === $actualLinea, 'alerta' => $p === \App\Support\Entregas::NO_ENTREGADO, 'cancelado' => $p === \App\Support\Entregas::CANCELADO])>
            <div class="ent-bola">{{ \App\Support\Entregas::icono($p) }}</div>
            {{ \App\Support\Entregas::nombre($p) }}
        </div>
    @endforeach
</div>
