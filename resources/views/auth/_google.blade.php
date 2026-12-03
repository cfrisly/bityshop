{{--
    Estilos y piezas de las pantallas "Inicia sesión" y "Crea tu cuenta":
    botones grandes (Google / tu correo) como en la referencia de diseño.
--}}
@once
<style>
    .acceso { max-width: 460px; margin: 0 auto; padding: 28px 0 40px; }
    .acceso-titulo { font-size: 1.75rem; font-weight: 400; line-height: 1.3; text-align: center; color: #4b4b55; margin: 0 0 28px; }
    .acceso-titulo strong { font-weight: 800; }
    .acceso-opcion { display: flex; align-items: center; gap: 18px; width: 100%; padding: 20px 26px; margin-bottom: 16px;
        background: #fff; border: 1px solid #e4e4ea; border-radius: 16px; box-shadow: 0 2px 8px rgba(20, 20, 40, .05);
        color: #4b4b55; font-size: 1.15rem; font-weight: 700; text-align: left; text-decoration: none; cursor: pointer;
        transition: box-shadow .15s, border-color .15s, transform .15s; }
    .acceso-opcion:hover, .acceso-opcion:focus-visible { color: #2b2b35; border-color: #cfd0da; box-shadow: 0 6px 18px rgba(20, 20, 40, .09); transform: translateY(-1px); outline: none; }
    .acceso-opcion[aria-expanded="true"] { border-color: #12808c; box-shadow: 0 0 0 3px rgba(18, 128, 140, .12); }
    .acceso-opcion .acceso-icono { flex: 0 0 34px; display: flex; align-items: center; justify-content: center; }
    .acceso-nota { display: block; font-size: .75rem; font-weight: 500; color: #a26b00; margin-top: 2px; }
    .acceso-form { background: #fff; border: 1px solid #e4e4ea; border-radius: 16px; padding: 22px 24px; margin: 0 0 4px; }
    .acceso-form .form-label { font-weight: 600; color: #4b4b55; margin-bottom: 4px; }
    .acceso-form .form-control { border-radius: 10px; padding: .6rem .8rem; }
    .acceso-enviar { width: 100%; border: 0; border-radius: 999px; padding: .75rem 1rem; font-weight: 800; background: #ffd43b; color: #292942; }
    .acceso-enviar:hover { background: #fcc419; }
    .acceso-separador { display: flex; align-items: center; gap: 12px; color: #8a8f98; font-size: .9rem; margin: 22px 0 16px; }
    .acceso-separador::before, .acceso-separador::after { content: ""; flex: 1; border-top: 1px solid #e4e4ea; }
    .acceso-pie { text-align: center; color: #6b7280; margin-top: 18px; }
    .acceso-pie a { font-weight: 700; color: #0b5f69; }
    @media (max-width: 480px) {
        .acceso { padding: 16px 0 28px; }
        .acceso-titulo { font-size: 1.45rem; margin-bottom: 20px; }
        .acceso-opcion { padding: 16px 18px; font-size: 1.02rem; gap: 14px; }
    }
</style>
@endonce

@php($googleListo = \App\Http\Controllers\Auth\GoogleLoginController::disponible())
{{-- Sin las claves de Google el botón no se muestra a los clientes; en desarrollo se ve con un aviso --}}
@if ($googleListo || app()->environment('local'))
    <a href="{{ route('login.google') }}" class="acceso-opcion">
        <span class="acceso-icono">
            <svg width="30" height="30" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>
        </span>
        <span>
            {{ $texto ?? __('Inicia sesión con Google') }}
            @unless ($googleListo)
                <span class="acceso-nota">{{ __('Solo en desarrollo: faltan las claves de Google en el .env') }}</span>
            @endunless
        </span>
    </a>
@endif
