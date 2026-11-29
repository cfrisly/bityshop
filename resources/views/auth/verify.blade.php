@extends('layouts.app')

@section('content')
<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-lg-7 col-md-9">
            <div class="text-center p-4 p-md-5" style="background:#fff; border:1px solid #e3e6ea; border-radius:16px;">
                <div style="width:72px; height:72px; border-radius:50%; background:#fff4d6; color:#a26b00; display:flex; align-items:center; justify-content:center; margin:0 auto 18px;">
                    <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                </div>

                <h1 class="h3 fw-bold mb-2">{{ __('Aún no has verificado tu correo') }}</h1>
                <p class="fw-semibold mb-3">{{ __('Para continuar debes verificarlo.') }}</p>

                @if (session('resent'))
                    <div class="alert alert-success" role="alert">{{ __('Te enviamos un nuevo enlace de verificación.') }}</div>
                @endif

                <p class="mb-1">{{ __('Te enviamos un enlace de verificación a') }}</p>
                <p class="fw-bold fs-5 mb-3" style="color:#0b5f69;">{{ Auth::user()->email }}</p>
                <p class="text-muted">{{ __('Abre el correo y haz clic en «Verificar mi correo». Puedes abrirlo en este u otro dispositivo: en cuanto se verifique, esta página pasará sola a tu cuenta para completar tus datos.') }}</p>

                <p class="small mb-4" id="estado-verificacion" style="color:#6b7280;" aria-live="polite">
                    <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                    {{ __('Esperando la verificación…') }}
                </p>

                <p class="text-muted small mb-2">{{ __('¿No te llegó? Revisa la carpeta de spam o promociones, o envíalo otra vez.') }}</p>
                <form method="POST" action="{{ route('verification.resend') }}" class="mb-3">
                    @csrf
                    <button type="submit" class="btn btn-lg px-4 fw-bold" style="background:#ffd43b; color:#292942; border-radius:999px;">
                        {{ __('Enviar correo de verificación') }}
                    </button>
                </form>

                <p class="small mb-1">{{ __('Mientras tanto puedes seguir viendo la tienda.') }}
                    <a href="{{ route('product.index') }}">{{ __('Seguir comprando como invitado') }}</a>
                </p>
                <p class="small text-muted mb-0">{{ __('¿Correo equivocado?') }}
                    <a href="{{ route('logout') }}" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">{{ __('Cierra sesión y regístrate de nuevo.') }}</a>
                </p>
            </div>
        </div>
    </div>
</div>

<script>
// Pregunta cada pocos segundos si ya se verificó (por ejemplo, desde el celular)
// y entonces pasa sola a Mi cuenta. También revisa al volver a esta pestaña.
(function () {
    var url = @json(route('verification.status', [], false));
    var espera = 5000, revisando = false, temporizador = null;

    function revisar() {
        if (revisando) return;
        revisando = true;
        fetch(url, {headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin', cache: 'no-store'})
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) {
                if (d && d.verificado) {
                    var estado = document.getElementById('estado-verificacion');
                    estado.style.color = '#15803d';
                    estado.textContent = @json(__('¡Correo verificado! Llevándote a tu cuenta…'));
                    window.location.href = d.ir;
                    return;
                }
                espera = Math.min(espera + 1000, 15000);
                programar();
            })
            .catch(function () { espera = 15000; programar(); })
            .finally(function () { revisando = false; });
    }

    function programar() {
        clearTimeout(temporizador);
        if (!document.hidden) temporizador = setTimeout(revisar, espera);
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) { espera = 5000; revisar(); } else { clearTimeout(temporizador); }
    });
    programar();
})();
</script>
@endsection
