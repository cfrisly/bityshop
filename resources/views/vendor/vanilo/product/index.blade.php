{{-- Copia de vanilo::product.index con buscador visible (nombre o código).
     Original: vendor/vanilo/admin/src/resources/views/product/index.blade.php --}}
@extends('appshell::layouts.private')

@section('title')
    {{ __('Products') }}
@stop

@push('page-actions')
    @can('create products')
        <div class="btn-group" role="group">
            <a href="{{ route('vanilo.admin.product.create') }}" class="btn btn-sm btn-outline-success">
                {!! icon('+') !!}
                {{ __('New Product') }}
            </a>
            <button type="button" class="btn btn-sm btn-outline-success dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false"></button>
            <div class="dropdown-menu">
                <a href="{{ route('vanilo.admin.product.create') }}" class="dropdown-item">
                    {{ __('New Product') }}
                </a>
                <a href="{{ route('vanilo.admin.master_product.create') }}" class="dropdown-item">
                    {{ __('New Master Product') }}
                </a>
            </div>
        </div>
    @endcan
@endpush

@section('content')
    @php
        $buscar = $buscar ?? '';
        // Al buscar se conservan el estado y el orden elegidos en «Filtros»
        $conservar = array_filter(request()->only(['state', 'order_by', 'channels']), fn ($v) => $v !== null && $v !== '' && $v !== []);
    @endphp

    <x-appshell::card accent="secondary">
        <x-slot:title>@yield('title')</x-slot:title>
        <x-slot:actions>{!! $filters->render() !!}</x-slot:actions>

        <form method="GET" action="{{ route('vanilo.admin.product.index') }}" class="buscar-productos mb-3" role="search">
            @foreach ($conservar as $campo => $valor)
                @foreach ((array) $valor as $v)
                    <input type="hidden" name="{{ $campo }}{{ is_array($valor) ? '[]' : '' }}" value="{{ $v }}">
                @endforeach
            @endforeach
            <label for="buscar-producto" class="visually-hidden">{{ __('Buscar producto') }}</label>
            <div class="input-group">
                <span class="input-group-text bg-white" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                </span>
                <input type="search" id="buscar-producto" name="buscar" value="{{ $buscar }}" maxlength="100" autocomplete="off"
                       class="form-control" placeholder="{{ __('Buscar por nombre o código del producto…') }}" @if($buscar === '') autofocus @endif>
                @if ($buscar !== '')
                    <a href="{{ route('vanilo.admin.product.index', $conservar) }}" class="btn btn-outline-secondary" title="{{ __('Quitar búsqueda') }}">✕</a>
                @endif
                <button type="submit" class="btn btn-primary">{{ __('Buscar') }}</button>
            </div>
        </form>

        @if ($buscar !== '')
            <p class="small mb-2" id="resultado-busqueda">
                <strong>{{ $products->total() === 1 ? __(':n producto', ['n' => 1]) : __(':n productos', ['n' => $products->total()]) }}</strong>
                {{ __('con «:texto»', ['texto' => $buscar]) }}
            </p>
        @endif

        @if ($products->total() === 0)
            <div class="text-center text-muted py-5">
                @if ($buscar !== '')
                    {{ __('No hay productos con «:texto». Revisa cómo está escrito o busca por otra palabra del nombre o del código.', ['texto' => $buscar]) }}
                @else
                    {{ __('Todavía no hay productos.') }}
                @endif
            </div>
        @else
            {!! widget('vanilo::product.table')->render($products) !!}
        @endif
    </x-appshell::card>

    @if($products->hasPages())
        <hr>
        <nav>
            {{ $products->withQueryString()->links() }}
        </nav>
    @endif
@stop
