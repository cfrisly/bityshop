@extends('appshell::layouts.private')

@section('title')
    {{ __('Dar un cupón a un cliente') }}
@stop

@section('content')
    <form method="POST" action="{{ route('tienda.admin.personal-coupon.store') }}" autocomplete="off" data-un-solo-envio>
        @csrf
        <x-appshell::card accent="success">
            <x-slot:title>{{ __('Dar un cupón a un cliente') }}</x-slot:title>

            <div class="alert alert-info">
                {{ __('Queda PENDIENTE DE AUTORIZACIÓN: otra persona autorizada (gerente, administrador o superusuario) lo tiene que autorizar. Al autorizarlo, el cliente recibe su código por correo y lo ve en Mi cuenta → Mis cupones. Sirve una vez y solo para ese cliente.') }}
            </div>

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label fw-bold" for="cliente">{{ __('Cliente') }}</label>
                    <input type="email" name="cliente" id="cliente" list="clientes-cupon" class="form-control @error('cliente') is-invalid @enderror" value="{{ old('cliente', request('cliente')) }}" required placeholder="{{ __('Escribe su nombre o correo') }}">
                    <datalist id="clientes-cupon">
                        @foreach($clientes as $u)
                            <option value="{{ $u->email }}">{{ $u->name }}</option>
                        @endforeach
                    </datalist>
                    @error('cliente') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold" for="tipo">{{ __('Beneficio') }}</label>
                    <select name="tipo" id="tipo" class="form-select @error('tipo') is-invalid @enderror" required>
                        @foreach(\App\Models\CuponPersonal::TIPOS as $valor => $texto)
                            <option value="{{ $valor }}" @selected(old('tipo', 'porcentaje') === $valor)>{{ __($texto) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3" id="campo-valor">
                    <label class="form-label fw-bold" for="valor">{{ __('Porcentaje o monto') }}</label>
                    <input type="number" step="0.01" min="0.01" name="valor" id="valor" class="form-control @error('valor') is-invalid @enderror" value="{{ old('valor', 10) }}">
                    @error('valor') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold" for="minimo">{{ __('Compra mínima (opcional)') }}</label>
                    <div class="input-group"><span class="input-group-text">Q</span><input type="number" step="0.01" min="0" name="minimo" id="minimo" class="form-control" value="{{ old('minimo') }}"></div>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold" for="dias">{{ __('Vence en (días)') }}</label>
                    <input type="number" min="1" max="365" name="dias" id="dias" class="form-control @error('dias') is-invalid @enderror" value="{{ old('dias', 30) }}" required>
                </div>
                <div class="col-12">
                    <label class="form-label fw-bold" for="motivo">{{ __('Motivo') }}</label>
                    <textarea name="motivo" id="motivo" rows="2" maxlength="500" class="form-control @error('motivo') is-invalid @enderror" required placeholder="{{ __('Ej. El pedido 6OBN… llegó tarde y el cliente no quedó contento') }}">{{ old('motivo') }}</textarea>
                    @error('motivo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                </div>
            </div>

            <x-slot:footer>
                <button type="submit" class="btn btn-success" data-enviando-texto="{{ __('Enviando…') }}">{{ __('Pedir autorización') }}</button>
                <a href="{{ route('tienda.admin.personal-coupon.index') }}" class="btn btn-link text-muted">{{ __('Cancelar') }}</a>
            </x-slot:footer>
        </x-appshell::card>
    </form>
    @include('admin._un-solo-envio')
    <script>
    (function () {
        var tipo = document.getElementById('tipo'), campo = document.getElementById('campo-valor');
        function ver() { campo.style.display = tipo.value === 'envio_gratis' ? 'none' : ''; }
        tipo.addEventListener('change', ver); ver();
    })();
    </script>
@stop
