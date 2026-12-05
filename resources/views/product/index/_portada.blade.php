{{-- Página de inicio: carrusel principal, banners laterales y carrusel de categorías (Admin → Tienda → Banners de inicio) --}}
@php
    [$principales, $laterales] = \App\Models\Banner::portada();
    $categoriasPortada = \App\Support\Portada::categorias();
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
    @media (min-width: 992px) { .portada-laterales .portada-banner { aspect-ratio: auto; min-height: 0; } }
    @media (max-width: 991.98px) { .portada-laterales { grid-template-rows: none; grid-template-columns: 1fr 1fr; } }

    .portada-categorias { position: relative; }
    .portada-categorias-pista { display: flex; gap: 1.25rem; overflow-x: auto; scroll-behavior: smooth; scroll-snap-type: x proximity; padding: 4px 2px 8px; scrollbar-width: none; }
    .portada-categorias-pista::-webkit-scrollbar { display: none; }
    .portada-categoria { flex: 0 0 auto; width: 140px; text-align: center; color: #333; text-decoration: none; scroll-snap-align: start; }
    .portada-categoria:hover { color: #12808c; }
    .portada-circulo { width: 140px; height: 140px; border-radius: 50%; background: #fdd9b5; display: flex; align-items: center; justify-content: center; overflow: hidden; transition: transform .15s; }
    .portada-categoria:hover .portada-circulo { transform: translateY(-3px); }
    .portada-circulo img { width: 78%; height: 78%; object-fit: contain; mix-blend-mode: multiply; }
    .portada-circulo span { font-size: 3rem; font-weight: 800; color: #c76b1a; }
    .portada-categoria-nombre { margin-top: .6rem; font-size: .95rem; line-height: 1.2; }
    .portada-categorias .portada-flecha { position: absolute; top: 47px; z-index: 2; border: 0; }
    .portada-categorias .portada-flecha.izq { left: -8px; }
    .portada-categorias .portada-flecha.der { right: -8px; }
    @media (max-width: 575.98px) { .portada-categoria, .portada-circulo { width: 100px; } .portada-circulo { height: 100px; } .portada-categorias .portada-flecha { top: 27px; } }
</style>
@endonce

@if ($principales->isNotEmpty() || $laterales->isNotEmpty())
    <div class="row g-3 mb-4" id="portada-banners">
        @if ($principales->isNotEmpty())
            <div class="{{ $laterales->isNotEmpty() ? 'col-lg-8' : 'col-12' }}">
                <div id="portadaCarrusel" class="carousel slide portada-principal portada-banner" data-bs-ride="carousel" data-bs-interval="5000" data-bs-touch="true">
                    @if ($principales->count() > 1)
                        <div class="carousel-indicators">
                            @foreach ($principales as $i => $b)
                                <button type="button" data-bs-target="#portadaCarrusel" data-bs-slide-to="{{ $i }}" @class(['active' => $i === 0]) @if($i === 0) aria-current="true" @endif aria-label="{{ $b->titulo }}"></button>
                            @endforeach
                        </div>
                    @endif
                    <div class="carousel-inner h-100">
                        @foreach ($principales as $i => $b)
                            <div @class(['carousel-item', 'active' => $i === 0])>
                                @if ($b->enlace)
                                    <a href="{{ $b->enlace }}" @if($b->esExterno()) target="_blank" rel="noopener" @endif>
                                        <img src="{{ $b->url() }}" alt="{{ $b->titulo }}" @if($i > 0) loading="lazy" @endif>
                                    </a>
                                @else
                                    <img src="{{ $b->url() }}" alt="{{ $b->titulo }}" @if($i > 0) loading="lazy" @endif>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @if ($principales->count() > 1)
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
        @if ($laterales->isNotEmpty())
            <div class="{{ $principales->isNotEmpty() ? 'col-lg-4' : 'col-12' }}">
                <div class="portada-laterales">
                    @foreach ($laterales as $b)
                        @if ($b->enlace)
                            <a class="portada-banner" href="{{ $b->enlace }}" @if($b->esExterno()) target="_blank" rel="noopener" @endif><img src="{{ $b->url() }}" alt="{{ $b->titulo }}"></a>
                        @else
                            <div class="portada-banner"><img src="{{ $b->url() }}" alt="{{ $b->titulo }}"></div>
                        @endif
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
