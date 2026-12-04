@extends('appshell::layouts.private')

@section('title')
    {{ __('Vendedores') }}
@stop

@section('content')
    <div class="alert alert-info small">
        {{ __('Para ser vendedor, la persona primero tiene que ser cliente y enviar su solicitud desde Mi cuenta → Vender en la tienda. Aquí se aprueban o rechazan. Solo los roles con permiso "sellers" (por ahora Superusuario y Admin) pueden hacerlo.') }}
    </div>

    <ul class="nav nav-tabs mb-3">
        @foreach (\App\Models\Seller::ESTADOS as $clave => $texto)
            <li class="nav-item">
                <a class="nav-link {{ $estado === $clave ? 'active' : '' }}" href="{{ route('tienda.admin.seller.index', ['estado' => $clave]) }}">
                    {{ __($texto) }}
                    <span class="badge {{ $clave === \App\Models\Seller::PENDIENTE && ($conteo[$clave] ?? 0) > 0 ? 'bg-warning text-dark' : 'bg-secondary' }}">{{ $conteo[$clave] ?? 0 }}</span>
                </a>
            </li>
        @endforeach
    </ul>

    <x-appshell::card accent="secondary">
        <x-slot:title>{{ __(\App\Models\Seller::ESTADOS[$estado]) }}</x-slot:title>

        <form method="GET" action="{{ route('tienda.admin.seller.index') }}" class="d-flex gap-1 mb-3" role="search">
            <input type="hidden" name="estado" value="{{ $estado }}">
            <input type="search" name="buscar" value="{{ $buscar }}" class="form-control form-control-sm" placeholder="{{ __('Negocio, nombre, correo, teléfono o NIT') }}">
            <button class="btn btn-sm btn-primary">{{ __('Buscar') }}</button>
            @if ($buscar !== '')
                <a href="{{ route('tienda.admin.seller.index', ['estado' => $estado]) }}" class="btn btn-sm btn-outline-secondary" title="{{ __('Quitar filtros') }}">✕</a>
            @endif
        </form>

        @if ($vendedores->isEmpty())
            <p class="text-muted my-4 text-center">
                @if ($buscar !== '')
                    {{ __('No hay vendedores que coincidan con la búsqueda.') }}
                @elseif ($estado === \App\Models\Seller::PENDIENTE)
                    {{ __('No hay solicitudes pendientes.') }}
                @elseif ($estado === \App\Models\Seller::APROBADO)
                    {{ __('Todavía no hay vendedores.') }}
                @else
                    {{ __('No hay solicitudes rechazadas.') }}
                @endif
            </p>
        @else
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr>
                    <th>{{ __('Negocio') }}</th><th>{{ __('Cliente') }}</th><th>{{ __('Teléfono') }} / {{ __('NIT') }}</th>
                    <th>{{ $estado === \App\Models\Seller::PENDIENTE ? __('Enviada') : __('Revisada') }}</th><th></th>
                </tr></thead>
                <tbody>
                @foreach ($vendedores as $v)
                    <tr>
                        <td style="max-width: 28rem">
                            <strong>{{ $v->business_name }}</strong>
                            @if ($estado === \App\Models\Seller::APROBADO)
                                @if ($v->is_active)<span class="badge bg-success">{{ __('Activo') }}</span>
                                @else<span class="badge bg-secondary">{{ __('Pausado') }}</span>@endif
                            @endif
                            @if ($v->description)<div class="small">{{ __('Quiere vender:') }} {{ $v->description }}</div>@endif
                            @if ($v->address)<div class="small text-muted">{{ $v->address }}</div>@endif
                            @if ($v->rechazado() && $v->rejection_reason)<div class="small text-danger">{{ __('Motivo:') }} {{ $v->rejection_reason }}</div>@endif
                            @if ($v->notes)<div class="small text-muted fst-italic">{{ __('Nota interna:') }} {{ \Illuminate\Support\Str::limit($v->notes, 120) }}</div>@endif
                        </td>
                        <td>
                            @if ($v->user)
                                @can('view users')
                                    <a href="{{ route('appshell.user.show', $v->user) }}">{{ $v->user->name }}</a>
                                @else
                                    {{ $v->user->name }}
                                @endcan
                                <div class="small text-muted">{{ $v->user->email }}</div>
                                <div class="small text-muted">{{ __('Cliente desde') }} {{ $v->user->created_at?->format('d/m/Y') }}</div>
                            @else
                                <span class="text-muted">{{ __('cuenta eliminada') }}</span>
                            @endif
                        </td>
                        <td class="text-nowrap">{{ $v->phone ?: '—' }}<div class="small text-muted">{{ $v->tax_nr ?: '' }}</div></td>
                        <td class="small text-muted text-nowrap">
                            @if ($estado === \App\Models\Seller::PENDIENTE)
                                {{ $v->updated_at?->format('d/m/Y H:i') }}
                            @else
                                {{ $v->reviewed_at?->format('d/m/Y H:i') }}@if($v->revisor)<div>{{ $v->revisor->name }}</div>@endif
                            @endif
                        </td>
                        <td class="text-end" style="min-width: 15rem">
                            @can('edit sellers')
                                @if ($v->pendiente())
                                    <form action="{{ route('tienda.admin.seller.approve', $v) }}" method="POST" class="d-inline"
                                          onsubmit="return confirm(@js(__('¿Aprobar a «:negocio» como vendedor? Se le habilitará «Mi negocio» y le avisaremos por correo.', ['negocio' => $v->business_name])));">
                                        @csrf
                                        <button class="btn btn-sm btn-success">{{ __('Aprobar') }}</button>
                                    </form>
                                    <button class="btn btn-sm btn-outline-danger" type="button" data-bs-toggle="collapse" data-bs-target="#rechazar-{{ $v->id }}">{{ __('Rechazar') }}</button>
                                    <form action="{{ route('tienda.admin.seller.reject', $v) }}" method="POST" class="collapse mt-2 text-start" id="rechazar-{{ $v->id }}">
                                        @csrf
                                        <textarea name="rejection_reason" class="form-control form-control-sm mb-1" rows="2" maxlength="500" required minlength="5"
                                                  placeholder="{{ __('Motivo (se lo enviamos al cliente)') }}"></textarea>
                                        <button class="btn btn-sm btn-danger">{{ __('Rechazar solicitud') }}</button>
                                    </form>
                                @else
                                    <a href="{{ route('tienda.admin.seller.edit', $v) }}" class="btn btn-sm btn-outline-primary">{{ __('Editar') }}</a>
                                @endif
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
