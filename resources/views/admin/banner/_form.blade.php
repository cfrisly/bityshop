<div class="row g-3">
    <div class="col-md-8">
        <label class="form-label fw-bold" for="titulo">{{ __('Título') }}</label>
        <input class="form-control @error('titulo') is-invalid @enderror" id="titulo" name="titulo" maxlength="120" required
               value="{{ old('titulo', $banner->titulo) }}" placeholder="{{ __('Ej. Ofertas en televisores') }}">
        <div class="form-text">{{ __('No aparece escrito en la página: se usa como descripción de la imagen (accesibilidad y buscadores).') }}</div>
        @error('titulo') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label class="form-label fw-bold" for="posicion">{{ __('Dónde se muestra') }}</label>
        <select class="form-select @error('posicion') is-invalid @enderror" id="posicion" name="posicion" required>
            @foreach (\App\Models\Banner::POSICIONES as $clave => $nombre)
                @php([$ancho, $alto] = \App\Models\Banner::MEDIDAS[$clave])
                <option value="{{ $clave }}" @selected(old('posicion', $banner->posicion) === $clave)>{{ __($nombre) }} ({{ $ancho }} × {{ $alto }} px)</option>
            @endforeach
        </select>
        @error('posicion') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>

    <div class="col-12">
        <label class="form-label fw-bold" for="imagen">{{ __('Imagen') }}</label>
        @if ($banner->exists)
            <div class="mb-2"><img src="{{ $banner->url() }}" alt="" class="img-fluid rounded border" style="max-height: 160px"></div>
            <div class="form-text mb-1">{{ __('Sube otra imagen solo si quieres reemplazarla.') }}</div>
        @endif
        <input type="file" name="imagen" id="imagen" accept="image/jpeg,image/png,image/webp,image/gif"
               class="form-control @error('imagen') is-invalid @enderror" @required(!$banner->exists)>
        <div class="form-text">{{ __('JPG, PNG, WEBP o GIF · máximo 4 MB. El texto y el botón («Clic aquí») van dentro de la imagen, diseñados en Canva u otro programa.') }}</div>
        @error('imagen') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
    </div>

    <div class="col-md-8">
        <label class="form-label fw-bold" for="enlace">{{ __('Al hacer clic lleva a (opcional)') }}</label>
        <input class="form-control @error('enlace') is-invalid @enderror" id="enlace" name="enlace" maxlength="500"
               value="{{ old('enlace', $banner->enlace) }}" placeholder="/shop/ofertas">
        <div class="form-text">{{ __('Una página de la tienda empezando con / (ej. /shop/ofertas, /shop/c/tecnologia/tablets, /tarjetas-de-regalo) o una dirección completa https://') }}</div>
        @error('enlace') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label class="form-label fw-bold" for="orden">{{ __('Orden') }}</label>
        <input class="form-control" id="orden" name="orden" type="number" min="0" max="999" value="{{ old('orden', $banner->orden ?? 0) }}">
        <div class="form-text">{{ __('El número más bajo sale primero.') }}</div>
    </div>

    <div class="col-md-4">
        <label class="form-label fw-bold" for="desde">{{ __('Mostrar desde (opcional)') }}</label>
        <input class="form-control @error('desde') is-invalid @enderror" id="desde" name="desde" type="date" value="{{ old('desde', $banner->desde?->toDateString()) }}">
        @error('desde') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4">
        <label class="form-label fw-bold" for="hasta">{{ __('Hasta (opcional)') }}</label>
        <input class="form-control @error('hasta') is-invalid @enderror" id="hasta" name="hasta" type="date" value="{{ old('hasta', $banner->hasta?->toDateString()) }}">
        @error('hasta') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div class="col-md-4 d-flex align-items-end">
        <div class="form-check form-switch mb-2">
            <input type="hidden" name="activo" value="0">
            <input class="form-check-input" type="checkbox" role="switch" id="activo" name="activo" value="1" @checked(old('activo', $banner->activo))>
            <label class="form-check-label" for="activo">{{ __('Activo') }}</label>
        </div>
    </div>
</div>
