@extends('appshell::layouts.private')

@section('title')
    {{ __('Editar cuenta bancaria') }}
@stop

@section('content')
    <form action="{{ route('tienda.admin.bank-account.update', $cuenta) }}" method="POST" autocomplete="off">
        @csrf
        @method('PUT')
        <x-appshell::card accent="success">
            <x-slot:title>{{ __('Editar cuenta bancaria') }}</x-slot:title>
            @include('admin.bank-account._form')
            <x-slot:footer>
                <button class="btn btn-success">{{ __('Guardar') }}</button>
                <a href="{{ route('tienda.admin.bank-account.index') }}" class="btn btn-link text-muted">{{ __('Cancelar') }}</a>
            </x-slot:footer>
        </x-appshell::card>
    </form>
@stop
