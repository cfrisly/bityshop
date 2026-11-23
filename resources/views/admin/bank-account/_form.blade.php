<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label fw-bold" for="bank_name">{{ __('Banco') }}</label>
        <input class="form-control @error('bank_name') is-invalid @enderror" id="bank_name" name="bank_name" maxlength="100" required
               value="{{ old('bank_name', $cuenta->bank_name) }}" placeholder="{{ __('Ej. Banco Industrial, Banrural, BAM, G&T Continental') }}">
        @error('bank_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-3">
        <label class="form-label fw-bold" for="currency">{{ __('Moneda') }}</label>
        <select class="form-select @error('currency') is-invalid @enderror" id="currency" name="currency" required>
            @foreach(\App\Models\BankAccount::MONEDAS as $k => $v)
                <option value="{{ $k }}" @selected(old('currency', $cuenta->currency) === $k)>{{ __($v) }}</option>
            @endforeach
        </select>
        @error('currency') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-3">
        <label class="form-label fw-bold" for="account_type">{{ __('Tipo de cuenta') }}</label>
        <select class="form-select @error('account_type') is-invalid @enderror" id="account_type" name="account_type" required>
            @foreach(\App\Models\BankAccount::TIPOS as $k => $v)
                <option value="{{ $k }}" @selected(old('account_type', $cuenta->account_type) === $k)>{{ __($v) }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label fw-bold" for="number">{{ __('Número de cuenta') }}</label>
        <input class="form-control @error('number') is-invalid @enderror" id="number" name="number" maxlength="40" required inputmode="numeric"
               value="{{ old('number', $cuenta->number) }}" placeholder="{{ __('Ej. 123-456789-0') }}">
        @error('number') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-6">
        <label class="form-label fw-bold" for="holder">{{ __('A nombre de') }}</label>
        <input class="form-control @error('holder') is-invalid @enderror" id="holder" name="holder" maxlength="150" required
               value="{{ old('holder', $cuenta->holder) }}">
        @error('holder') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-9">
        <label class="form-label fw-bold" for="notes">{{ __('Nota para el cliente (opcional)') }}</label>
        <input class="form-control" id="notes" name="notes" maxlength="255" value="{{ old('notes', $cuenta->notes) }}" placeholder="{{ __('Ej. Depósitos solo en agencias de Guatemala') }}">
    </div>
    <div class="col-md-3">
        <label class="form-label fw-bold" for="sort">{{ __('Orden') }}</label>
        <input class="form-control" id="sort" name="sort" type="number" min="0" max="999" value="{{ old('sort', $cuenta->sort ?? 0) }}">
    </div>
    <div class="col-12">
        <div class="form-check form-switch">
            <input type="hidden" name="is_active" value="0">
            <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked(old('is_active', $cuenta->is_active))>
            <label class="form-check-label" for="is_active">{{ __('Visible para los clientes') }}</label>
        </div>
    </div>
</div>
