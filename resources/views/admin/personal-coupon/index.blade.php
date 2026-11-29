@extends('appshell::layouts.private')

@section('title')
    {{ __('Cupones personales') }}
@stop

@push('page-actions')
    @can('create personal coupons')
        <a href="{{ route('tienda.admin.personal-coupon.create') }}" class="btn btn-sm btn-outline-success">+ {{ __('Dar un cupón') }}</a>
    @endcan
@endpush

@section('content')
    @if($pendientes > 0)
        <div class="alert alert-warning d-flex justify-content-between align-items-center">
            <span>{{ trans_choice('{1} Hay 1 cupón pendiente de autorización.|[2,*] Hay :n cupones pendientes de autorización.', $pendientes, ['n' => $pendientes]) }}</span>
            <a class="btn btn-sm btn-warning" href="{{ route('tienda.admin.personal-coupon.index', ['estado' => \App\Models\CuponPersonal::PENDIENTE]) }}">{{ __('Ver pendientes') }}</a>
        </div>
    @endif

    <x-appshell::card accent="secondary">
        <x-slot:title>{{ __('Cupones para clientes') }}</x-slot:title>
        <p class="small text-muted">{{ __('Cupones de un solo uso para un cliente: para compensarlo si algo salió mal o para agradarlo. Los de cumpleaños se crean solos (Configuración → Tienda → Cupón de cumpleaños).') }}</p>

        <form method="GET" class="row g-2 mb-3">
            <div class="col-md-5"><input type="text" name="buscar" class="form-control form-control-sm" value="{{ $buscar }}" placeholder="{{ __('Nombre o correo del cliente') }}"></div>
            <div class="col-md-4">
                <select name="estado" class="form-select form-select-sm">
                    <option value="">{{ __('Todos los estados') }}</option>
                    @foreach([\App\Models\CuponPersonal::PENDIENTE => __('Pendiente de autorización'), \App\Models\CuponPersonal::ACTIVO => __('Autorizado'), \App\Models\CuponPersonal::RECHAZADO => __('Rechazado'), \App\Models\CuponPersonal::CANCELADO => __('Cancelado')] as $valor => $texto)
                        <option value="{{ $valor }}" @selected($estado === $valor)>{{ $texto }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3"><button class="btn btn-sm btn-outline-secondary w-100">{{ __('Filtrar') }}</button></div>
        </form>

        @if($cupones->isEmpty())
            <p class="text-muted mb-0">{{ __('Todavía no hay cupones personales.') }}</p>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>{{ __('Cliente') }}</th><th>{{ __('Beneficio') }}</th><th>{{ __('Motivo') }}</th><th>{{ __('Estado') }}</th><th>{{ __('Vence') }}</th></tr></thead>
                    <tbody>
                    @foreach($cupones as $c)
                        <tr>
                            <td><a href="{{ route('tienda.admin.personal-coupon.show', $c) }}">{{ $c->user?->name }}</a><div class="small text-muted">{{ $c->user?->email }}</div></td>
                            <td>{{ $c->beneficioTexto() }}</td>
                            <td class="small">{{ $c->origen === \App\Models\CuponPersonal::CUMPLEANOS ? '🎂 ' : '' }}{{ \Illuminate\Support\Str::limit($c->motivo, 60) }}</td>
                            <td><span class="badge bg-{{ $c->estadoColor() }}">{{ $c->estadoTexto() }}</span></td>
                            <td>{{ $c->expires_at?->format('d/m/Y') ?? '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $cupones->links('pagination::bootstrap-5') }}</div>
        @endif
    </x-appshell::card>
@stop
