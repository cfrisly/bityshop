@extends('layouts.app')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('product.index') }}">{{ __('Todos los productos') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Tarjetas de regalo') }}</li>
@stop

@section('content')
<div class="container py-2">
    <h1 class="fw-bold mb-1">🎁 {{ __('Tarjetas de regalo') }}</h1>
    <p class="text-muted mb-4">{{ __('Regala lo que quieran elegir: el saldo se usa en cualquier producto de la tienda.') }}</p>

    <div class="p-4 mb-4" style="background:#fff; border:1px solid #e3e6ea; border-radius:16px;">
        @include('tarjetas-regalo._comprar')
    </div>

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="p-4 h-100" style="background:#f4f5f7; border-radius:16px;">
                <h2 class="h5 fw-bold">{{ __('Consultar saldo') }}</h2>
                <form method="GET" action="{{ route('gift-cards.balance') }}" class="d-flex gap-2">
                    <input type="text" name="codigo" class="form-control" placeholder="BITY-XXXX-XXXX-XXXX" value="{{ session('saldo_codigo') }}" required maxlength="40">
                    <button class="btn btn-outline-secondary">{{ __('Consultar') }}</button>
                </form>
                @if(session('saldo_bloqueo'))
                    <div class="alert alert-warning mt-3 mb-0">{{ session('saldo_bloqueo') }}</div>
                @elseif(session()->has('saldo_resultado'))
                    @php $r = session('saldo_resultado'); @endphp
                    @if($r)
                        <div class="mt-3">
                            <div><code>{{ $r['codigo'] }}</code> <span class="badge bg-{{ $r['color'] }}">{{ $r['estado'] }}</span></div>
                            <div class="fs-4 fw-bold mt-1">{{ __('Saldo') }}: Q{{ number_format($r['saldo'], 2) }}</div>
                            @if($r['vence']) <div class="small text-muted">{{ __('Vence el :fecha.', ['fecha' => $r['vence']]) }}</div> @endif
                        </div>
                    @else
                        <div class="alert alert-warning mt-3 mb-0">{{ __('No encontramos una tarjeta de regalo con ese código.') }}</div>
                    @endif
                @endif
            </div>
        </div>
        <div class="col-lg-7">
            @auth
                <div class="p-4 h-100" style="background:#fff; border:1px solid #e3e6ea; border-radius:16px;">
                    <h2 class="h5 fw-bold">{{ __('Mis tarjetas de regalo') }}</h2>
                    @include('tarjetas-regalo._lista', ['tarjetas' => $misTarjetas])
                </div>
            @endauth
        </div>
    </div>
</div>
@endsection
