<div class="row g-3">
    @if (!$vendedor->exists)
        <div class="col-12"><h6 class="text-muted mb-0">{{ __('Su cuenta') }}</h6></div>
        <div class="col-md-6">
            <label class="form-label fw-bold" for="name">{{ __('Nombre de la persona') }}</label>
            <input class="form-control @error('name') is-invalid @enderror" id="name" name="name" maxlength="150" required value="{{ old('name') }}">
            @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="col-md-6">
            <label class="form-label fw-bold" for="email">{{ __('Correo') }}</label>
            <input class="form-control @error('email') is-invalid @enderror" id="email" name="email" type="email" maxlength="191" required value="{{ old('email') }}">
            @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            <div class="form-text">{{ __('Si el correo es nuevo, se crea su cuenta y le llega un correo para crear su contraseña. Si ya es cliente, esa misma cuenta pasa a ser también vendedor.') }}</div>
        </div>
    @else
        <div class="col-12">
            <span class="text-muted">{{ __('Cuenta') }}:</span>
            <strong>{{ $usuario?->name }}</strong> · {{ $usuario?->email }}
            @can('view users')
                @if ($usuario) <a href="{{ route('appshell.user.show', $usuario) }}" class="ms-2 small">{{ __('Ver usuario →') }}</a> @endif
            @endcan
        </div>
    @endif

    <div class="col-12"><h6 class="text-muted mb-0 mt-2">{{ __('Su negocio') }}</h6></div>
    <div class="col-md-6">
        <label class="form-label fw-bold" for="business_name">{{ __('Nombre del negocio') }}</label>
        <input class="form-control @error('business_name') is-invalid @enderror" id="business_name" name="business_name" maxlength="150" required
               value="{{ old('business_name', $vendedor->business_name) }}" placeholder="{{ __('Ej. Artesanías Doña Marta') }}">
        @error('business_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-3">
        <label class="form-label fw-bold" for="phone">{{ __('Teléfono') }}</label>
        <input class="form-control @error('phone') is-invalid @enderror" id="phone" name="phone" maxlength="30" inputmode="tel" value="{{ old('phone', $vendedor->phone) }}">
        @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-3">
        <label class="form-label fw-bold" for="tax_nr">{{ __('NIT') }}</label>
        <input class="form-control @error('tax_nr') is-invalid @enderror" id="tax_nr" name="tax_nr" maxlength="30" value="{{ old('tax_nr', $vendedor->tax_nr) }}">
        @error('tax_nr') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-12">
        <label class="form-label fw-bold" for="address">{{ __('Dirección (opcional)') }}</label>
        <input class="form-control" id="address" name="address" maxlength="255" value="{{ old('address', $vendedor->address) }}">
    </div>
    <div class="col-12">
        <label class="form-label fw-bold" for="notes">{{ __('Notas internas (opcional)') }}</label>
        <textarea class="form-control" id="notes" name="notes" maxlength="500" rows="2" placeholder="{{ __('Solo las ve el personal de la tienda') }}">{{ old('notes', $vendedor->notes) }}</textarea>
    </div>
    <div class="col-12">
        <div class="form-check form-switch">
            <input type="hidden" name="is_active" value="0">
            <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', $vendedor->is_active))>
            <label class="form-check-label" for="is_active">{{ __('Activo (puede vender)') }}</label>
        </div>
    </div>
</div>
