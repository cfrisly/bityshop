@extends('appshell::layouts.private')

@section('title')
    {{ __('Banners de inicio') }}
@stop

@section('content')
    <div class="alert alert-info small">
        {{ __('Se muestran en la página de inicio, arriba de los productos: el carrusel principal pasa solo cada pocos segundos y a la derecha van los dos primeros banners laterales. Solo se ven los activos y dentro de sus fechas.') }}
        <a href="{{ route('product.index') }}" target="_blank" rel="noopener">{{ __('Ver la página de inicio →') }}</a>
    </div>

    @foreach (\App\Models\Banner::POSICIONES as $posicion => $nombre)
        @php([$ancho, $alto] = \App\Models\Banner::MEDIDAS[$posicion])
        <x-appshell::card accent="secondary">
            <x-slot:title>{{ __($nombre) }} <span class="badge bg-secondary">{{ ($grupos[$posicion] ?? collect())->count() }}</span></x-slot:title>
            <x-slot:actions>
                @can('create banners')
                    <a href="{{ route('tienda.admin.banner.create', ['posicion' => $posicion]) }}" class="btn btn-sm btn-outline-success">{{ __('+ Agregar') }}</a>
                @endcan
            </x-slot:actions>
            <p class="small text-muted">
                {{ __('Medida recomendada: :ancho × :alto px.', ['ancho' => $ancho, 'alto' => $alto]) }}
                @if ($posicion === \App\Models\Banner::LATERAL) {{ __('Se muestran los dos primeros según el orden.') }} @endif
            </p>
            @if (($grupos[$posicion] ?? collect())->isEmpty())
                <p class="text-muted mb-0">{{ __('Todavía no hay banners aquí.') }}</p>
            @else
                <div class="table-responsive"><table class="table align-middle mb-0">
                    <thead><tr><th style="width: 200px">{{ __('Imagen') }}</th><th>{{ __('Título') }}</th><th>{{ __('Lleva a') }}</th><th>{{ __('Orden') }}</th><th>{{ __('Estado') }}</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($grupos[$posicion] as $b)
                        <tr>
                            <td><img src="{{ $b->url() }}" alt="" class="img-fluid rounded border" style="max-height: 90px"></td>
                            <td><strong>{{ $b->titulo }}</strong>
                                @if ($b->desde || $b->hasta)
                                    <div class="small text-muted">{{ $b->desde?->format('d/m/Y') ?? '…' }} – {{ $b->hasta?->format('d/m/Y') ?? '…' }}</div>
                                @endif
                            </td>
                            <td class="small text-break">{{ $b->enlace ?: '—' }}</td>
                            <td>{{ $b->orden }}</td>
                            <td>
                                @if ($b->vigente())<span class="badge bg-success">{{ __('Visible') }}</span>
                                @elseif (!$b->activo)<span class="badge bg-secondary">{{ __('Oculto') }}</span>
                                @elseif ($b->hasta && $b->hasta->isPast())<span class="badge bg-secondary">{{ __('Ya terminó') }}</span>
                                @else<span class="badge bg-info text-dark">{{ __('Programado') }}</span>@endif
                            </td>
                            <td class="text-end text-nowrap">
                                @can('edit banners')
                                    <a href="{{ route('tienda.admin.banner.edit', $b) }}" class="btn btn-sm btn-outline-primary">{{ __('Editar') }}</a>
                                @endcan
                                @can('delete banners')
                                    <form action="{{ route('tienda.admin.banner.destroy', $b) }}" method="POST" class="d-inline" onsubmit="return confirm(@js(__('¿Eliminar este banner?')));">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger">{{ __('Eliminar') }}</button>
                                    </form>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif
        </x-appshell::card>
    @endforeach
@stop
