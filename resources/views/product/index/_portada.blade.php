{{-- Página de inicio: carrusel principal, banners laterales y carrusel de categorías (Admin → Tienda → Banners de inicio) --}}
@php
    [$principales, $laterales] = \App\Models\Banner::portada();
    $categoriasPortada = \App\Support\Portada::categorias();
    // Sin banners subidos todavía: el carrusel y los laterales se arman solos con productos
    $productosCarrusel = ($principales->isEmpty() || $laterales->isEmpty()) ? \App\Support\Portada::productosParaCarrusel() : collect();
    $diapositivas = $principales->isNotEmpty() ? $principales : $productosCarrusel;
    $lateralesAuto = ($laterales->isEmpty() && $productosCarrusel->isNotEmpty()) ? \App\Support\Portada::lateralesAutomaticos($productosCarrusel) : collect();
    $hayLaterales = $laterales->isNotEmpty() || $lateralesAuto->isNotEmpty();
@endphp

@once
<style>
    .portada-banner { display: block; border-radius: 22px; overflow: hidden; background: #f1f3f5; }
    .portada-banner img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .portada-principal .carousel-item { aspect-ratio: 1300 / 630; }
    .portada-principal .carousel-control-prev, .portada-principal .carousel-control-next { width: auto; opacity: 1; padding: 0 14px; }
    .portada-flecha { width: 46px; height: 46px; border-radius: 50%; background: #fff; color: #222; display: flex; align-items: center; justify-content: center;
        box-shadow: 0 2px 8px rgba(0,0,0,.2); font-size: 1.4rem; line-height: 1; transition: transform .15s; }
    .portada-flecha:hover { transform: scale(1.08); }
    @media (max-width: 575.98px) { .portada-principal .carousel-control-prev, .portada-principal .carousel-control-next { display: none; } }
    .portada-principal .carousel-indicators { background: rgba(0,0,0,.25); border-radius: 999px; padding: 4px 8px; margin: 0 auto 14px; width: auto; left: 50%; right: auto; transform: translateX(-50%); }
    .portada-principal .carousel-indicators [data-bs-target] { width: 9px; height: 9px; border-radius: 50%; border: 0; margin: 0 3px; background: #fff; opacity: .7; transition: width .2s; }
    .portada-principal .carousel-indicators .active { width: 22px; border-radius: 999px; opacity: 1; }
    .portada-laterales { display: grid; gap: 1rem; grid-template-rows: 1fr 1fr; height: 100%; }
    .portada-laterales .portada-banner { aspect-ratio: 640 / 300; }
    /* En pantalla grande los dos laterales miden juntos lo mismo que el carrusel */
    @media (min-width: 992px) {
        .portada-col-laterales { position: relative; }
        .portada-col-laterales .portada-laterales { position: absolute; inset: 0 calc(var(--bs-gutter-x) * .5); }
        .portada-laterales .portada-banner { aspect-ratio: auto; min-height: 0; }
    }
    @media (max-width: 991.98px) { .portada-laterales { grid-template-rows: none; grid-template-columns: 1fr 1fr; } }

    /* Diapositivas automáticas (con productos, mientras no haya banners) */
    .portada-auto { height: 100%; display: flex; align-items: center; gap: 1rem; padding: 2rem 4.5rem; color: #fff; text-decoration: none;
        background: linear-gradient(120deg, #0d5f69 0%, #12808c 55%, #3bb3b9 100%); }
    .portada-auto:hover { color: #fff; }
    .portada-auto-texto { flex: 1 1 55%; min-width: 0; }
    .portada-auto-etiqueta { display: inline-block; background: #e8313b; color: #fff; font-weight: 800; border-radius: 999px; padding: .2rem .8rem; font-size: .9rem; margin-bottom: .6rem; }
    .portada-auto-nombre { font-size: clamp(1.3rem, 3vw, 2.6rem); font-weight: 800; line-height: 1.1; margin-bottom: .6rem;
        display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .portada-auto-precio { font-size: clamp(1.1rem, 2.2vw, 1.8rem); font-weight: 800; margin-bottom: 1rem; }
    .portada-auto-precio s { font-size: .6em; opacity: .75; font-weight: 600; margin-left: .4rem; }
    .portada-boton { display: inline-block; background: #ffc928; color: #1d1d1d; font-weight: 800; border-radius: 10px; padding: .55rem 1.4rem; font-size: clamp(.9rem, 1.5vw, 1.15rem); }
    .portada-auto-foto { flex: 0 0 40%; height: 85%; display: flex; align-items: center; justify-content: center; background: #fff; border-radius: 18px; padding: 1rem; }
    .portada-auto-foto img { max-width: 100%; max-height: 100%; object-fit: contain; }
    .portada-lateral-auto { display: flex; align-items: center; gap: .75rem; padding: .75rem 1.1rem; color: #fff; text-decoration: none; height: 100%; overflow: hidden; }
    .portada-lateral-auto:hover { color: #fff; }
    .portada-lateral-auto.verde { background: linear-gradient(120deg, #137a3b, #2ea85a); }
    .portada-lateral-auto.rojo { background: linear-gradient(120deg, #7a0d17, #e2441c); }
    .portada-lateral-auto .titulo { font-size: clamp(1rem, 1.6vw, 1.5rem); font-weight: 800; line-height: 1.1; }
    .portada-lateral-auto .texto { font-size: .8rem; opacity: .9; margin: .2rem 0 .5rem; line-height: 1.2; }
    .portada-lateral-auto .portada-boton { font-size: .8rem; padding: .3rem .8rem; border-radius: 8px; }
    .portada-lateral-auto .foto { flex: 0 0 42%; height: 80%; background: #fff; border-radius: 14px; display: flex; align-items: center; justify-content: center; padding: .5rem; }
    .portada-lateral-auto .foto img { max-width: 100%; max-height: 100%; object-fit: contain; }
    @media (max-width: 575.98px) {
        .portada-auto { padding: 1.25rem; }
        .portada-auto-foto { flex-basis: 38%; }
        .portada-lateral-auto { flex-direction: column; align-items: flex-start; }
        .portada-lateral-auto .foto { display: none; }
    }

    .portada-categorias { position: relative; }
    .portada-categorias-pista { display: flex; gap: .9rem; overflow-x: auto; scroll-behavior: smooth; scroll-snap-type: x proximity; padding: 4px 2px 8px; scrollbar-width: none; }
    .portada-categorias-pista::-webkit-scrollbar { display: none; }
    .portada-categoria { flex: 0 0 auto; width: 105px; text-align: center; color: #333; text-decoration: none; scroll-snap-align: start; }
    .portada-categoria:hover { color: #12808c; }
    .portada-circulo { width: 88px; height: 88px; margin: 0 auto; border-radius: 50%; background: #fdd9b5; display: flex; align-items: center; justify-content: center; overflow: hidden; transition: transform .15s; }
    .portada-categoria:hover .portada-circulo { transform: translateY(-3px); }
    .portada-circulo img { width: 78%; height: 78%; object-fit: contain; mix-blend-mode: multiply; }
    .portada-circulo span { font-size: 1.9rem; font-weight: 800; color: #c76b1a; }
    .portada-categoria-nombre { margin-top: .4rem; font-size: .85rem; line-height: 1.2; }
    .portada-categorias .portada-flecha { position: absolute; top: 26px; z-index: 2; border: 0; width: 36px; height: 36px; }
    .portada-categorias .portada-flecha.izq { left: -8px; }
    .portada-categorias .portada-flecha.der { right: -8px; }
    @media (max-width: 575.98px) { .portada-categoria { width: 90px; } .portada-circulo { width: 75px; height: 75px; } .portada-categorias .portada-flecha { top: 20px; } }
</style>
@endonce

@if ($diapositivas->isNotEmpty() || $hayLaterales)
    <div class="row g-3 mb-4" id="portada-banners">
        @if ($diapositivas->isNotEmpty())
            <div class="{{ $hayLaterales ? 'col-lg-8 order-lg-2' : 'col-12' }}">
                <div id="portadaCarrusel" class="carousel slide portada-principal portada-banner" data-bs-ride="carousel" data-bs-interval="5000" data-bs-touch="true">
                    @if ($diapositivas->count() > 1)
                        <div class="carousel-indicators">
                            @foreach ($diapositivas as $i => $d)
                                <button type="button" data-bs-target="#portadaCarrusel" data-bs-slide-to="{{ $i }}" @class(['active' => $i === 0]) @if($i === 0) aria-current="true" @endif aria-label="{{ $d->titulo ?? $d->name }}"></button>
                            @endforeach
                        </div>
                    @endif
                    <div class="carousel-inner h-100">
                        @foreach ($diapositivas as $i => $d)
                            <div @class(['carousel-item', 'h-100', 'active' => $i === 0])>
                                @if ($d instanceof \App\Models\Banner)
                                    @if ($d->enlace)
                                        <a href="{{ $d->enlace }}" @if($d->esExterno()) target="_blank" rel="noopener" @endif>
                                            <img src="{{ $d->url() }}" alt="{{ $d->titulo }}" @if($i > 0) loading="lazy" @endif>
                                        </a>
                                    @else
                                        <img src="{{ $d->url() }}" alt="{{ $d->titulo }}" @if($i > 0) loading="lazy" @endif>
                                    @endif
                                @else
                                    @php($descuento = $d->original_price > $d->price ? (int) round(100 * ($d->original_price - $d->price) / $d->original_price) : 0)
                                    <a class="portada-auto" href="{{ route('product.show', $d->slug) }}">
                                        <div class="portada-auto-texto">
                                            <span class="portada-auto-etiqueta">{{ $descuento ? __(':n% de descuento', ['n' => $descuento]) : __('Lo + nuevo') }}</span>
                                            <div class="portada-auto-nombre">{{ $d->name }}</div>
                                            <div class="portada-auto-precio">{{ format_price($d->price) }}@if($descuento)<s>{{ format_price($d->original_price) }}</s>@endif</div>
                                            <span class="portada-boton">{{ __('Clic aquí') }}</span>
                                        </div>
                                        <div class="portada-auto-foto"><img src="{{ $d->getImageUrl('medium') }}" alt="{{ $d->name }}" @if($i > 0) loading="lazy" @endif></div>
                                    </a>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @if ($diapositivas->count() > 1)
                        <button class="carousel-control-prev" type="button" data-bs-target="#portadaCarrusel" data-bs-slide="prev">
                            <span class="portada-flecha" aria-hidden="true">&larr;</span><span class="visually-hidden">{{ __('Anterior') }}</span>
                        </button>
                        <button class="carousel-control-next" type="button" data-bs-target="#portadaCarrusel" data-bs-slide="next">
                            <span class="portada-flecha" aria-hidden="true">&rarr;</span><span class="visually-hidden">{{ __('Siguiente') }}</span>
                        </button>
                    @endif
                </div>
            </div>
        @endif
        @if ($hayLaterales)
            <div class="{{ $diapositivas->isNotEmpty() ? 'col-lg-4 order-lg-1 portada-col-laterales' : 'col-12' }}">
                <div class="portada-laterales">
                    @foreach ($laterales as $b)
                        @if ($b->enlace)
                            <a class="portada-banner" href="{{ $b->enlace }}" @if($b->esExterno()) target="_blank" rel="noopener" @endif><img src="{{ $b->url() }}" alt="{{ $b->titulo }}"></a>
                        @else
                            <div class="portada-banner"><img src="{{ $b->url() }}" alt="{{ $b->titulo }}"></div>
                        @endif
                    @endforeach
                    @foreach ($lateralesAuto as $l)
                        <a class="portada-banner portada-lateral-auto {{ $l->color }}" href="{{ $l->url }}">
                            <div class="flex-grow-1">
                                <div class="titulo">{{ $l->titulo }}</div>
                                <div class="texto">{{ $l->texto }}</div>
                                <span class="portada-boton">{{ __('Clic aquí') }}</span>
                            </div>
                            @if ($l->producto)
                                <div class="foto"><img src="{{ $l->producto->getImageUrl('medium') }}" alt="" loading="lazy"></div>
                            @endif
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
@endif

@if ($categoriasPortada->isNotEmpty())
    <div class="portada-categorias mb-4" id="portada-categorias">
        <button type="button" class="portada-flecha izq d-none" aria-label="{{ __('Anterior') }}" data-mover="-1">&larr;</button>
        <div class="portada-categorias-pista">
            @foreach ($categoriasPortada as $c)
                <a class="portada-categoria" href="{{ $c->url }}">
                    <div class="portada-circulo">
                        @if ($c->imagen)
                            <img src="{{ $c->imagen }}" alt="" loading="lazy">
                        @else
                            <span>{{ $c->inicial }}</span>
                        @endif
                    </div>
                    <div class="portada-categoria-nombre">{{ $c->nombre }}</div>
                </a>
            @endforeach
        </div>
        <button type="button" class="portada-flecha der d-none" aria-label="{{ __('Siguiente') }}" data-mover="1">&rarr;</button>
    </div>
    <script>
        (function () {
            const caja = document.getElementById('portada-categorias');
            const pista = caja.querySelector('.portada-categorias-pista');
            const izq = caja.querySelector('.izq'), der = caja.querySelector('.der');
            const actualizar = () => {
                izq.classList.toggle('d-none', pista.scrollLeft <= 4);
                der.classList.toggle('d-none', pista.scrollLeft + pista.clientWidth >= pista.scrollWidth - 4);
            };
            caja.querySelectorAll('[data-mover]').forEach(b => b.addEventListener('click', () => {
                pista.scrollBy({ left: Number(b.dataset.mover) * pista.clientWidth * 0.8 });
            }));
            pista.addEventListener('scroll', actualizar, { passive: true });
            window.addEventListener('resize', actualizar);
            actualizar();
        })();
    </script>
@endif
