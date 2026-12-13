@extends('appshell::layouts.private')

@section('title')
    {{ __('Emitir tarjeta de regalo') }}
@stop

@section('content')
    <form method="POST" action="{{ route('tienda.admin.gift-card.store') }}" autocomplete="off" data-un-solo-envio>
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
            </div>

            <x-slot:footer>
                <button type="submit" class="btn btn-success" data-enviando-texto="{{ __('Emitiendo…') }}">{{ __('Emitir y enviar a autorización') }}</button>
                <a href="{{ route('tienda.admin.gift-card.index') }}" class="btn btn-link text-muted">{{ __('Cancelar') }}</a>
            </x-slot:footer>
        </x-appshell::card>
    </form>
    @include('admin._un-solo-envio')

    <script>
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
