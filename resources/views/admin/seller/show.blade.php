@extends('appshell::layouts.private')

@section('title')
    {{ __('Vendedor') }}: {{ $vendedor->business_name }}
@stop

@push('page-actions')
    <a href="{{ route('tienda.admin.seller.index', ['estado' => $vendedor->status]) }}" class="btn btn-sm btn-outline-secondary">&larr; {{ __('Volver') }}</a>
    @can('edit sellers')
        @if ($vendedor->aprobado())
            <a href="{{ route('tienda.admin.seller.edit', $vendedor) }}" class="btn btn-sm btn-outline-primary">{{ __('Editar') }}</a>
        @endif
    @endcan
@endpush

@section('content')
    @php
        $estados = [\App\Models\Seller::PENDIENTE => ['warning', __('En revisión')], \App\Models\Seller::APROBADO => ['success', __('Aprobado')], \App\Models\Seller::RECHAZADO => ['danger', __('Rechazada')], \App\Models\Seller::BAJA => ['dark', __('De baja')]];
        [$color, $texto] = $estados[$vendedor->status] ?? ['secondary', $vendedor->status];
    @endphp

    @if ($vendedor->user?->type?->isAdmin())
        <div class="alert alert-danger"><strong>{{ __('Conflicto de interés:') }}</strong> {{ __('esta cuenta es de un empleado de la tienda. Los empleados no pueden ser vendedores.') }}</div>
    @endif
    @foreach ($coincidencias as [$empleado, $enQue])
        <div class="alert alert-danger">
            <strong>{{ __('Posible empleado:') }}</strong>
            {{ __('coincide :que con el empleado :nombre (:correo). Los empleados no pueden ser vendedores; revisa antes de aprobar.', ['que' => $enQue, 'nombre' => $empleado->name, 'correo' => $empleado->email]) }}
        </div>
    @endforeach
    @unless ($vendedor->identidadCompleta())
        <div class="alert alert-warning">{{ __('Falta el documento de identidad, sus fotos o la declaración jurada. No se puede aprobar hasta que el cliente la envíe completa.') }}</div>
    @endunless

    <div class="row">
        <div class="col-lg-6">
            <x-appshell::card accent="secondary">
                <x-slot:title>{{ __('Negocio') }} <span class="badge bg-{{ $color }}">{{ $texto }}</span>
                    @if ($vendedor->aprobado() && !$vendedor->is_active) <span class="badge bg-secondary">{{ __('Pausado') }}</span> @endif
                </x-slot:title>
                <table class="table table-sm mb-0">
                    <tr><th class="w-40">{{ __('Nombre del negocio') }}</th><td>{{ $vendedor->business_name }}</td></tr>
                    <tr><th>{{ __('Qué vende') }}</th><td>{{ $vendedor->description ?: '—' }}</td></tr>
                    <tr><th>{{ __('Teléfono') }}</th><td>{{ $vendedor->phone ?: '—' }}</td></tr>
                    <tr><th>{{ __('NIT') }}</th><td>{{ $vendedor->tax_nr ?: '—' }}</td></tr>
                    <tr><th>{{ __('Dirección') }}</th><td>{{ $vendedor->address ?: '—' }}</td></tr>
                    <tr><th>{{ __('Cuenta') }}</th><td>
                        @if ($vendedor->user)
                            @can('view users')<a href="{{ route('appshell.user.show', $vendedor->user) }}">{{ $vendedor->user->name }}</a>@else{{ $vendedor->user->name }}@endcan
                            <div class="small text-muted">{{ $vendedor->user->email }} · {{ __('Cliente desde') }} {{ $vendedor->user->created_at?->format('d/m/Y') }}</div>
                        @else
                            <span class="text-muted">{{ __('cuenta eliminada') }}</span>
                        @endif
                    </td></tr>
                    @if ($vendedor->reviewed_at)
                        <tr><th>{{ __('Revisada') }}</th><td>{{ $vendedor->reviewed_at->format('d/m/Y H:i') }} · {{ $vendedor->revisor?->name }}</td></tr>
                    @endif
                    @if ($vendedor->rechazado())
                        <tr><th>{{ __('Motivo:') }}</th><td class="text-danger">{{ $vendedor->rejection_reason }}</td></tr>
                    @endif
                    @if ($vendedor->deBaja())
                        <tr><th>{{ __('Dado de baja') }}</th><td class="text-danger">{{ $vendedor->deactivated_at?->format('d/m/Y H:i') }} · {{ \App\User::find($vendedor->deactivated_by)?->name }}<div>{{ __('Motivo:') }} {{ $vendedor->deactivation_reason }}</div></td></tr>
                    @endif
                    @if ($vendedor->notes)
                        <tr><th>{{ __('Notas internas (opcional)') }}</th><td class="small" style="white-space: pre-line">{{ $vendedor->notes }}</td></tr>
                    @endif
                </table>
            </x-appshell::card>
        </div>

        <div class="col-lg-6">
            @can('view seller identity')
            <x-appshell::card accent="danger">
                <x-slot:title>🔒 {{ __('Identidad (confidencial)') }}</x-slot:title>
                <p class="small text-muted">{{ __('Datos para respaldo legal. Solo los ve el personal con el permiso «view seller identity». No los compartas salvo a las autoridades.') }}</p>
                <table class="table table-sm">
                    <tr><th class="w-40">{{ __('Nombre completo (como en el documento)') }}</th><td>{{ $vendedor->legal_name ?: '—' }}</td></tr>
                    <tr><th>{{ __('Documento') }}</th><td>{{ \App\Support\Identificacion::TIPOS[$vendedor->id_type] ?? '—' }}</td></tr>
                    <tr><th>{{ __('Número') }}</th><td class="fw-bold user-select-all">{{ \App\Support\Identificacion::formato($vendedor->id_type, $vendedor->id_number) ?: '—' }}</td></tr>
                    <tr><th>{{ __('País que lo emitió') }}</th><td>{{ $vendedor->id_country ?: '—' }}</td></tr>
                </table>
                <div class="row g-2">
                    @foreach (['frente' => $vendedor->id_front_path, 'reverso' => $vendedor->id_back_path] as $lado => $ruta)
                        <div class="col-6">
                            <div class="small fw-bold mb-1">{{ $lado === 'frente' ? __('Frente') : __('Reverso') }}</div>
                            @if ($ruta)
                                <a href="{{ route('tienda.admin.seller.document', [$vendedor, $lado]) }}" target="_blank" rel="noopener">
                                    <img src="{{ route('tienda.admin.seller.document', [$vendedor, $lado]) }}" alt="{{ __('Documento') }} {{ $lado }}" class="img-fluid border rounded" style="max-height: 220px">
                                </a>
                            @else
                                <div class="text-muted small border rounded p-3 text-center">{{ __('Sin foto') }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </x-appshell::card>
            @else
                <x-appshell::card accent="danger">
                    <x-slot:title>🔒 {{ __('Identidad (confidencial)') }}</x-slot:title>
                    <p class="mb-0">{{ $vendedor->documentoEnmascarado() }}</p>
                    <p class="small text-muted mb-0">{{ __('Para ver el documento completo y sus fotos necesitas el permiso «view seller identity».') }}</p>
                </x-appshell::card>
            @endcan

            <x-appshell::card>
                <x-slot:title>{{ __('Declaración jurada') }}</x-slot:title>
                @if ($vendedor->declaration_at)
                    <blockquote class="small border-start ps-2 mb-2">{{ $vendedor->declaration }}</blockquote>
                    <div class="small text-muted">{{ __('Aceptada el :fecha desde la IP :ip', ['fecha' => $vendedor->declaration_at->format('d/m/Y H:i'), 'ip' => $vendedor->declaration_ip]) }}</div>
                @else
                    <p class="text-muted mb-0">{{ __('No ha aceptado la declaración.') }}</p>
                @endif
            </x-appshell::card>
        </div>
    </div>

    @can('approve sellers')
        @if ($vendedor->pendiente())
            <x-appshell::card accent="warning">
                <x-slot:title>{{ __('Revisar solicitud') }}</x-slot:title>
                <div class="d-flex flex-wrap gap-3 align-items-start">
                    <form action="{{ route('tienda.admin.seller.approve', $vendedor) }}" method="POST"
                          onsubmit="return confirm(@js(__('¿Aprobar a «:negocio» como vendedor? Se le habilitará «Mi negocio» y le avisaremos por correo.', ['negocio' => $vendedor->business_name])));">
                        @csrf
                        <button class="btn btn-success" @disabled(!$vendedor->identidadCompleta() || $vendedor->user?->type?->isAdmin())>{{ __('Aprobar') }}</button>
                    </form>
                    <form action="{{ route('tienda.admin.seller.reject', $vendedor) }}" method="POST" class="flex-grow-1" style="max-width: 32rem">
                        @csrf
                        <textarea name="rejection_reason" class="form-control form-control-sm mb-1 @error('rejection_reason') is-invalid @enderror" rows="2" maxlength="500" required minlength="5"
                                  placeholder="{{ __('Motivo (se lo enviamos al cliente)') }}">{{ old('rejection_reason') }}</textarea>
                        @error('rejection_reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        <button class="btn btn-sm btn-outline-danger">{{ __('Rechazar solicitud') }}</button>
                    </form>
                </div>
            </x-appshell::card>
        @endif
    @endcan

    @can('deactivate sellers')
        @if ($vendedor->aprobado())
            <x-appshell::card accent="danger">
                <x-slot:title>{{ __('Dar de baja') }}</x-slot:title>
                <p class="small text-muted">{{ __('Deja de ser vendedor: se le quita la opción «Mi negocio» y se le avisa por correo. Sus datos e identidad se conservan como respaldo.') }}</p>
                <form action="{{ route('tienda.admin.seller.deactivate', $vendedor) }}" method="POST" style="max-width: 32rem"
                      onsubmit="return confirm(@js(__('¿Dar de baja a «:negocio» como vendedor?', ['negocio' => $vendedor->business_name])));">
                    @csrf
                    <textarea name="deactivation_reason" class="form-control form-control-sm mb-1 @error('deactivation_reason') is-invalid @enderror" rows="2" maxlength="500" required minlength="5"
                              placeholder="{{ __('Motivo (se lo enviamos al vendedor)') }}">{{ old('deactivation_reason') }}</textarea>
                    @error('deactivation_reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    <button class="btn btn-sm btn-danger">{{ __('Dar de baja') }}</button>
                </form>
            </x-appshell::card>
        @elseif ($vendedor->deBaja())
            <x-appshell::card>
                <x-slot:title>{{ __('Reactivar') }}</x-slot:title>
                <form action="{{ route('tienda.admin.seller.reactivate', $vendedor) }}" method="POST"
                      onsubmit="return confirm(@js(__('¿Reactivar a «:negocio» como vendedor?', ['negocio' => $vendedor->business_name])));">
                    @csrf
                    <button class="btn btn-sm btn-outline-success" @disabled($vendedor->user?->type?->isAdmin())>{{ __('Reactivar como vendedor') }}</button>
                </form>
            </x-appshell::card>
        @endif
    @endcan
@stop
