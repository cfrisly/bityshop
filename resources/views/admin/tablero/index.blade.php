{{-- Admin → Tablero: indicadores, gráficas y pendientes que se actualizan solos (ver App\Support\Tablero) --}}
@extends('appshell::layouts.private')

@section('title')
    {{ __('Tablero') }}
@stop

@php
    $secciones = $pref['secciones'];
    $kpis = [
        'ventas' => [__('Ventas'), '💰', '#e3f4f5', true],
        'pedidos' => [__('Pedidos'), '🧾', '#e8eefc', false],
        'ticket' => [__('Ticket promedio'), '🛒', '#fff3e0', true],
        'clientes' => [__('Clientes nuevos'), '👥', '#efe7fb', false],
    ];
    $textos = [
        'vsAntes' => __('vs. periodo anterior:'),
        'sinComparar' => __('sin datos para comparar'),
        'ventas' => __('Ventas'),
        'pedidos' => __('Pedidos'),
        'sinVentas' => __('Todavía no hay ventas en este periodo.'),
        'sinDatos' => __('Sin datos en este periodo.'),
        'sinPoco' => __('Todo bien: ningún producto con poco inventario.'),
        'saldo' => __('Saldo vigente'),
        'activas' => __('Tarjetas con saldo'),
        'emitidas' => __('Emitidas en el periodo'),
        'canjeado' => __('Canjeado en el periodo'),
        'nuevoPedido' => __('🛎️ ¡Nuevo pedido!'),
        'enVivo' => __('En vivo'),
        'pausado' => __('En pausa (pestaña oculta)'),
        'sinConexion' => __('Sin conexión, reintentando…'),
        'manual' => __('Actualización manual'),
        'unidades' => __('unidades'),
        'agotado' => __('Agotado'),
        'nada' => __('Al día'),
    ];
    $ver = fn (string $s) => in_array($s, $secciones, true);
@endphp

@section('content')
<style>
    .tb-barra { display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; margin-bottom: 1.1rem; }
    .tb-periodos { display: flex; flex-wrap: wrap; gap: .35rem; }
    .tb-periodos a { text-decoration: none; padding: .3rem .8rem; border-radius: 999px; font-size: .85rem; font-weight: 600; color: #385170; background: #fff; border: 1px solid #d6dde3; }
    .tb-periodos a.activo { background: #385170; color: #fff; border-color: #385170; }
    .tb-vivo { display: inline-flex; align-items: center; gap: .4rem; font-size: .82rem; color: #5f7077; margin-left: auto; }
    .tb-punto { width: 9px; height: 9px; border-radius: 50%; background: #29c79c; box-shadow: 0 0 0 0 rgba(41,199,156,.6); animation: tb-latido 1.8s infinite; }
    .tb-vivo.pausado .tb-punto { background: #9ab4b7; animation: none; }
    .tb-vivo.error .tb-punto { background: #f2504a; animation: none; }
    @keyframes tb-latido { 0% { box-shadow: 0 0 0 0 rgba(41,199,156,.55); } 70% { box-shadow: 0 0 0 9px rgba(41,199,156,0); } 100% { box-shadow: 0 0 0 0 rgba(41,199,156,0); } }

    .tb-tarjeta { background: #fff; border: 1px solid #e3e8ec; border-radius: 14px; padding: 1rem 1.1rem; height: 100%; box-shadow: 0 1px 3px rgba(16,40,60,.05); }
    .tb-tarjeta h3 { font-size: .95rem; font-weight: 700; color: #303335; margin: 0 0 .75rem; display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
    .tb-tarjeta h3 small { font-weight: 500; color: #8ea1a4; font-size: .78rem; }
    .tb-kpi { position: relative; overflow: hidden; }
    .tb-kpi .tb-etiqueta { font-size: .8rem; color: #718f93; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; }
    .tb-kpi .tb-valor { font-size: 1.75rem; font-weight: 800; color: #16202d; line-height: 1.2; margin: .25rem 0; transition: color .4s; }
    .tb-kpi .tb-valor.cambio { color: #29c79c; }
    .tb-kpi .tb-icono { position: absolute; right: .9rem; top: .9rem; width: 38px; height: 38px; border-radius: 11px; display: flex; align-items: center; justify-content: center; font-size: 1.15rem; }
    .tb-comparar { font-size: .8rem; color: #8ea1a4; }
    .tb-sube, .tb-baja, .tb-igual { font-weight: 700; border-radius: 999px; padding: .05rem .5rem; margin-right: .25rem; font-size: .78rem; }
    .tb-sube { background: #d4f4eb; color: #10503e; } .tb-baja { background: #fde0df; color: #8f1f1b; } .tb-igual { background: #eef1f2; color: #607375; }

    .tb-pendiente { display: flex; align-items: center; gap: .8rem; text-decoration: none; color: inherit; padding: .75rem .9rem; border-radius: 12px; border: 1px solid #e3e8ec; background: #fff; height: 100%; transition: transform .15s, box-shadow .15s; }
    .tb-pendiente:hover { transform: translateY(-2px); box-shadow: 0 6px 16px rgba(16,40,60,.08); color: inherit; }
    .tb-pendiente .n { font-size: 1.5rem; font-weight: 800; min-width: 2.2rem; text-align: center; }
    .tb-pendiente .t { font-size: .85rem; color: #4b5d61; line-height: 1.2; }
    .tb-pendiente.cero { opacity: .55; }
    .tb-c-azul .n { color: #385170; } .tb-c-naranja .n { color: #d9731c; } .tb-c-morado .n { color: #8e44ad; } .tb-c-verde .n { color: #1f9d78; } .tb-c-rojo .n { color: #d93a34; }
    .tb-pendiente:not(.cero).tb-c-naranja, .tb-pendiente:not(.cero).tb-c-rojo, .tb-pendiente:not(.cero).tb-c-morado { border-color: #f6c9a0; background: #fffaf4; }

    .tb-grafica { width: 100%; height: 300px; }
    .tb-grafica.baja { height: 260px; }
    .tb-vacio { color: #8ea1a4; font-size: .9rem; text-align: center; padding: 2.5rem 1rem; }
    .tb-tabla { width: 100%; font-size: .88rem; }
    .tb-tabla td { padding: .45rem .3rem; border-top: 1px solid #f0f2f4; vertical-align: middle; }
    .tb-tabla tr:first-child td { border-top: 0; }
    .tb-estado { font-size: .72rem; font-weight: 700; padding: .15rem .55rem; border-radius: 999px; background: #eef1f2; color: #607375; white-space: nowrap; }
    .tb-estado.pending { background: #fff3cd; color: #7a5d00; } .tb-estado.processing { background: #dbeafe; color: #1e40af; }
    .tb-estado.completed { background: #d4f4eb; color: #10503e; } .tb-estado.cancelled { background: #fde0df; color: #8f1f1b; }
    .tb-stock { font-weight: 800; border-radius: 8px; padding: .1rem .5rem; font-size: .8rem; }
    .tb-stock.cero { background: #fde0df; color: #8f1f1b; } .tb-stock.poco { background: #fff3cd; color: #7a5d00; }
    .tb-nombre { max-width: 0; width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .tb-mini { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem; }
    .tb-mini div { background: #f6f8f9; border-radius: 10px; padding: .6rem .75rem; }
    .tb-mini b { display: block; font-size: 1.2rem; color: #16202d; } .tb-mini span { font-size: .78rem; color: #718f93; }

    .tb-aviso { position: fixed; right: 1.2rem; bottom: 1.2rem; z-index: 1080; background: #16202d; color: #fff; padding: .8rem 1.1rem; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,.25); font-weight: 600; transform: translateY(150%); transition: transform .35s; }
    .tb-aviso.ver { transform: none; }
    .tb-config label.form-check-label { font-size: .9rem; }
</style>

<div class="tb-barra">
    <div class="tb-periodos" role="tablist" aria-label="{{ __('Periodo') }}">
        @foreach (\App\Support\Tablero::PERIODOS as $clave => $texto)
            <a href="{{ route('tienda.admin.tablero', ['periodo' => $clave]) }}" data-periodo="{{ $clave }}" @class(['activo' => $periodo === $clave])>{{ __($texto) }}</a>
        @endforeach
    </div>
    <span class="tb-vivo" id="tb-vivo" title="{{ __('Los datos se actualizan solos') }}">
        <span class="tb-punto"></span>
        <span id="tb-estado-vivo">{{ $pref['intervalo'] ? __('En vivo') : __('Actualización manual') }}</span>
        · <span>{{ __('actualizado') }} <b id="tb-hora">{{ $datos['actualizado'] }}</b></span>
    </span>
    <button type="button" class="btn btn-sm btn-outline-secondary" id="tb-actualizar" title="{{ __('Actualizar ahora') }}">↻</button>
    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#tb-config" aria-expanded="false">⚙ {{ __('Personalizar') }}</button>
</div>

<div class="collapse mb-3" id="tb-config">
    <form method="POST" action="{{ route('tienda.admin.tablero.preferencias') }}" class="tb-tarjeta tb-config">
        @csrf
        <h3>{{ __('Personaliza tu tablero') }} <small>{{ __('Solo cambia cómo lo ves tú') }}</small></h3>
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="small fw-bold mb-1">{{ __('Secciones que quieres ver') }}</div>
                <div class="row">
                    @foreach (\App\Support\Tablero::SECCIONES as $clave => $texto)
                        <div class="col-sm-6">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="secciones[]" value="{{ $clave }}" id="sec-{{ $clave }}" @checked($ver($clave))>
                                <label class="form-check-label" for="sec-{{ $clave }}">{{ __($texto) }}</label>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <label class="small fw-bold mb-1" for="tb-periodo">{{ __('Periodo al abrir') }}</label>
                <select name="periodo" id="tb-periodo" class="form-select form-select-sm">
                    @foreach (\App\Support\Tablero::PERIODOS as $clave => $texto)
                        <option value="{{ $clave }}" @selected($pref['periodo'] === $clave)>{{ __($texto) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-3">
                <label class="small fw-bold mb-1" for="tb-intervalo">{{ __('Actualizar') }}</label>
                <select name="intervalo" id="tb-intervalo" class="form-select form-select-sm">
                    @foreach (\App\Support\Tablero::INTERVALOS as $seg => $texto)
                        <option value="{{ $seg }}" @selected($pref['intervalo'] === $seg)>{{ __($texto) }}</option>
                    @endforeach
                </select>
                <button class="btn btn-sm btn-primary w-100 mt-3">{{ __('Guardar') }}</button>
            </div>
        </div>
    </form>
</div>

@if (empty($secciones))
    <div class="tb-tarjeta tb-vacio">{{ __('No elegiste ninguna sección. Usa «Personalizar» para mostrar las que quieras.') }}</div>
@endif

@if ($ver('indicadores'))
    <div class="row g-3 mb-3" id="tb-indicadores">
        @foreach ($kpis as $clave => [$titulo, $icono, $fondo, $dinero])
            <div class="col-6 col-xl-3">
                <div class="tb-tarjeta tb-kpi" data-kpi="{{ $clave }}" data-dinero="{{ $dinero ? 1 : 0 }}">
                    <span class="tb-icono" style="background: {{ $fondo }}" aria-hidden="true">{{ $icono }}</span>
                    <div class="tb-etiqueta">{{ $titulo }}</div>
                    <div class="tb-valor">—</div>
                    <div class="tb-comparar"><span class="tb-igual">—</span> <span class="tb-antes"></span></div>
                </div>
            </div>
        @endforeach
    </div>
@endif

@if ($ver('pendientes'))
    <div class="row g-3 mb-3" id="tb-pendientes"></div>
@endif

<div class="row g-3 mb-3">
    @if ($ver('ventas'))
        <div class="{{ $ver('estados') ? 'col-xl-8' : 'col-12' }}">
            <div class="tb-tarjeta">
                <h3>{{ __('Ventas por día') }} <small id="tb-rango"></small></h3>
                <div id="tb-g-ventas" class="tb-grafica"></div>
            </div>
        </div>
    @endif
    @if ($ver('estados'))
        <div class="{{ $ver('ventas') ? 'col-xl-4' : 'col-lg-6' }}">
            <div class="tb-tarjeta">
                <h3>{{ __('Pedidos por estado') }}</h3>
                <div id="tb-g-estados" class="tb-grafica"></div>
            </div>
        </div>
    @endif
    @if ($ver('pagos'))
        <div class="col-lg-6">
            <div class="tb-tarjeta">
                <h3>{{ __('Ventas por forma de pago') }}</h3>
                <div id="tb-g-pagos" class="tb-grafica baja"></div>
            </div>
        </div>
    @endif
    @if ($ver('top'))
        <div class="col-lg-6">
            <div class="tb-tarjeta">
                <h3>{{ __('Productos más vendidos') }} <small>{{ __('por unidades') }}</small></h3>
                <div id="tb-g-top" class="tb-grafica baja"></div>
            </div>
        </div>
    @endif
</div>

<div class="row g-3 mb-4">
    @if ($ver('recientes') && isset($datos['recientes']))
        <div class="col-xl-7">
            <div class="tb-tarjeta">
                <h3>{{ __('Últimos pedidos') }} <a class="small" href="{{ route('vanilo.admin.order.index') }}">{{ __('Ver todos') }} →</a></h3>
                <table class="tb-tabla"><tbody id="tb-recientes"></tbody></table>
            </div>
        </div>
    @endif
    @if ($ver('inventario') && isset($datos['inventario']))
        <div class="col-xl-5">
            <div class="tb-tarjeta">
                <h3>{{ __('Productos con poco inventario') }} <small>{{ __(':n unidades o menos', ['n' => \App\Support\Tablero::POCO_INVENTARIO]) }}</small></h3>
                <table class="tb-tabla"><tbody id="tb-inventario"></tbody></table>
            </div>
        </div>
    @endif
    @if ($ver('tarjetas') && isset($datos['tarjetas']))
        <div class="col-xl-5">
            <div class="tb-tarjeta">
                <h3>{{ __('Tarjetas de regalo') }} <a class="small" href="{{ $datos['tarjetas']['url'] }}">{{ __('Ver') }} →</a></h3>
                <div class="tb-mini" id="tb-tarjetas"></div>
            </div>
        </div>
    @endif
</div>

<div class="tb-aviso" id="tb-aviso" role="status" aria-live="polite"></div>
@stop

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/echarts@5.5.1/dist/echarts.min.js"></script>
<script>
(function () {
    const URL_DATOS = @json(route('tienda.admin.tablero.datos'));
    const INTERVALO = {{ (int) $pref['intervalo'] }};
    const T = @json($textos);
    let periodo = @json($periodo);
    let datos = @json($datos);
    let ultimoPedido = datos.ultimoPedido;
    const graficas = {};
    const COLORES = ['#385170', '#29c79c', '#f39237', '#4a9dbe', '#a50b5e', '#e8cc67', '#8ea1a4'];
    const COLOR_ESTADO = { pending: '#e8cc67', processing: '#4a9dbe', completed: '#29c79c', cancelled: '#f2504a', withdrawn: '#8ea1a4' };

    const q = (n) => 'Q\u00a0' + Number(n || 0).toLocaleString('es-GT', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const entero = (n) => Number(n || 0).toLocaleString('es-GT');
    const el = (tag, clase, texto) => { const e = document.createElement(tag); if (clase) e.className = clase; if (texto !== undefined) e.textContent = texto; return e; };

    function grafica(id) {
        const caja = document.getElementById(id);
        if (!caja || typeof echarts === 'undefined') return null;
        if (!graficas[id]) graficas[id] = echarts.init(caja);
        return graficas[id];
    }
    function vacio(id, texto, hay) {
        const caja = document.getElementById(id);
        if (!caja) return false;
        let aviso = caja.parentNode.querySelector('.tb-vacio');
        if (!hay) {
            if (!aviso) { aviso = el('div', 'tb-vacio'); caja.parentNode.appendChild(aviso); }
            aviso.textContent = texto; caja.style.display = 'none';
        } else {
            if (aviso) aviso.remove();
            caja.style.display = '';
        }
        return hay;
    }

    function pintarIndicadores(d) {
        if (!d.indicadores) return;
        document.querySelectorAll('[data-kpi]').forEach((caja) => {
            const k = d.indicadores[caja.dataset.kpi];
            if (!k) return;
            const dinero = caja.dataset.dinero === '1';
            const valor = caja.querySelector('.tb-valor');
            const nuevo = dinero ? q(k.valor) : entero(k.valor);
            if (valor.textContent !== '—' && valor.textContent !== nuevo) {
                valor.classList.add('cambio'); setTimeout(() => valor.classList.remove('cambio'), 1500);
            }
            valor.textContent = nuevo;
            const insignia = caja.querySelector('.tb-comparar span');
            if (k.cambio === null) { insignia.className = 'tb-igual'; insignia.textContent = '—'; }
            else {
                insignia.className = k.cambio > 0 ? 'tb-sube' : (k.cambio < 0 ? 'tb-baja' : 'tb-igual');
                insignia.textContent = (k.cambio > 0 ? '▲ ' : (k.cambio < 0 ? '▼ ' : '')) + Math.abs(k.cambio).toLocaleString('es-GT') + '%';
            }
            caja.querySelector('.tb-antes').textContent = k.anterior > 0 ? T.vsAntes + ' ' + (dinero ? q(k.anterior) : entero(k.anterior)) : T.sinComparar;
        });
    }

    function pintarPendientes(d) {
        const fila = document.getElementById('tb-pendientes');
        if (!fila || !d.pendientes) return;
        fila.replaceChildren();
        d.pendientes.forEach((p) => {
            const col = el('div', 'col-6 col-md-4 col-xl');
            const a = el('a', 'tb-pendiente tb-c-' + p.color + (p.valor ? '' : ' cero'));
            a.href = p.url;
            a.append(el('span', 'n', p.valor ? entero(p.valor) : '✓'), el('span', 't', p.valor ? p.texto : p.texto + ' · ' + T.nada));
            col.appendChild(a); fila.appendChild(col);
        });
    }

    function pintarVentas(d) {
        if (!d.ventas) return;
        const rango = document.getElementById('tb-rango');
        if (rango) rango.textContent = d.periodoTexto + ' · ' + d.desde + ' – ' + d.hasta;
        if (!vacio('tb-g-ventas', T.sinVentas, d.ventas.ventas.some((v) => v > 0))) return;
        grafica('tb-g-ventas')?.setOption({
            color: ['#385170', '#29c79c'],
            tooltip: { trigger: 'axis', valueFormatter: undefined, formatter: (ps) => ps[0].axisValue + '<br>' + ps.map((p) => p.marker + p.seriesName + ': <b>' + (p.seriesIndex === 0 ? q(p.value) : entero(p.value)) + '</b>').join('<br>') },
            legend: { data: [T.ventas, T.pedidos], top: 0 },
            grid: { left: 8, right: 8, top: 36, bottom: 4, containLabel: true },
            xAxis: { type: 'category', data: d.ventas.etiquetas, axisTick: { show: false } },
            yAxis: [
                { type: 'value', axisLabel: { formatter: (v) => 'Q' + Number(v).toLocaleString('es-GT') }, splitLine: { lineStyle: { color: '#eef1f2' } } },
                { type: 'value', minInterval: 1, splitLine: { show: false } },
            ],
            series: [
                { name: T.ventas, type: 'line', smooth: true, symbolSize: 6, data: d.ventas.ventas, areaStyle: { opacity: .12 } },
                { name: T.pedidos, type: 'bar', yAxisIndex: 1, barMaxWidth: 14, data: d.ventas.pedidos, itemStyle: { borderRadius: [4, 4, 0, 0], opacity: .75 } },
            ],
        }, true);
    }

    function dona(id, lista, conDinero, colores) {
        if (!vacio(id, T.sinDatos, lista && lista.length > 0)) return;
        grafica(id)?.setOption({
            color: colores || COLORES,
            tooltip: { trigger: 'item', formatter: (p) => p.marker + p.name + ': <b>' + (conDinero ? q(p.value) : entero(p.value)) + '</b> (' + p.percent + '%)' },
            legend: { bottom: 0, type: 'scroll' },
            series: [{ type: 'pie', radius: ['48%', '74%'], center: ['50%', '45%'], avoidLabelOverlap: true, itemStyle: { borderColor: '#fff', borderWidth: 2, borderRadius: 6 },
                label: { formatter: (p) => conDinero ? q(p.value) : entero(p.value), fontWeight: 600 },
                data: lista.map((x) => ({ name: x.nombre, value: x.valor })) }],
        }, true);
    }

    function pintarTop(d) {
        if (!d.top || !vacio('tb-g-top', T.sinVentas, d.top.length > 0)) return;
        const lista = d.top.slice().reverse();
        grafica('tb-g-top')?.setOption({
            color: ['#4a9dbe'],
            tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' }, formatter: (ps) => { const x = lista[ps[0].dataIndex]; return x.nombre + '<br><b>' + entero(x.unidades) + ' ' + T.unidades + '</b> · ' + q(x.monto); } },
            grid: { left: 8, right: 40, top: 8, bottom: 4, containLabel: true },
            xAxis: { type: 'value', minInterval: 1, axisLabel: { show: false }, splitLine: { lineStyle: { color: '#eef1f2' } } },
            yAxis: { type: 'category', data: lista.map((x) => x.nombre.length > 28 ? x.nombre.slice(0, 27) + '…' : x.nombre), axisTick: { show: false } },
            series: [{ type: 'bar', data: lista.map((x) => x.unidades), barMaxWidth: 22, itemStyle: { borderRadius: [0, 6, 6, 0] }, label: { show: true, position: 'right', fontWeight: 700 } }],
        }, true);
    }

    function pintarRecientes(d) {
        const cuerpo = document.getElementById('tb-recientes');
        if (!cuerpo || !d.recientes) return;
        cuerpo.replaceChildren();
        if (!d.recientes.length) { const tr = el('tr'); const td = el('td', 'tb-vacio', T.sinDatos); tr.appendChild(td); cuerpo.appendChild(tr); return; }
        d.recientes.forEach((o) => {
            const tr = el('tr');
            const num = el('td'); const a = el('a', 'fw-bold', o.numero); a.href = o.url; num.appendChild(a);
            const cli = el('td', 'tb-nombre'); cli.append(el('div', '', o.cliente), el('small', 'text-muted', o.hace));
            const tot = el('td', 'text-end fw-bold text-nowrap', q(o.total));
            const est = el('td', 'text-end'); est.appendChild(el('span', 'tb-estado ' + o.clave, o.estado));
            tr.append(num, cli, tot, est); cuerpo.appendChild(tr);
        });
    }

    function pintarInventario(d) {
        const cuerpo = document.getElementById('tb-inventario');
        if (!cuerpo || !d.inventario) return;
        cuerpo.replaceChildren();
        if (!d.inventario.length) { const tr = el('tr'); tr.appendChild(el('td', 'tb-vacio', T.sinPoco)); cuerpo.appendChild(tr); return; }
        d.inventario.forEach((p) => {
            const tr = el('tr');
            const nom = el('td', 'tb-nombre'); const a = el('a', '', p.nombre); a.href = p.url; a.title = p.nombre; nom.append(a, el('div', 'small text-muted', p.sku || ''));
            const st = el('td', 'text-end'); st.appendChild(el('span', 'tb-stock ' + (p.existencias <= 0 ? 'cero' : 'poco'), p.existencias <= 0 ? T.agotado : entero(p.existencias)));
            tr.append(nom, st); cuerpo.appendChild(tr);
        });
    }

    function pintarTarjetas(d) {
        const caja = document.getElementById('tb-tarjetas');
        if (!caja || !d.tarjetas) return;
        caja.replaceChildren();
        [[q(d.tarjetas.saldo), T.saldo], [entero(d.tarjetas.activas), T.activas], [entero(d.tarjetas.emitidas), T.emitidas], [q(d.tarjetas.canjeado), T.canjeado]].forEach(([v, t]) => {
            const div = el('div'); div.append(el('b', '', v), el('span', '', t)); caja.appendChild(div);
        });
    }

    function pintar(d) {
        pintarIndicadores(d); pintarPendientes(d); pintarVentas(d);
        if (d.estados) dona('tb-g-estados', d.estados, false, d.estados.map((e) => COLOR_ESTADO[e.clave] || '#8ea1a4'));
        if (d.pagos) dona('tb-g-pagos', d.pagos, true);
        pintarTop(d); pintarRecientes(d); pintarInventario(d); pintarTarjetas(d);
        document.getElementById('tb-hora').textContent = d.actualizado;
    }

    // ---- En vivo: pide los datos cada INTERVALO segundos; se pausa si la pestaña no se ve
    const vivo = document.getElementById('tb-vivo'), estadoVivo = document.getElementById('tb-estado-vivo');
    let temporizador = null, pidiendo = false;
    function avisar(texto) {
        const a = document.getElementById('tb-aviso'); a.textContent = texto; a.classList.add('ver');
        clearTimeout(avisar.t); avisar.t = setTimeout(() => a.classList.remove('ver'), 5000);
    }
    async function actualizar() {
        if (pidiendo) return;
        pidiendo = true;
        try {
            const r = await fetch(URL_DATOS + '?periodo=' + encodeURIComponent(periodo), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (r.status === 401 || r.status === 419) { location.reload(); return; }
            if (!r.ok) throw new Error(r.status);
            const d = await r.json();
            if (d.ultimoPedido > ultimoPedido) avisar(T.nuevoPedido);
            ultimoPedido = d.ultimoPedido;
            datos = d; pintar(d);
            vivo.classList.remove('error'); estadoVivo.textContent = INTERVALO ? T.enVivo : T.manual;
        } catch (e) {
            vivo.classList.add('error'); estadoVivo.textContent = T.sinConexion;
        } finally {
            pidiendo = false;
            programar();
        }
    }
    function programar() {
        clearTimeout(temporizador);
        if (INTERVALO > 0 && !document.hidden) temporizador = setTimeout(actualizar, INTERVALO * 1000);
    }
    document.addEventListener('visibilitychange', () => {
        if (!INTERVALO) return;
        if (document.hidden) { clearTimeout(temporizador); vivo.classList.add('pausado'); estadoVivo.textContent = T.pausado; }
        else { vivo.classList.remove('pausado'); actualizar(); }
    });
    document.getElementById('tb-actualizar').addEventListener('click', actualizar);
    // Cambiar de periodo sin recargar la página
    document.querySelectorAll('[data-periodo]').forEach((a) => a.addEventListener('click', (e) => {
        e.preventDefault();
        periodo = a.dataset.periodo;
        document.querySelectorAll('[data-periodo]').forEach((x) => x.classList.toggle('activo', x === a));
        history.replaceState(null, '', a.href);
        actualizar();
    }));
    if (!INTERVALO) vivo.classList.add('pausado');
    window.addEventListener('resize', () => Object.values(graficas).forEach((g) => g.resize()));

    pintar(datos);
    programar();
})();
</script>
@endpush
