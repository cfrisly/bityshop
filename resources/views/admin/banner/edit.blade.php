@extends('appshell::layouts.private')

@section('title')
    {{ __('Editar banner') }}
@stop

@section('content')
    <form action="{{ route('tienda.admin.banner.update', $banner) }}" method="POST" enctype="multipart/form-data">
        @csrf @method('PUT')
        <x-appshell::card accent="primary">
            <x-slot:title>{{ __('Editar banner') }}: {{ $banner->titulo }}</x-slot:title>
            @include('admin.banner._form')
            <x-slot:footer>
                <button class="btn btn-primary">{{ __('Guardar') }}</button>
                <a href="{{ route('tienda.admin.banner.index') }}" class="btn btn-link text-muted">{{ __('Cancelar') }}</a>
            </x-slot:footer>
        </x-appshell::card>
    </form>
@stop
