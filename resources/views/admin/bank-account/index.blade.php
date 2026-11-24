@extends('appshell::layouts.private')

@section('title')
    {{ __('Cuentas bancarias') }}
@stop

@push('page-actions')
    @can('create bank accounts')
        <a href="{{ route('tienda.admin.bank-account.create') }}" class="btn btn-sm btn-outline-success">{{ __('+ Nueva cuenta') }}</a>
    @endcan
@endpush

@section('content')
    @unless(\App\Models\BankAccount::hayActivas())
        <div class="alert alert-warning">
            <strong>{{ __('No hay ninguna cuenta visible.') }}</strong>
            {{ __('Los clientes que pagan por transferencia ven :numero y el aviso de que todavía no transfieran. Edita una cuenta y activa "Visible para los clientes".', ['numero' => \App\Models\BankAccount::NUMERO_POR_CONFIRMAR]) }}
        </div>
    @endunless

    <div class="alert alert-info small">
        {{ __('Estas cuentas se muestran al cliente cuando paga por transferencia o depósito: en la página de gracias, en el correo del pedido y en Mi cuenta → Mis pedidos. Solo se muestran las activas.') }}
        <br><strong>{{ __('Solo los roles con permiso "bank accounts" (por defecto Superusuario, Admin y Gerente) pueden ver y cambiar esta página.') }}</strong>
        {{ __('Cada cambio se avisa por correo a los demás autorizados.') }}
    </div>

    @foreach(\App\Models\BankAccount::MONEDAS as $moneda => $nombreMoneda)
        @php $lista = $cuentas->where('currency', $moneda); @endphp
        <x-appshell::card accent="secondary">
            <x-slot:title>{{ __('Cuentas en :moneda', ['moneda' => __($nombreMoneda)]) }}</x-slot:title>
            @if($lista->isEmpty())
                <p class="text-muted mb-0">{{ __('No hay cuentas en esta moneda.') }}</p>
            @else
                <div class="table-responsive"><table class="table table-hover align-middle mb-0">
                    <thead><tr><th>{{ __('Banco') }}</th><th>{{ __('Tipo') }}</th><th>{{ __('Número') }}</th><th>{{ __('A nombre de') }}</th><th>{{ __('Estado') }}</th><th>{{ __('Último cambio') }}</th><th></th></tr></thead>
                    <tbody>
                    @foreach($lista as $c)
                        <tr>
                            <td><strong>{{ $c->bank_name }}</strong>@if($c->notes)<div class="small text-muted">{{ $c->notes }}</div>@endif</td>
                            <td>{{ $c->tipoTexto() }}</td>
                            <td class="fw-bold user-select-all text-nowrap">{{ $c->number }}</td>
                            <td>{{ $c->holder }}</td>
                            <td>
                                @if($c->is_active)<span class="badge bg-success">{{ __('Visible al cliente') }}</span>
                                @else<span class="badge bg-secondary">{{ __('Oculta') }}</span>@endif
                            </td>
                            <td class="small text-muted">{{ $c->updated_at?->format('d/m/Y H:i') }}@if($c->editor) · {{ $c->editor->name }}@endif</td>
                            <td class="text-end text-nowrap">
                                @can('edit bank accounts')
                                    <a href="{{ route('tienda.admin.bank-account.edit', $c) }}" class="btn btn-sm btn-outline-primary">{{ __('Editar') }}</a>
                                @endcan
                                @can('delete bank accounts')
                                    <form action="{{ route('tienda.admin.bank-account.destroy', $c) }}" method="POST" class="d-inline" onsubmit="return confirm(@js(__('¿Eliminar esta cuenta? Los clientes dejarán de verla.')));">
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
