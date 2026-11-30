@extends('appshell::layouts.private')

@section('title')
    {{ __('Correo (Gmail)') }}
@stop

@section('content')
<div class="row">
    <div class="col-lg-7">
        <x-appshell::card :accent="$conectado ? ($error ? 'warning' : 'success') : 'secondary'">
            <x-slot:title>{{ __('Cómo se envían los correos de la tienda') }}</x-slot:title>

            @if($error)
                <div class="alert alert-warning">⚠️ {{ $error }}</div>
            @endif

            <table class="table table-sm mb-3">
                <tr>
                    <th class="w-40">{{ __('Gmail con tokens (OAuth)') }}</th>
                    <td>
                        @if($conectado)
                            <span class="badge bg-success">{{ __('Conectado') }}</span>
                            <strong>{{ $cuenta }}</strong>
                            @if($desde)<small class="text-muted">· {{ __('desde el :fecha', ['fecha' => $desde]) }}</small>@endif
                        @elseif($configurado)
                            <span class="badge bg-secondary">{{ __('Sin conectar') }}</span>
                        @else
                            <span class="badge bg-light text-dark border">{{ __('Falta configurar') }}</span>
                        @endif
                    </td>
                </tr>
                <tr>
                    <th>{{ __('Respaldo: SMTP (contraseña de aplicación)') }}</th>
                    <td>
                        @if($smtp)
                            <span class="badge bg-info">{{ __('Configurado') }}</span>
                        @else
                            <span class="badge bg-light text-dark border">{{ __('No configurado') }}</span>
                        @endif
                    </td>
                </tr>
                <tr>
                    <th>{{ __('Se usa ahora') }}</th>
                    <td>
                        @if($mailer === 'google' && $conectado)
                            {{ __('Gmail con tokens; si Google falla, el SMTP') }}
                        @elseif($mailer === 'google' || $mailer === 'smtp')
                            {{ __('SMTP (contraseña de aplicación)') }}
                        @elseif($mailer === 'log')
                            {{ __('Ninguno: MAIL_MAILER=log solo guarda los correos en el registro') }}
                        @else
                            {{ $mailer }}
                        @endif
                    </td>
                </tr>
            </table>

            @if($conectado && !in_array($mailer, ['google'], true))
                <div class="alert alert-light border small">
                    {{ __('Para que la tienda use Gmail con tokens, MAIL_MAILER debe ser "smtp" en el .env (el SMTP queda de respaldo).') }}
                </div>
            @endif

            <div class="d-flex gap-2 flex-wrap">
                @if($configurado)
                    <form method="POST" action="{{ route('tienda.admin.google-mail.connect') }}">
                        @csrf
                        <button class="btn {{ $conectado ? 'btn-outline-primary' : 'btn-primary' }}">
                            {{ $conectado ? __('Volver a conectar') : __('Conectar con Google') }}
                        </button>
                    </form>
                @endif
                @if($conectado)
                    <form method="POST" action="{{ route('tienda.admin.google-mail.test') }}">
                        @csrf
                        <button class="btn btn-outline-success">✉️ {{ __('Enviarme un correo de prueba') }}</button>
                    </form>
                    <form method="POST" action="{{ route('tienda.admin.google-mail.disconnect') }}" onsubmit="return confirm(@js(__('¿Desconectar Gmail? Los correos se enviarán por el SMTP.')))">
                        @csrf
                        <button class="btn btn-outline-danger">{{ __('Desconectar') }}</button>
                    </form>
                @endif
            </div>
            @if($conectado)
                <p class="small text-muted mt-2 mb-0">{{ __('La prueba se envía a :correo.', ['correo' => $correoPrueba]) }}</p>
            @endif
        </x-appshell::card>

        <x-appshell::card accent="secondary">
            <x-slot:title>{{ __('¿Por qué con tokens?') }}</x-slot:title>
            <ul class="small mb-0">
                <li>{{ __('La tienda no guarda la contraseña de Gmail: Google le da un permiso que solo sirve para ENVIAR correos (no puede leerlos).') }}</li>
                <li>{{ __('El token de acceso dura una hora y se renueva solo; el permiso se puede quitar cuando quieras desde aquí o desde tu cuenta de Google.') }}</li>
                <li>{{ __('Si Google rechaza el token, los correos salen por el SMTP para que no se pierdan, y aquí aparece el aviso para volver a conectar.') }}</li>
            </ul>
        </x-appshell::card>
    </div>

    <div class="col-lg-5">
        <x-appshell::card accent="info">
            <x-slot:title>{{ __('Configurar en Google (una sola vez)') }}</x-slot:title>
            <ol class="small ps-3 mb-0">
                <li class="mb-2">{!! __('Entra a <a href=":url" target="_blank" rel="noopener">console.cloud.google.com</a> con la cuenta de Gmail de la tienda y crea un proyecto (ej. "Bity Shop").', ['url' => 'https://console.cloud.google.com/']) !!}</li>
                <li class="mb-2">{{ __('En «APIs y servicios → Biblioteca», busca «Gmail API» y pulsa «Habilitar».') }}</li>
                <li class="mb-2">{{ __('En «Google Auth Platform» (pantalla de consentimiento): tipo «Externo», nombre de la app y tu correo. En «Público», pulsa «Publicar app» (si se queda «En prueba», Google borra el permiso cada 7 días).') }}</li>
                <li class="mb-2">
                    {{ __('En «Clientes», crea un cliente de tipo «Aplicación web» y en «URI de redireccionamiento autorizados» pega exactamente:') }}
                    <div class="input-group input-group-sm mt-1">
                        <input type="text" class="form-control font-monospace" value="{{ $urlRegreso }}" readonly id="url-regreso">
                        <button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('url-regreso').value); this.textContent=@js(__('Copiado'))">{{ __('Copiar') }}</button>
                    </div>
                    <div class="mt-2">{{ __('Para «Iniciar sesión con Google» en la tienda, agrega también esta (el mismo cliente sirve para las dos cosas):') }}</div>
                    <div class="input-group input-group-sm mt-1">
                        <input type="text" class="form-control font-monospace" value="{{ \App\Http\Controllers\Auth\GoogleLoginController::urlRegreso() }}" readonly id="url-regreso-login">
                        <button type="button" class="btn btn-outline-secondary" onclick="navigator.clipboard.writeText(document.getElementById('url-regreso-login').value); this.textContent=@js(__('Copiado'))">{{ __('Copiar') }}</button>
                    </div>
                </li>
                <li class="mb-2">
                    {{ __('Copia el ID y el secreto del cliente en el .env del servidor y luego ejecuta php artisan config:clear:') }}
                    <pre class="bg-light border rounded p-2 mt-1 mb-0 small">GOOGLE_MAIL_CLIENT_ID=...
GOOGLE_MAIL_CLIENT_SECRET=...</pre>
                </li>
                <li>{{ __('Vuelve aquí y pulsa «Conectar con Google». Como la app no está verificada, Google mostrará un aviso: entra en «Configuración avanzada → Ir a Bity Shop» (es tu propia app) y acepta el permiso de enviar correos.') }}</li>
            </ol>
        </x-appshell::card>
    </div>
</div>
@stop
