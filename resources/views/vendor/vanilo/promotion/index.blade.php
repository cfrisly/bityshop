{{-- Copia de vanilo::promotion.index sin las promociones internas de los cupones personales.
     Original: vendor/vanilo/admin/src/resources/views/promotion/index.blade.php --}}
@extends('appshell::layouts.private')

@section('title')
    {{ __('Promotions') }}
@stop

@push('page-actions')
    <x-appshell::create-action model-name="promotion" route="vanilo.admin.promotion.create"/>
@endpush

@section('content')
    <x-appshell::card accent="secondary">
        <x-slot:title>@yield('title')</x-slot:title>

        @if (($ocultas ?? 0) > 0)
            <p class="small text-muted mb-3" id="aviso-cupones-personales">
                {{ trans_choice('{1} El cupón personal de un cliente no se muestra aquí.|[2,*] Los :n cupones personales de clientes no se muestran aquí.', $ocultas, ['n' => $ocultas]) }}
                @can('list personal coupons')
                    <a href="{{ route('tienda.admin.personal-coupon.index') }}">{{ __('Verlos en Cupones personales') }} →</a>
                @endcan
            </p>
        @endif

        {!! widget('vanilo::promotion.table')->render($promotions) !!}
    </x-appshell::card>

    @if($promotions->hasPages())
        <hr>
        <nav>
            {{ $promotions->withQueryString()->links() }}
        </nav>
    @endif
@stop
