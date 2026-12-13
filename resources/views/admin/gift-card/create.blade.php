@extends('appshell::layouts.private')

@section('title')
    {{ __('Emitir tarjeta de regalo') }}
@stop

@section('content')
    <form method="POST" action="{{ route('tienda.admin.gift-card.store') }}" autocomplete="off" enctype="multipart/form-data" data-un-solo-envio>
        @csrf
        <x-appshell::card accent="success">
            <x-slot:title>{{ __('Emitir tarjeta de regalo') }}</x-slot:title>

            <div class="alert alert-info">
                {{ __('La tarjeta quedará PENDIENTE DE AUTORIZACIÓN y no se podrá usar hasta que se autorice. Si es para otra persona, puedes autorizarla tú confirmando tu contraseña. Si es para ti, la tiene que autorizar otra persona autorizada (gerente, administrador o superusuario).') }}
            </div>

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-bold" for="monto">{{ __('Monto') }} (Q)</label>
                    <input type="number" step="0.01" min="1" name="monto" id="monto" class="form-control @error('monto') is-invalid @enderror" value="{{ old('monto') }}" required>
                    @error('monto') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-bold" for="recipient_name">{{ __('Nombre de quien la recibe') }}</label>
                    <input type="text" name="recipient_name" id="recipient_name" class="form-control @error('recipient_name') is-invalid @enderror" value="{{ old('recipient_name') }}" required maxlength="100">
                    @error('recipient_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-bold" for="recipient_email">{{ __('Correo de quien la recibe') }}</label>
                    <input type="email" name="recipient_email" id="recipient_email" class="form-control @error('recipient_email') is-invalid @enderror" value="{{ old('recipient_email') }}" required maxlength="150" list="usuarios-tarjeta">
                    <datalist id="usuarios-tarjeta">
                        @foreach($usuarios as $u)
                            <option value="{{ $u->email }}">{{ $u->name }}</option>
                        @endforeach
                    </datalist>
                    <div class="form-text">{{ __('Elige un usuario registrado (escribe su nombre o correo) o escribe el correo de otra persona.') }}</div>
                    @error('recipient_email') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12">
                    <label class="form-label fw-bold" for="issue_reason">{{ __('Motivo de la emisión') }}</label>
                    <textarea name="issue_reason" id="issue_reason" rows="2" class="form-control @error('issue_reason') is-invalid @enderror" required maxlength="500" placeholder="{{ __('Ej. Compensación por pedido 8U9B… que llegó dañado') }}">{{ old('issue_reason') }}</textarea>
                    @error('issue_reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-12">
                    <label class="form-label fw-bold" for="message">{{ __('Mensaje para el cliente (opcional)') }}</label>
                    <textarea name="message" id="message" rows="2" class="form-control" maxlength="300">{{ old('message') }}</textarea>
                </div>

                {{-- A nombre de una empresa (opcional): su nombre y logo salen en la tarjeta y en el correo --}}
                <div class="col-12">
                    <div class="border rounded-3 p-3 bg-light">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch" name="de_empresa" value="1" id="de_empresa" @checked(old('de_empresa'))>
                            <label class="form-check-label fw-bold" for="de_empresa">🏢 {{ __('A nombre de una empresa') }}</label>
                        </div>
                        <div class="form-text mt-0 mb-2">{{ __('Opcional. El nombre y el logo de la empresa aparecen en la tarjeta y en el correo que recibe la persona.') }}</div>

                        <div id="datos-empresa" class="row g-3" @unless(old('de_empresa')) hidden @endunless>
                            @if($empresas->isNotEmpty())
                                <div class="col-md-6">
                                    <label class="form-label fw-bold" for="empresa_anterior">{{ __('Usar una empresa anterior') }}</label>
                                    <select name="empresa_anterior" id="empresa_anterior" class="form-select @error('empresa_anterior') is-invalid @enderror">
                                        <option value="">{{ __('— Nueva empresa —') }}</option>
                                        @foreach($empresas as $e)
                                            <option value="{{ $e->id }}" data-nombre="{{ $e->empresa_nombre }}" data-logo="{{ $e->urlLogoEmpresa() }}" @selected((string) old('empresa_anterior') === (string) $e->id)>
                                                {{ $e->empresa_nombre }}{{ $e->urlLogoEmpresa() ? '' : ' · ' . __('sin logo') }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('empresa_anterior') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                </div>
                            @endif
                            <div class="col-md-6">
                                <label class="form-label fw-bold" for="empresa_nombre">{{ __('Nombre de la empresa') }}</label>
                                <input type="text" name="empresa_nombre" id="empresa_nombre" maxlength="120" value="{{ old('empresa_nombre') }}"
                                       class="form-control @error('empresa_nombre') is-invalid @enderror" placeholder="{{ __('Ej. Distribuidora El Sol, S.A.') }}">
                                @error('empresa_nombre') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold" for="empresa_logo">{{ __('Logo de la empresa') }}</label>
                                <input type="file" name="empresa_logo" id="empresa_logo" accept="image/png,image/jpeg,image/webp"
                                       class="form-control @error('empresa_logo') is-invalid @enderror">
                                <div class="form-text">{{ __('PNG, JPG o WEBP de hasta 2 MB. Se ve mejor con fondo transparente o blanco.') }}</div>
                                @error('empresa_logo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6 d-flex align-items-center gap-3">
                                <div id="vista-logo" class="border rounded-3 bg-white d-flex align-items-center justify-content-center" style="width: 150px; height: 80px; overflow: hidden">
                                    <span class="small text-muted">{{ __('Vista previa') }}</span>
                                </div>
                                <div class="small text-muted" id="vista-logo-texto">{{ __('Sin logo: solo se mostrará el nombre.') }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <x-slot:footer>
                <button type="submit" class="btn btn-success" data-enviando-texto="{{ __('Emitiendo…') }}">{{ __('Emitir y enviar a autorización') }}</button>
                <a href="{{ route('tienda.admin.gift-card.index') }}" class="btn btn-link text-muted">{{ __('Cancelar') }}</a>
            </x-slot:footer>
        </x-appshell::card>
    </form>
    @include('admin._un-solo-envio')
    @php
        $textosLogo = ['vacio' => __('Vista previa'), 'sinLogo' => __('Sin logo: solo se mostrará el nombre.'), 'nuevo' => __('Logo nuevo'), 'anterior' => __('Logo de la empresa anterior')];
    @endphp

    <script>
    // Empresa: mostrar u ocultar sus datos, usar una anterior y ver el logo antes de enviar
    (function () {
        var activar = document.getElementById('de_empresa'), datos = document.getElementById('datos-empresa');
        var anterior = document.getElementById('empresa_anterior'), nombre = document.getElementById('empresa_nombre');
        var archivo = document.getElementById('empresa_logo'), vista = document.getElementById('vista-logo'), texto = document.getElementById('vista-logo-texto');
        var TEXTOS = @json($textosLogo);

        function mostrar(url, leyenda) {
            vista.replaceChildren();
            if (url) {
                var img = document.createElement('img');
                img.src = url; img.alt = ''; img.style.maxWidth = '100%'; img.style.maxHeight = '100%'; img.style.objectFit = 'contain';
                vista.appendChild(img);
            } else {
                var s = document.createElement('span'); s.className = 'small text-muted'; s.textContent = TEXTOS.vacio; vista.appendChild(s);
            }
            texto.textContent = leyenda;
        }
        function actualizar() {
            if (archivo.files && archivo.files[0]) { mostrar(URL.createObjectURL(archivo.files[0]), TEXTOS.nuevo); return; }
            var op = anterior && anterior.selectedOptions[0];
            if (op && op.value && op.dataset.logo) { mostrar(op.dataset.logo, TEXTOS.anterior); return; }
            mostrar(null, TEXTOS.sinLogo);
        }
        activar.addEventListener('change', function () {
            datos.hidden = !activar.checked;
            nombre.required = activar.checked;
        });
        nombre.required = activar.checked;
        if (anterior) {
            anterior.addEventListener('change', function () {
                var op = anterior.selectedOptions[0];
                if (op.value) { nombre.value = op.dataset.nombre; }
                actualizar();
            });
        }
        archivo.addEventListener('change', actualizar);
        actualizar();
    })();

    // Al elegir un usuario registrado se llena su nombre
    (function () {
        var correo = document.getElementById('recipient_email'), nombre = document.getElementById('recipient_name');
        correo.addEventListener('input', function () {
            var opcion = Array.prototype.find.call(document.querySelectorAll('#usuarios-tarjeta option'), function (o) { return o.value === correo.value; });
            if (opcion) { nombre.value = opcion.textContent.trim(); }
        });
    })();
    </script>
@stop
