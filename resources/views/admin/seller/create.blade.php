@extends('appshell::layouts.private')

@section('title')
    {{ __('Dar de alta vendedor') }}
@stop

@section('content')
    <form action="{{ route('tienda.admin.seller.store') }}" method="POST" autocomplete="off">
        @csrf
        <x-appshell::card accent="success">
            <x-slot:title>{{ __('Dar de alta vendedor') }}</x-slot:title>
            @include('admin.seller._form')
            <x-slot:footer>
                <button class="btn btn-success">{{ __('Dar de alta') }}</button>
                <a href="{{ route('tienda.admin.seller.index') }}" class="btn btn-link text-muted">{{ __('Cancelar') }}</a>
            </x-slot:footer>
        </x-appshell::card>
    </form>
@stop
