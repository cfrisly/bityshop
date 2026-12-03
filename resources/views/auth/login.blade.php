@extends('layouts.app')

@section('content')
@php($paraComprar = str_contains((string) session('url.intended'), '/checkout') || str_contains((string) session('url.intended'), '/cart'))
<div class="container">
    <div class="acceso">
        <h1 class="acceso-titulo">
            @if ($paraComprar)
                {{ __('Inicia sesión para realizar una') }} <strong>{{ __('compra') }}</strong>
            @else
                {{ __('Inicia sesión en') }} <strong>{{ config('app.name', 'BityShop') }}</strong>
            @endif
        </h1>

        <form method="POST" action="{{ route('login') }}" class="acceso-form" id="acceso-correo-form">
            @csrf
            <div class="mb-3">
                <label for="email" class="form-label">{{ __('E-Mail Address') }}</label>
                <input id="email" type="email" class="form-control{{ $errors->has('email') ? ' is-invalid' : '' }}" name="email" value="{{ old('email') }}" required autocomplete="email" autofocus>
                @if ($errors->has('email'))
                    <span class="invalid-feedback" role="alert"><strong>{{ $errors->first('email') }}</strong></span>
                @endif
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">{{ __('Password') }}</label>
                <input id="password" type="password" class="form-control{{ $errors->has('password') ? ' is-invalid' : '' }}" name="password" required autocomplete="current-password">
                @if ($errors->has('password'))
                    <span class="invalid-feedback" role="alert"><strong>{{ $errors->first('password') }}</strong></span>
                @endif
            </div>
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="remember" id="remember" {{ old('remember') ? 'checked' : '' }}>
                    <label class="form-check-label" for="remember">{{ __('Remember Me') }}</label>
                </div>
                <a class="small" href="{{ route('password.request') }}">{{ __('Forgot Your Password?') }}</a>
            </div>
            <button type="submit" class="acceso-enviar">{{ __('Login') }}</button>
        </form>

        @if (\App\Http\Controllers\Auth\GoogleLoginController::disponible() || \App\Http\Controllers\Auth\FacebookLoginController::disponible() || app()->environment('local'))
            <div class="acceso-separador"><span>{{ __('o continúa con') }}</span></div>
        @endif
        @include('auth._google', ['texto' => __('Inicia sesión con Google')])
        @include('auth._facebook', ['texto' => __('Inicia sesión con Facebook')])

        @if (Route::has('register'))
            <p class="acceso-pie">{{ __('¿No tienes cuenta?') }} <a href="{{ route('register') }}">{{ __('Crea tu cuenta') }}</a></p>
        @endif
    </div>
</div>

@endsection
