@extends('appshell::layouts.private')

@section('title')
    {{ __('Tarjetas de regalo') }}
@stop

@push('page-actions')
    @can('create gift cards')
        <a href="{{ route('tienda.admin.gift-card.create') }}" class="btn btn-sm btn-outline-success">+ {{ __('Emitir tarjeta') }}</a>
    @endcan
@endpush

@section('content')
    @if($pendientes > 0)
        <div class="alert alert-warning d-flex justify-content-between align-items-center">
            <span>{{ trans_choice('{1} Hay 1 tarjeta pendiente de autorización.|[2,*] Hay :n tarjetas pendientes de autorización.', $pendientes, ['n' => $pendientes]) }}</span>
            <a class="btn btn-sm btn-warning" href="{{ route('tienda.admin.gift-card.index', ['estado' => \App\Models\GiftCard::PENDIENTE_AUTORIZACION]) }}">{{ __('Ver pendientes') }}</a>
        </div>
    @endif

    <x-appshell::card accent="secondary">
        <x-slot:title>{{ __('Tarjetas de regalo') }}</x-slot:title>

        <form method="GET" class="row g-2 mb-3">
            <div class="col-md-5">
                <input type="text" name="buscar" class="form-control form-control-sm" value="{{ $buscar }}" placeholder="{{ __('Últimos 4 del código, nombre o correo') }}">
            </div>
            <div class="col-md-4">
                <select name="estado" class="form-select form-select-sm">
                    <option value="">{{ __('Todos los estados') }}</option>
                    @foreach([\App\Models\GiftCard::PENDIENTE_AUTORIZACION => __('Pendiente de autorización'), \App\Models\GiftCard::PENDIENTE_PAGO => __('Pendiente de pago'), \App\Models\GiftCard::ACTIVA => __('Activa'), \App\Models\GiftCard::RECHAZADA => __('Rechazada'), \App\Models\GiftCard::CANCELADA => __('Cancelada')] as $valor => $texto)
                        <option value="{{ $valor }}" @selected($estado === $valor)>{{ $texto }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3"><button class="btn btn-sm btn-outline-secondary w-100">{{ __('Filtrar') }}</button></div>
        </form>

        @if($tarjetas->isEmpty())
            <p class="text-muted mb-0">{{ __('No hay tarjetas de regalo.') }}</p>
        @else
            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th>{{ __('Código') }}</th><th>{{ __('Origen') }}</th><th>{{ __('Para') }}</th>
                        <th class="text-end">{{ __('Monto') }}</th><th class="text-end">{{ __('Saldo') }}</th>
                        <th>{{ __('Estado') }}</th><th>{{ __('Creada') }}</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($tarjetas as $t)
                    <tr>
                        <td><a href="{{ route('tienda.admin.gift-card.show', $t) }}"><code>{{ $t->codigoOculto() }}</code></a></td>
                        <td>
                            @if($t->source === \App\Models\GiftCard::COMPRA)
                                {{ __('Compra') }} <small class="text-muted">({{ $t->purchaser?->name }})</small>
                            @else
                                {{ __('Emitida') }} <small class="text-muted">({{ $t->issuer?->name }})</small>
                            @endif
                        </td>
                        <td>{{ $t->recipient_name }}<br><small class="text-muted">{{ $t->recipient_email }}</small></td>
                        <td class="text-end">Q{{ number_format($t->initial_amount, 2) }}</td>
                        <td class="text-end">Q{{ number_format($t->balance, 2) }}</td>
                        <td><span class="badge bg-{{ $t->estadoColor() }}">{{ $t->estadoTexto() }}</span></td>
                        <td>{{ $t->created_at->format('d/m/Y H:i') }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            {{ $tarjetas->links() }}
        @endif
    </x-appshell::card>
@stop
