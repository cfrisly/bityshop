@extends('layouts.app')

@section('categories-menu')
    <nav class="navbar navbar-expand-lg navbar-light rounded-3 px-2 mb-2" style="background:#e3f4f5;">
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#categoriesMenu" aria-controls="categoriesMenu" aria-expanded="false" aria-label="{{ __('Toggle navigation') }}">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="categoriesMenu">
            <ul class="navbar-nav">
            @foreach(\App\Support\MenuCategorias::arbol() as $taxonomy)
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button"
                       data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        {{ $taxonomy->name }}
                    </a>
                    <div class="dropdown-menu" aria-labelledby="navbarDropdown">
                        @include('product.index._category_level', ['taxons' => $taxonomy->raices])
                    </div>
                </li>
            @endforeach
            </ul>
        </div>
    </nav>
@stop

@section('breadcrumbs')
    @if (!empty($portada))
        <li class="breadcrumb-item">
            <a href="{{ route('product.index') }}" class="migas-actual" aria-current="page">
                {{ __('Todos los productos') }}
                <span class="migas-total">{{ count($products) }}</span>
            </a>
            <span class="migas-lema">{{ __('Explora todo el catálogo') }}</span>
        </li>
    @else
        <li class="breadcrumb-item"><a href="{{ route('product.index') }}">{{ __('Todos los productos') }}</a></li>
    @endif
    @isset($heading)<li class="breadcrumb-item active">{{ $heading }}</li>@endisset
    @if($taxon)
        @include('product._breadcrumbs')
    @endif
@stop

@section('content')
    <div class="container">
        {{-- Página de inicio: carrusel de banners y de categorías, debajo del menú de categorías --}}
        @if (!empty($portada))
            @include('product.index._portada')
        @endif
        @if($taxon && $taxon->hasImage())
            <div style="background-image: url('{{ $taxon->getImageUrl('header') }}'); height: 150px;"
                 class="mb-2">
                <h1 class="p-3 text-light" style="text-shadow: #333 0 0 11px">{{ $taxon->name }}</h1>
            </div>
        @endif
        <div class="row">

            <div class="col-md-3">
                @include('product.index._filters', ['properties' => $properties, 'filters' => $filters])
            </div>

            <div class="col-md-9">
                @if($taxon && $products->isEmpty() && $taxon->children->count())
                    <div class="card card-default mb-4">
                        <div class="card-header">{{ $taxon->name }} {{ __('Subcategories') }}</div>

                        <div class="card-body">
                            <div class="row">
                            @foreach($taxon->children as $child)
                                <div class="col-12 col-sm-6 col-md-4 mb-4">
                                    @include('product.index._category', ['taxon' => $child])
                                </div>
                            @endforeach
                            </div>
                        </div>
                    </div>
                @endif

                @if($products->isEmpty() && isset($heading))
                    <h1 class="h3 fw-bold mb-3">{{ $heading }}</h1>
                    <div class="alert alert-info">
                        {{ $emptyMessage }}
                        @if(!empty($suggestion))
                            <div class="mt-2 fs-5">{{ __('¿Quisiste decir') }}
                                <a href="{{ route('product.search', ['q' => $suggestion]) }}" class="fw-bold">{{ $suggestion }}</a>?
                            </div>
                        @endif
                    </div>
                    <a href="{{ route('product.index') }}" class="btn btn-outline-secondary btn-sm">{{ __('Ver todos los productos') }}</a>
                    <a href="{{ route('product.ofertas') }}" class="btn btn-outline-secondary btn-sm">{{ __('Ver ofertas') }}</a>
                @endif

                @if(!$products->isEmpty())
                <div class="card card-default">
                    <div class="card-header">{{ $heading ?? ($taxon ? __('Productos en :categoria', ['categoria' => $taxon->name]) : __('Todos los productos')) }}</div>

                    <div class="card-body">
                        @include('product._grid', ['products' => $products])
                        
                    </div>
                </div>
                @endif
            </div>
        </div>
    </div>
@endsection
