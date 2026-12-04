{{--
    Historial de un usuario y su cliente: quién cambió qué, cuándo y desde dónde.
    Recibe $historial (App\Support\Historial::de) y opcional $editar (enlace para corregir un dato).
--}}
<x-appshell::card>
    <x-slot:title>
        {{ __('Historial') }} <span class="badge bg-secondary">{{ $historial->count() }}</span>
    </x-slot:title>
    @isset($editar)
        <x-slot:actions>{!! $editar !!}</x-slot:actions>
    @endisset

    @if ($historial->isEmpty())
        <p class="text-muted mb-0">{{ __('Todavía no hay movimientos. Desde ahora se anotan los cambios de datos, roles e inicios de sesión.') }}</p>
    @else
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead>
                    <tr>
                        <th style="width: 9rem">{{ __('Fecha') }}</th>
                        <th>{{ __('Qué pasó') }}</th>
                        <th>{{ __('Detalle') }}</th>
                        <th>{{ __('Quién') }}</th>
                        @can('view users')<th>{{ __('IP') }}</th>@endcan
                    </tr>
                </thead>
                <tbody>
                    @foreach ($historial as $h)
                        <tr>
                            <td class="text-nowrap small">{{ $h->fecha->format('d/m/Y H:i') }}</td>
                            <td class="text-nowrap">
                                @php($color = ['inicio_fallido' => 'danger', 'eliminado' => 'danger', 'roles' => 'warning', 'creado' => 'success', 'inicio_sesion' => 'info'][$h->tipo_accion] ?? 'secondary')
                                <span class="badge bg-{{ $color }}">{{ $h->accion }}</span>
                                <span class="small text-muted">· {{ $h->de }}</span>
                            </td>
                            <td class="small">
                                @if ($h->detalle)<div>{{ $h->detalle }}</div>@endif
                                @foreach ($h->cambios as $c)
                                    <div>
                                        <strong>{{ $c['campo'] }}:</strong>
                                        <span class="text-muted text-decoration-line-through">{{ $c['antes'] ?? '—' }}</span>
                                        → <span>{{ $c['despues'] ?? '—' }}</span>
                                    </div>
                                @endforeach
                            </td>
                            <td class="small text-nowrap">{{ $h->propio ? __('El mismo usuario') : $h->autor }}</td>
                            @can('view users')<td class="small text-muted text-nowrap">{{ $h->ip }}</td>@endcan
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($historial->count() >= 100)
            <p class="small text-muted mt-2 mb-0">{{ __('Se muestran los últimos 100 movimientos.') }}</p>
        @endif
    @endif
</x-appshell::card>
