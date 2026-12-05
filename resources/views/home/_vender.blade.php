{{-- Mi cuenta → Vender en la tienda: solicitud para ser vendedor y, ya aprobado, «Mi negocio» --}}
@if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if (session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

@if (Auth::user()->type?->isAdmin())
    <div class="alert alert-info">{{ __('Los empleados de la tienda no pueden ser vendedores (conflicto de interés).') }}</div>

@elseif ($vendedor?->aprobado())
    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0">🏪 {{ __('Mi negocio') }}: {{ $vendedor->business_name }}</h5></div>
        <div class="card-body">
            @if ($vendedor->is_active)
                <div class="alert alert-success mb-3">
                    <strong>{{ __('¡Ya eres vendedor!') }}</strong>
                    {{ __('Muy pronto podrás subir y administrar tus productos desde aquí.') }}
                </div>
            @else
                <div class="alert alert-warning mb-3">
                    {{ __('Tu cuenta de vendedor está pausada. Comunícate con la tienda para reactivarla.') }}
                </div>
            @endif
            <dl class="row mb-0 small">
                <dt class="col-sm-3">{{ __('Teléfono') }}</dt><dd class="col-sm-9">{{ $vendedor->phone ?: '—' }}</dd>
                <dt class="col-sm-3">{{ __('NIT') }}</dt><dd class="col-sm-9">{{ $vendedor->tax_nr ?: '—' }}</dd>
                <dt class="col-sm-3">{{ __('Documento') }}</dt><dd class="col-sm-9">{{ $vendedor->documentoEnmascarado() }}</dd>
                <dt class="col-sm-3">{{ __('Vendedor desde') }}</dt><dd class="col-sm-9">{{ $vendedor->reviewed_at?->format('d/m/Y') }}</dd>
            </dl>
        </div>
    </div>

@elseif ($vendedor?->deBaja())
    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0">🏪 {{ __('Mi negocio') }}: {{ $vendedor->business_name }}</h5></div>
        <div class="card-body">
            <div class="alert alert-danger mb-0">
                <strong>{{ __('Tu cuenta de vendedor fue dada de baja.') }}</strong>
                @if ($vendedor->deactivation_reason) {{ __('Motivo:') }} {{ $vendedor->deactivation_reason }} @endif
                <div class="small mt-1">{{ __('Si tienes dudas, comunícate con la tienda.') }}</div>
            </div>
        </div>
    </div>

@elseif ($vendedor?->pendiente())
    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0">🏪 {{ __('Vender en la tienda') }}</h5></div>
        <div class="card-body">
            <div class="alert alert-warning mb-3">
                <strong>{{ __('Tu solicitud está en revisión.') }}</strong>
                {{ __('La enviaste el :fecha. Te avisaremos por correo cuando la revisemos.', ['fecha' => $vendedor->updated_at?->format('d/m/Y')]) }}
            </div>
            <dl class="row mb-0 small">
                <dt class="col-sm-3">{{ __('Negocio') }}</dt><dd class="col-sm-9">{{ $vendedor->business_name }}</dd>
                <dt class="col-sm-3">{{ __('Teléfono') }}</dt><dd class="col-sm-9">{{ $vendedor->phone }}</dd>
                <dt class="col-sm-3">{{ __('Qué quieres vender') }}</dt><dd class="col-sm-9">{{ $vendedor->description }}</dd>
                <dt class="col-sm-3">{{ __('Documento') }}</dt><dd class="col-sm-9">{{ $vendedor->documentoEnmascarado() }}</dd>
            </dl>
        </div>
    </div>

@else
    <div class="card mb-4">
        <div class="card-header"><h5 class="mb-0">🏪 {{ __('Vender en la tienda') }}</h5></div>
        <div class="card-body">
            @if ($vendedor?->rechazado())
                <div class="alert alert-danger">
                    <strong>{{ __('Tu solicitud anterior no fue aprobada.') }}</strong>
                    @if ($vendedor->rejection_reason) {{ __('Motivo:') }} {{ $vendedor->rejection_reason }} @endif
                    <div class="small mt-1">{{ __('Puedes corregir tus datos y enviarla otra vez.') }}</div>
                </div>
            @else
                <p>{{ __('¿Tienes productos que quieras ofrecer? Envía tu solicitud y la tienda la revisará. Cuando la aprueben, aquí tendrás tu opción de vendedor para subir tus productos.') }}</p>
            @endif

            <form action="{{ route('seller.request') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-bold" for="business_name">{{ __('Nombre de tu negocio') }}</label>
                        <input class="form-control @error('business_name') is-invalid @enderror" id="business_name" name="business_name" maxlength="150" required
                               value="{{ old('business_name', $vendedor?->business_name) }}" placeholder="{{ __('Ej. Artesanías Doña Marta') }}">
                        @error('business_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold" for="seller_phone">{{ __('Teléfono') }}</label>
                        <input class="form-control @error('phone') is-invalid @enderror" id="seller_phone" name="phone" maxlength="30" required inputmode="tel"
                               value="{{ old('phone', $vendedor?->phone ?? $customer?->phone) }}">
                        @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold" for="seller_tax_nr">{{ __('NIT (opcional)') }}</label>
                        <input class="form-control @error('tax_nr') is-invalid @enderror" id="seller_tax_nr" name="tax_nr" maxlength="30"
                               value="{{ old('tax_nr', $vendedor?->tax_nr ?? $customer?->tax_nr) }}">
                        @error('tax_nr') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-bold" for="seller_address">{{ __('Dirección de tu negocio (opcional)') }}</label>
                        <input class="form-control" id="seller_address" name="address" maxlength="255" value="{{ old('address', $vendedor?->address) }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-bold" for="description">{{ __('¿Qué quieres vender?') }}</label>
                        <textarea class="form-control @error('description') is-invalid @enderror" id="description" name="description" rows="3" maxlength="1000" required minlength="10"
                                  placeholder="{{ __('Cuéntanos qué productos ofreces, si los haces tú o los distribuyes, etc.') }}">{{ old('description', $vendedor?->description) }}</textarea>
                        @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-12 mt-4">
                        <h6 class="mb-1">🔒 {{ __('Tu identidad') }}</h6>
                        <p class="small text-muted mb-0">{{ __('Para proteger a los compradores, pedimos el documento de identidad de cada vendedor. Tus datos se guardan cifrados y solo los ve la administración de la tienda; solo se compartirían con las autoridades si lo requieren o ante una denuncia.') }}</p>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold" for="legal_name">{{ __('Nombre completo (como aparece en tu documento)') }}</label>
                        <input class="form-control @error('legal_name') is-invalid @enderror" id="legal_name" name="legal_name" maxlength="150" required autocomplete="name"
                               value="{{ old('legal_name', $vendedor?->legal_name ?? Auth::user()->name) }}">
                        @error('legal_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold" for="id_type">{{ __('Documento') }}</label>
                        <select class="form-select @error('id_type') is-invalid @enderror" id="id_type" name="id_type" required
                                onchange="document.getElementById('campo-pais').classList.toggle('d-none', this.value !== 'pasaporte'); document.getElementById('id_number').placeholder = this.value === 'dpi' ? '0000 00000 0000' : '';">
                            @foreach (\App\Support\Identificacion::TIPOS as $clave => $nombre)
                                <option value="{{ $clave }}" @selected(old('id_type', $vendedor?->id_type ?? 'dpi') === $clave)>{{ $nombre }}</option>
                            @endforeach
                        </select>
                        @error('id_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold" for="id_number">{{ __('Número') }}</label>
                        <input class="form-control @error('id_number') is-invalid @enderror" id="id_number" name="id_number" maxlength="25" required autocomplete="off"
                               value="{{ old('id_number') }}" placeholder="{{ old('id_type', $vendedor?->id_type ?? 'dpi') === 'dpi' ? '0000 00000 0000' : '' }}">
                        @error('id_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        @if ($vendedor?->id_number && !$errors->has('id_number'))
                            <div class="form-text">{{ __('Registrado: :doc. Escríbelo otra vez para confirmarlo.', ['doc' => $vendedor->documentoEnmascarado()]) }}</div>
                        @endif
                    </div>
                    <div class="col-md-6 {{ old('id_type', $vendedor?->id_type ?? 'dpi') === 'pasaporte' ? '' : 'd-none' }}" id="campo-pais">
                        <label class="form-label fw-bold" for="id_country">{{ __('País que emitió tu pasaporte') }}</label>
                        <input class="form-control @error('id_country') is-invalid @enderror" id="id_country" name="id_country" maxlength="60"
                               value="{{ old('id_country', $vendedor?->id_type === 'pasaporte' ? $vendedor->id_country : '') }}">
                        @error('id_country') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold" for="id_front">{{ __('Foto del frente del documento') }}</label>
                        <input class="form-control @error('id_front') is-invalid @enderror" type="file" id="id_front" name="id_front" accept="image/jpeg,image/png,image/webp" @required(!$vendedor?->id_front_path)>
                        @error('id_front') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        @if ($vendedor?->id_front_path)<div class="form-text">{{ __('Ya la enviaste. Sube otra solo si quieres cambiarla.') }}</div>@endif
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold" for="id_back">{{ __('Foto del reverso del documento') }}</label>
                        <input class="form-control @error('id_back') is-invalid @enderror" type="file" id="id_back" name="id_back" accept="image/jpeg,image/png,image/webp" @required(!$vendedor?->id_back_path)>
                        @error('id_back') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        @if ($vendedor?->id_back_path)<div class="form-text">{{ __('Ya la enviaste. Sube otra solo si quieres cambiarla.') }}</div>@endif
                    </div>
                    <div class="col-12 small text-muted">{{ __('Las fotos deben verse completas y legibles (JPG, PNG o WEBP, hasta 8 MB cada una).') }}</div>

                    <div class="col-12 mt-3">
                        <div class="border rounded p-3 bg-light">
                            <div class="fw-bold mb-1">{{ __('Declaración jurada') }}</div>
                            <p class="small mb-2">{{ \App\Support\Identificacion::declaracion() }}</p>
                            <div class="form-check">
                                <input class="form-check-input @error('declaro') is-invalid @enderror" type="checkbox" id="declaro" name="declaro" value="1" required @checked(old('declaro'))>
                                <label class="form-check-label fw-bold" for="declaro">{{ __('Acepto la declaración jurada') }}</label>
                                @error('declaro') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input @error('acepto') is-invalid @enderror" type="checkbox" id="acepto" name="acepto" value="1" required @checked(old('acepto'))>
                            <label class="form-check-label" for="acepto">{{ __('Mis datos son correctos y acepto que la tienda revise mi solicitud.') }}</label>
                            @error('acepto') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary">{{ $vendedor?->rechazado() ? __('Enviar otra vez') : __('Enviar solicitud') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endif
