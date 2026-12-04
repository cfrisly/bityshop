@extends('appshell::layouts.private')

@section('title')
    {{ __('Editar vendedor') }}: {{ $vendedor->business_name }}
@stop

@section('content')
    <form action="{{ route('tienda.admin.seller.update', $vendedor) }}" method="POST" autocomplete="off">
        @csrf @method('PUT')
        <x-appshell::card accent="primary">
            <x-slot:title>{{ __('Editar vendedor') }}</x-slot:title>
            @include('admin.seller._form')
            <x-slot:footer>
                <button class="btn btn-primary">{{ __('Guardar') }}</button>
                <a href="{{ route('tienda.admin.seller.index') }}" class="btn btn-link text-muted">{{ __('Cancelar') }}</a>
            </x-slot:footer>
        </x-appshell::card>
    </form>
@stop
