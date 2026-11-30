@extends('layouts.app')

@section('content')
@php($paraComprar = str_contains((string) session('url.intended'), '/checkout') || str_contains((string) session('url.intended'), '/cart'))
@php($abrirCorreo = $errors->any() || old('email'))
<div class="container">
    <div class="acceso">
        <h1 class="acceso-titulo">
            @if ($paraComprar)
                {{ __('Inicia sesión para realizar una') }} <strong>{{ __('compra') }}</strong>
            @else
                {{ __('Inicia sesión en') }} <strong>{{ config('app.name', 'BityShop') }}</strong>
            @endif
        </h1>

        @include('auth._google', ['texto' => __('Inicia sesión con Google')])
        @include('auth._facebook', ['texto' => __('Inicia sesión con Facebook')])

        <button type="button" class="acceso-opcion" id="acceso-correo" aria-expanded="{{ $abrirCorreo ? 'true' : 'false' }}" aria-controls="acceso-correo-form">
            <span class="acceso-icono">
                <svg width="26" height="26" viewBox="0 0 24 24" aria-hidden="true"><path fill="#4b4b55" d="M2 6.5A2.5 2.5 0 0 1 4.5 4h15A2.5 2.5 0 0 1 22 6.5v.3l-10 6.2L2 6.8z"/><path fill="#4b4b55" d="M2 9.1V17.5A2.5 2.5 0 0 0 4.5 20h15a2.5 2.5 0 0 0 2.5-2.5V9.1l-9.5 5.9a1 1 0 0 1-1 0z"/></svg>
            </span>
            <span>{{ __('Inicia sesión con tu correo') }}</span>
        </button>

        <form method="POST" action="{{ route('login') }}" class="acceso-form" id="acceso-correo-form" @unless($abrirCorreo) hidden @endunless>
            @csrf
            <div class="mb-3">
                <label for="email" class="form-label">{{ __('E-Mail Address') }}</label>
                <input id="email" type="email" class="form-control{{ $errors->has('email') ? ' is-invalid' : '' }}" name="email" value="{{ old('email') }}" required autocomplete="email">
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

        @if (Route::has('register'))
            <p class="acceso-pie">{{ __('¿No tienes cuenta?') }} <a href="{{ route('register') }}">{{ __('Crea tu cuenta') }}</a></p>
        @endif
    </div>
</div>

<script>
(function () {
    var boton = document.getElementById('acceso-correo'), form = document.getElementById('acceso-correo-form');
    boton.addEventListener('click', function () {
        var abrir = form.hidden;
        form.hidden = !abrir;
        boton.setAttribute('aria-expanded', abrir ? 'true' : 'false');
        if (abrir) document.getElementById('email').focus();
    });
})();
</script>
@endsection
