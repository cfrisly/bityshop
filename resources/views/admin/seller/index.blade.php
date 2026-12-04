@extends('appshell::layouts.private')

@section('title')
    {{ __('Vendedores') }}
@stop

@push('page-actions')
    @can('create sellers')
        <a href="{{ route('tienda.admin.seller.create') }}" class="btn btn-sm btn-outline-success">{{ __('+ Dar de alta vendedor') }}</a>
    @endcan
@endpush

@section('content')
    <div class="alert alert-info small">
        {{ __('Los vendedores son personas o proveedores que ofrecen sus productos en la tienda con su propia cuenta. Solo los roles con permiso "sellers" (por ahora Superusuario y Admin) pueden darlos de alta.') }}
    </div>

    <x-appshell::card accent="secondary">
        <x-slot:title>@yield('title') <span class="badge bg-secondary">{{ $vendedores->total() }}</span></x-slot:title>

        <form method="GET" action="{{ route('tienda.admin.seller.index') }}" class="d-flex gap-1 mb-3" role="search">
            <input type="search" name="buscar" value="{{ $buscar }}" class="form-control form-control-sm" placeholder="{{ __('Negocio, nombre, correo, teléfono o NIT') }}">
            <button class="btn btn-sm btn-primary">{{ __('Buscar') }}</button>
            @if ($buscar !== '')
                <a href="{{ route('tienda.admin.seller.index') }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Quitar filtros') }}">✕</a>
            @endif
        </form>

        @if ($vendedores->isEmpty())
            <p class="text-muted my-4 text-center">
                {{ $buscar !== '' ? __('No hay vendedores que coincidan con la búsqueda.') : __('Todavía no hay vendedores.') }}
            </p>
        @else
            <div class="table-responsive"><table class="table table-hover align-middle mb-0">
                <thead><tr>
                    <th>{{ __('Negocio') }}</th><th>{{ __('Persona') }}</th><th>{{ __('Teléfono') }}</th><th>{{ __('NIT') }}</th>
                    <th>{{ __('Estado') }}</th><th>{{ __('Alta') }}</th><th></th>
                </tr></thead>
                <tbody>
                @foreach ($vendedores as $v)
                    <tr>
                        <td><strong>{{ $v->business_name }}</strong>@if($v->notes)<div class="small text-muted">{{ \Illuminate\Support\Str::limit($v->notes, 80) }}</div>@endif</td>
                        <td>
                            @if ($v->user)
                                @can('view users')
                                    <a href="{{ route('appshell.user.show', $v->user) }}">{{ $v->user->name }}</a>
                                @else
                                    {{ $v->user->name }}
                                @endcan
                                <div class="small text-muted">{{ $v->user->email }}</div>
                            @else
                                <span class="text-muted">{{ __('cuenta eliminada') }}</span>
                            @endif
                        </td>
                        <td class="text-nowrap">{{ $v->phone ?: '—' }}</td>
                        <td>{{ $v->tax_nr ?: '—' }}</td>
                        <td>
                            @if ($v->is_active)<span class="badge bg-success">{{ __('Activo') }}</span>
                            @else<span class="badge bg-secondary">{{ __('Inactivo') }}</span>@endif
                        </td>
                        <td class="small text-muted text-nowrap">{{ $v->created_at?->format('d/m/Y') }}@if($v->creador)<div>{{ $v->creador->name }}</div>@endif</td>
                        <td class="text-end">
                            @can('edit sellers')
                                <a href="{{ route('tienda.admin.seller.edit', $v) }}" class="btn btn-sm btn-outline-primary">{{ __('Editar') }}</a>
                            @endcan
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        @endif
    </x-appshell::card>

    <div class="my-4">{!! $vendedores->links() !!}</div>
@stop
