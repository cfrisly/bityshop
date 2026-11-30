{{-- Botón "Inicia sesión con Facebook" (los estilos están en auth/_google) --}}
@php($facebookListo = \App\Http\Controllers\Auth\FacebookLoginController::disponible())
@if ($facebookListo || app()->environment('local'))
    <a href="{{ route('login.facebook') }}" class="acceso-opcion">
        <span class="acceso-icono">
            <svg width="30" height="30" viewBox="0 0 48 48" aria-hidden="true"><circle cx="24" cy="24" r="22" fill="#1877F2"/><path fill="#fff" d="M26.6 46V30.2h5.3l.8-6.2h-6.1v-4c0-1.8.5-3 3.1-3h3.3v-5.5c-.6-.1-2.5-.2-4.7-.2-4.7 0-7.9 2.9-7.9 8.1V24h-5.3v6.2h5.3V46z"/></svg>
        </span>
        <span>
            {{ $texto ?? __('Inicia sesión con Facebook') }}
            @unless ($facebookListo)
                <span class="acceso-nota">{{ __('Solo en desarrollo: faltan las claves de Facebook en el .env') }}</span>
            @endunless
        </span>
    </a>
@endif
