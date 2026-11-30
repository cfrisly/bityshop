@extends('layouts.app')

@section('content')
@php($abrirCorreo = $errors->any() || old('email'))
<div class="container">
    <div class="acceso">
        <h1 class="acceso-titulo">{{ __('Crea tu cuenta en') }} <strong>{{ config('app.name', 'BityShop') }}</strong></h1>

        @include('auth._google', ['texto' => __('Regístrate con Google')])
        @include('auth._facebook', ['texto' => __('Regístrate con Facebook')])

        <button type="button" class="acceso-opcion" id="acceso-correo" aria-expanded="{{ $abrirCorreo ? 'true' : 'false' }}" aria-controls="acceso-correo-form">
            <span class="acceso-icono">
                <svg width="26" height="26" viewBox="0 0 24 24" aria-hidden="true"><path fill="#4b4b55" d="M2 6.5A2.5 2.5 0 0 1 4.5 4h15A2.5 2.5 0 0 1 22 6.5v.3l-10 6.2L2 6.8z"/><path fill="#4b4b55" d="M2 9.1V17.5A2.5 2.5 0 0 0 4.5 20h15a2.5 2.5 0 0 0 2.5-2.5V9.1l-9.5 5.9a1 1 0 0 1-1 0z"/></svg>
            </span>
            <span>{{ __('Regístrate con tu correo') }}</span>
        </button>

        <form method="POST" action="{{ route('register') }}" class="acceso-form" id="acceso-correo-form" @unless($abrirCorreo) hidden @endunless>
            @csrf
            <div class="mb-3">
                <label for="name" class="form-label">{{ __('Name') }}</label>
                <input id="name" type="text" class="form-control{{ $errors->has('name') ? ' is-invalid' : '' }}" name="name" value="{{ old('name') }}" required autocomplete="name">
                @if ($errors->has('name'))
                    <span class="invalid-feedback" role="alert"><strong>{{ $errors->first('name') }}</strong></span>
                @endif
            </div>
            <div class="mb-3">
                <label for="email" class="form-label">{{ __('E-Mail Address') }}</label>
                <input id="email" type="email" class="form-control{{ $errors->has('email') ? ' is-invalid' : '' }}" name="email" value="{{ old('email') }}" required autocomplete="email">
                @if ($errors->has('email'))
                    <span class="invalid-feedback" role="alert"><strong>{{ $errors->first('email') }}</strong></span>
                @endif
            </div>
            <div class="mb-3">
                <label for="password" class="form-label">{{ __('Password') }}</label>
                <input id="password" type="password" class="form-control{{ $errors->has('password') ? ' is-invalid' : '' }}" name="password" required autocomplete="new-password">
                @if ($errors->has('password'))
                    <span class="invalid-feedback" role="alert"><strong>{{ $errors->first('password') }}</strong></span>
                @endif
            </div>
            <div class="mb-3">
                <label for="password-confirm" class="form-label">{{ __('Confirm Password') }}</label>
                <input id="password-confirm" type="password" class="form-control" name="password_confirmation" required autocomplete="new-password">
            </div>
            <button type="submit" class="acceso-enviar">{{ __('Register') }}</button>
        </form>

        <p class="acceso-pie">{{ __('¿Ya tienes cuenta?') }} <a href="{{ route('login') }}">{{ __('Inicia sesión') }}</a></p>
    </div>
</div>

<script>
(function () {
    var boton = document.getElementById('acceso-correo'), form = document.getElementById('acceso-correo-form');
    boton.addEventListener('click', function () {
        var abrir = form.hidden;
        form.hidden = !abrir;
        boton.setAttribute('aria-expanded', abrir ? 'true' : 'false');
        if (abrir) document.getElementById('name').focus();
    });
})();
</script>
@endsection
