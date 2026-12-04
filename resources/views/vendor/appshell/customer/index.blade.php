{{-- Copia de appshell::customer.index con buscador (nombre, correo, teléfono, NIT) y rango de fechas de registro.
     Original: vendor/konekt/appshell/src/resources/views/customer/index.blade.php --}}
@extends('appshell::layouts.private')

@section('title')
    {{ __('Customers') }}
@stop

@push('page-actions')
    <x-appshell::create-action model-name="customer" route="appshell.customer.create" />
@endpush

@section('content')
    @php
        $hoy = now()->toDateString();
        $rapidos = [
            __('Hoy') => [$hoy, $hoy],
            __('Últimos 7 días') => [now()->subDays(6)->toDateString(), $hoy],
            __('Este mes') => [now()->startOfMonth()->toDateString(), $hoy],
            __('Mes pasado') => [now()->subMonthNoOverflow()->startOfMonth()->toDateString(), now()->subMonthNoOverflow()->endOfMonth()->toDateString()],
        ];
        $filtrando = $buscar !== '' || $desde || $hasta || $estado !== null;
    @endphp

    <x-appshell::card accent="secondary">
        <x-slot:title>@yield('title')</x-slot:title>

        <form method="GET" action="{{ route('appshell.customer.index') }}" class="row g-2 align-items-end mb-3" role="search">
            <div class="col-12 col-lg-4">
                <label for="buscar" class="form-label small mb-1">{{ __('Buscar') }}</label>
                <input type="search" id="buscar" name="buscar" value="{{ $buscar }}" class="form-control form-control-sm"
                       placeholder="{{ __('Nombre, correo, teléfono o NIT') }}" autofocus>
            </div>
            <div class="col-6 col-lg-2">
                <label for="desde" class="form-label small mb-1">{{ __('Creados desde') }}</label>
                <input type="date" id="desde" name="desde" value="{{ $desde?->toDateString() }}" max="{{ $hoy }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-lg-2">
                <label for="hasta" class="form-label small mb-1">{{ __('hasta') }}</label>
                <input type="date" id="hasta" name="hasta" value="{{ $hasta?->toDateString() }}" max="{{ $hoy }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-lg-2">
                <label for="is_active" class="form-label small mb-1">{{ __('Estado') }}</label>
                <select id="is_active" name="is_active" class="form-select form-select-sm">
                    <option value="" @selected($estado === null)>{{ __('Todos') }}</option>
                    <option value="1" @selected($estado === '1')>{{ __('Activos') }}</option>
                    <option value="0" @selected($estado === '0')>{{ __('Inactivos') }}</option>
                </select>
            </div>
            <div class="col-6 col-lg-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary flex-grow-1">{{ __('Buscar') }}</button>
                @if ($filtrando)
                    <a href="{{ route('appshell.customer.index') }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Quitar filtros') }}">✕</a>
                @endif
            </div>
            <div class="col-12 small">
                <span class="text-muted me-1">{{ __('Creados:') }}</span>
                @foreach ($rapidos as $texto => [$d, $h])
                    @php($activo = $desde?->toDateString() === $d && $hasta?->toDateString() === $h)
                    <a href="{{ route('appshell.customer.index', array_filter(['buscar' => $buscar ?: null, 'is_active' => $estado, 'desde' => $d, 'hasta' => $h], fn ($v) => $v !== null)) }}"
                       class="badge rounded-pill text-decoration-none {{ $activo ? 'bg-primary' : 'bg-light text-dark border' }}">{{ $texto }}</a>
                @endforeach
            </div>
        </form>

        @if ($filtrando)
            <p class="small mb-2" id="resultado-busqueda">
                <strong>{{ $customers->total() === 1 ? __(':n cliente', ['n' => 1]) : __(':n clientes', ['n' => $customers->total()]) }}</strong>
                @if ($buscar !== '') {{ __('con «:texto»', ['texto' => $buscar]) }} @endif
                @if ($desde && $hasta)
                    @if ($desde->equalTo($hasta))
                        {{ __('creados el :fecha', ['fecha' => $desde->format('d/m/Y')]) }}
                    @else
                        {{ __('creados del :desde al :hasta', ['desde' => $desde->format('d/m/Y'), 'hasta' => $hasta->format('d/m/Y')]) }}
                    @endif
                @elseif ($desde)
                    {{ __('creados desde el :fecha', ['fecha' => $desde->format('d/m/Y')]) }}
                @elseif ($hasta)
                    {{ __('creados hasta el :fecha', ['fecha' => $hasta->format('d/m/Y')]) }}
                @endif
                @if ($estado !== null) · {{ $estado === '1' ? __('activos') : __('inactivos') }} @endif
            </p>
        @endif

        @if ($customers->total() === 0)
            <p class="text-muted my-4 text-center">{{ __('No hay clientes que coincidan con la búsqueda.') }}</p>
        @else
            {!! $table->render($customers) !!}
        @endif
    </x-appshell::card>

    <div class="my-4">
        {!! $customers->links() !!}
    </div>
@stop
