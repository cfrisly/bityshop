@extends('appshell::layouts.private')

@section('title')
    {{ __('Nuevo banner') }}
@stop

@section('content')
    <form action="{{ route('tienda.admin.banner.store') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <x-appshell::card accent="success">
            <x-slot:title>{{ __('Nuevo banner') }}</x-slot:title>
            @include('admin.banner._form')
            <x-slot:footer>
                <button class="btn btn-success">{{ __('Guardar') }}</button>
                <a href="{{ route('tienda.admin.banner.index') }}" class="btn btn-link text-muted">{{ __('Cancelar') }}</a>
            </x-slot:footer>
        </x-appshell::card>
    </form>
@stop
