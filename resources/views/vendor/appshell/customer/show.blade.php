{{-- Copia de appshell::customer.show con la tarjeta «Contacto y cuenta» (correo, rol...). Original: vendor/konekt/appshell/src/resources/views/customer/show.blade.php --}}
@extends('appshell::layouts.private')

@section('title')
    {{ $customer->getName() }}
@stop

@push('page-actions')
    <x-appshell::standard-actions :model="$customer" route="appshell.customer" :name="$customer->name" />
@endpush

@section('content')

    <div class="row my-3">
        <div class="col">
            <x-appshell::card-with-icon :icon="enum_icon($customer->type)" :type="$customer->is_active ? 'success' : 'warning'">
                {{ $customer->getName() }}
                @if (!$customer->is_active)
                    <x-appshell::badge variant="secondary" font-size="6">
                        {{ __('inactive') }}
                    </x-appshell::badge>
                @endif

                <x-slot:subtitle>
                    @if($customer->customer_number)
                        <span title="{{ __('Customer Number') }}">{{ $customer->customer_number }}</span> |
                    @endif
                    <span title="{{ __('Customer type') }}">{{ $customer->type->label() }}</span>
                </x-slot:subtitle>
            </x-appshell::card-with-icon>
        </div>

        <div class="col">
            <x-appshell::card-with-icon icon="money" :type="$customer->last_purchase_at ? 'success' : null">
                {{ number_format($customer->ltv ?? 0) }} {{ $customer->currency }}
                <x-slot:subtitle>
                    {{ __('Lifetime Value') }} | {{ __('Last purchase') }}
                    {{ show_date($customer->last_purchase_at, __('never')) }}
                </x-slot:subtitle>
            </x-appshell::card-with-icon>
        </div>

        <div class="col">
            <x-appshell::card-with-icon icon="time" type="info">
                {{ __('Time zone') }}
                {{ $customer->timezone ?? config('app.timezone') }}
                <x-slot:subtitle>
                    {{ __('Customer since') }}
                    {{ show_date($customer->created_at) }}
                </x-slot:subtitle>
            </x-appshell::card-with-icon>
        </div>

    </div>

    {{-- Agregado por la tienda: correo, teléfono, rol y cuenta --}}
    @php($cuenta = \App\Support\RolDeCliente::usuario($customer))
    <x-appshell::card accent="secondary">
        <x-slot:title>{{ __('Contacto y cuenta') }}</x-slot:title>
        <div class="row">
            <div class="col-md-6">
                <table class="table table-sm mb-md-0">
                    <tr>
                        <th class="w-40">{{ __('Correo') }}</th>
                        <td>
                            @if($customer->email)
                                <a href="mailto:{{ $customer->email }}">{{ $customer->email }}</a>
                            @else
                                <span class="text-muted">{{ __('sin correo') }}</span>
                            @endif
                        </td>
                    </tr>
                    <tr><th>{{ __('Teléfono') }}</th><td>{{ $customer->phone ?: '—' }}</td></tr>
                    @if($customer->tax_nr)
                        <tr><th>{{ __('NIT') }}</th><td>{{ $customer->tax_nr }}</td></tr>
                    @endif
                </table>
            </div>
            <div class="col-md-6">
                <table class="table table-sm mb-0">
                    <tr><th class="w-40">{{ __('Rol') }}</th><td>{!! \App\Support\RolDeCliente::insignia($customer) !!}</td></tr>
                    @if($cuenta)
                        <tr><th>{{ __('Entra con') }}</th><td>{{ \App\Support\RolDeCliente::acceso($customer) }}</td></tr>
                        <tr>
                            <th>{{ __('Correo verificado') }}</th>
                            <td>{!! $cuenta->email_verified_at ? '<span class="text-success">✔ ' . e(__('Sí')) . '</span>' : '<span class="text-warning">' . e(__('Todavía no')) . '</span>' !!}</td>
                        </tr>
                        <tr><th>{{ __('Último acceso') }}</th><td>{{ $cuenta->last_login_at ? $cuenta->last_login_at->format('d/m/Y H:i') : __('nunca') }}</td></tr>
                        @can('view users')
                            <tr><th>{{ __('Cuenta de usuario') }}</th><td><a href="{{ route('appshell.user.show', $cuenta) }}">{{ $cuenta->name }} →</a></td></tr>
                        @endcan
                    @endif
                </table>
            </div>
        </div>
    </x-appshell::card>

    <x-appshell::card>
        <x-slot:title>
            {{ __('Purchases') }} <span class="badge bg-secondary">{{ $purchasesCount }}</span>
        </x-slot:title>

        <x-slot:actions>
            {!! Form::open(['url' => route('appshell.customer.show', $customer), 'method' => 'GET', 'class' => 'd-flex gap-1 flex-row align-items-center flex-wrap']) !!}
                <div>
                    {{ Form::date('start_date', $period->start, [
                        'class' => 'form-control form-control-sm' . ($errors->has('start_date') ? ' is-invalid' : ''),
                    ])}}

                    @if ($errors->has('start_date'))
                        <div class="invalid-feedback">{{ $errors->first('start_date') }}</div>
                    @endif
                </div>

                <div>
                    {{ Form::date('end_date', $period->end, [
                        'class' => 'form-control form-control-sm' . ($errors->has('end_date') ? ' is-invalid' : ''),
                    ])}}

                    @if ($errors->has('end_date'))
                        <div class="invalid-feedback">{{ $errors->first('end_date') }}</div>
                    @endif
                </div>

                <div>
                    {{ Form::select('resolution', $resolutions, request('resolution'), [
                        'class' => 'form-select form-select-sm' . ($errors->has('resolution') ? ' is-invalid' : '')
                    ]) }}
                    @if ($errors->has('resolution'))
                        <div class="invalid-feedback">{{ $errors->first('resolution') }}</div>
                    @endif
                </div>

                <x-appshell::button size="sm">
                    {{ __('Filter') }}
                </x-appshell::button>
            {!! Form::close() !!}
        </x-slot:actions>

        <div id="purchasesChart" style="height:350px"></div>
        <p class="small text-muted mb-0">{{ __('Cuenta como compra cada pedido completado.') }}</p>
    </x-appshell::card>

    {{-- Agregado por la tienda: todos los pedidos del cliente (también pendientes y cancelados) --}}
    <x-appshell::card>
        <x-slot:title>
            {{ __('Pedidos') }} <span class="badge bg-secondary">{{ $pedidos->count() }}</span>
        </x-slot:title>

        @if ($pedidos->isEmpty())
            <p class="text-muted mb-0">{{ __('Este cliente todavía no ha hecho pedidos.') }}</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>{{ __('Pedido') }}</th>
                            <th>{{ __('Fecha') }}</th>
                            <th>{{ __('Estado') }}</th>
                            <th class="text-end">{{ __('Total') }}</th>
                            <th>{{ __('Forma de pago') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pedidos as $pedido)
                            @php($estadoPedido = $pedido->status->value())
                            <tr>
                                <td>
                                    @can('view orders')
                                        <a href="{{ route('vanilo.admin.order.show', $pedido) }}">{{ $pedido->number }}</a>
                                    @else
                                        {{ $pedido->number }}
                                    @endcan
                                </td>
                                <td class="text-nowrap">{{ ($pedido->ordered_at ?? $pedido->created_at)?->format('d/m/Y H:i') }}</td>
                                <td>
                                    <span class="badge bg-{{ ['completed' => 'success', 'cancelled' => 'secondary', 'pending' => 'warning', 'processing' => 'info'][$estadoPedido] ?? 'light' }}">{{ __($pedido->status->label()) }}</span>
                                </td>
                                <td class="text-end text-nowrap {{ $estadoPedido === 'cancelled' ? 'text-muted text-decoration-line-through' : '' }}">{{ format_price($pedido->total()) }}</td>
                                <td class="small">{{ \App\Support\Pagos::metodoDe($pedido)?->getName() ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($pedidos->count() >= 100)
                <p class="small text-muted mt-2 mb-0">{{ __('Se muestran los últimos 100 pedidos.') }}</p>
            @endif
        @endif
    </x-appshell::card>

    @include('appshell::address._index', ['addresses' => $customer->addresses, 'of' => $customer])

    {{-- Agregado por la tienda: historial del cliente y de su cuenta --}}
    @include('admin.historial._tabla', [
        'historial' => \App\Support\Historial::de($cuenta?->id, $customer->id),
        'editar' => auth()->user()->can('edit customers')
            ? '<a class="btn btn-sm btn-outline-primary" href="' . e(route('appshell.customer.edit', $customer)) . '">' . e(__('Corregir datos')) . '</a>'
            : null,
    ])
@stop

@section('scripts')
    <script src="https://cdn.jsdelivr.net/npm/echarts@5.5.1/dist/echarts.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const purchasesChart = echarts.init(document.getElementById('purchasesChart'));

            window.addEventListener('resize', function () {
                purchasesChart.resize();
            });

            purchasesChart.setOption({
                xAxis: {
                    type: 'category',
                    data: @json($customerPurchases->keys()),
                },
                yAxis: {
                    type: 'value'
                },
                series: [
                    {
                        name: 'Total purchase',
                        type: 'bar',
                        data: @json($customerPurchases->values()),
                        itemStyle: {
                            color: '{{ theme_color(\Konekt\AppShell\Theme\ThemeColor::PRIMARY) }}',
                            borderRadius: 6,
                        }
                    },
                ],
                tooltip: {
                    formatter(params) {
                        return `<p>${params.name}</p>${params.marker}${params.seriesName}<span style="float: right; margin-left: 10px"><b>${params.value.toFixed(2)} {{$customer->currency}}</b></span>`;
                    },
                },
                legend: false,
                grid: {
                    left: 40,
                    top: 30,
                    right: 20,
                    bottom: 20,
                },
            });
        });
    </script>
@endsection
