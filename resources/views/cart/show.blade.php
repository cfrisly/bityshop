@extends('layouts.app')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('product.index') }}">{{ __('All Products') }}</a></li>
    <li class="breadcrumb-item">{{ __('Carrito') }}</li>
@stop

@section('content')
<style>
    .ct { color: #292942; }
    .ct a { color: #0d6efd; text-decoration: none; }
    .ct a:hover { text-decoration: underline; }
    .ct .precio sup { font-size: .55em; top: -.75em; margin-left: 1px; }
    .ct-card { background: #fff; border: 1px solid #e3e6ea; border-radius: 14px; }
    .ct-title { font-size: 30px; font-weight: 700; margin: 0; }
    .ct-count { font-size: 16px; color: #6c757d; font-weight: 400; }
    .ct-info { display: flex; gap: 12px; align-items: flex-start; padding: 6px 0; }
    .ct-info svg { flex: none; margin-top: 2px; }
    .ct-item { display: flex; gap: 18px; padding: 20px; }
    .ct-item + .ct-item { border-top: 1px solid #e3e6ea; }
    .ct-img { width: 120px; height: 120px; flex: none; border: 1px solid #eef0f2; border-radius: 10px; background: #f7f8f9; display: flex; align-items: center; justify-content: center; overflow: hidden; }
    .ct-img img { max-width: 100%; max-height: 100%; object-fit: contain; }
    .ct-name { font-size: 18px; font-weight: 600; color: #292942 !important; line-height: 1.3; }
    .ct-price { font-size: 22px; font-weight: 700; white-space: nowrap; }
    .ct-price--sale { color: #b12704; }
    .ct-old { color: #6c757d; text-decoration: line-through; font-size: 14px; }
    .ct-save { display: inline-block; background: #e7f6ec; color: #146c43; border-radius: 6px; padding: 1px 8px; font-size: 13px; font-weight: 600; margin: 2px 0; }
    .ct-ok { color: #198754; font-size: 14px; }
    .ct-warn { color: #b26b00; font-size: 14px; }
    .ct-eta { font-size: 14px; color: #495057; }
    .ct-qty { display: inline-flex; align-items: center; border: 1.5px solid #0d6efd; border-radius: 999px; height: 40px; }
    .ct-qty button { border: 0; background: none; width: 40px; height: 38px; color: #0d6efd; display: flex; align-items: center; justify-content: center; border-radius: 999px; }
    .ct-qty button:hover { background: #eef4ff; }
    .ct-qty span { min-width: 26px; text-align: center; font-weight: 600; }
    .ct-actions { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; margin-top: 12px; font-size: 15px; }
    .ct-actions form { display: inline; }
    .ct-link { border: 0; background: none; padding: 0; color: #0d6efd; }
    .ct-link:hover { text-decoration: underline; }
    .ct-sep { color: #ced4da; }
    .ct-foot { border-top: 1px solid #e3e6ea; padding: 16px 20px; text-align: right; font-size: 18px; }
    .ct-sum { background: #f4f5f7; border-radius: 16px; padding: 22px; position: sticky; top: 16px; }
    .ct-bar { height: 8px; border-radius: 4px; background: #dfe3e8; overflow: hidden; margin: 8px 0 18px; }
    .ct-bar div { height: 100%; background: #198754; }
    .ct-coupon { background: #fff; border: 1px solid #e3e6ea; border-radius: 10px; padding: 12px 14px; margin-bottom: 18px; }
    .ct-coupon summary { list-style: none; cursor: pointer; display: flex; align-items: center; gap: 10px; font-weight: 600; }
    .ct-coupon summary::-webkit-details-marker { display: none; }
    .ct-row { display: flex; justify-content: space-between; padding: 4px 0; font-size: 16px; }
    .ct-total { display: flex; justify-content: space-between; font-size: 22px; font-weight: 700; border-top: 1px solid #dfe3e8; margin-top: 8px; padding: 12px 0 16px; }
    .ct-tarjeta { background: #f1faf5; border: 1px solid #cfeadb; border-radius: 12px; padding: 12px; margin: 8px 0; color: #146c43; }
    .ct-tarjeta-todo { display: block; width: 100%; border: 1px solid #198754; background: #198754; color: #fff; border-radius: 999px; padding: 7px 14px; font-size: 14px; font-weight: 700; text-align: center; }
    .ct-tarjeta-todo:hover { background: #146c43; }
    .ct-tarjeta-todo.is-activo { background: #d1f0df; border-color: #a9dfc1; color: #0f5132; }
    .ct-pay { display: flex; align-items: center; justify-content: center; gap: 8px; width: 100%; height: 52px; border-radius: 999px; background: #ffd43b; color: #292942 !important; font-size: 18px; font-weight: 700; border: 0; }
    .ct-pay:hover { background: #fcc419; text-decoration: none !important; }
    .ct-more { display: flex; align-items: center; justify-content: center; gap: 8px; width: 100%; height: 46px; border-radius: 999px; background: #fff; border: 1px solid #ced4da; color: #292942 !important; font-weight: 600; margin-top: 10px; }
    .ct-more:hover { background: #f8f9fa; text-decoration: none !important; }
    @media (max-width: 575px) {
        .ct-item { gap: 12px; padding: 14px; }
        .ct-img { width: 72px; height: 72px; }
        .ct-name { font-size: 16px; }
        .ct-price { font-size: 18px; }
        .ct-sep { display: none; }
        .ct-title { font-size: 24px; }
    }
</style>

<div class="container ct py-3">
    @if(Cart::isEmpty())
        <div class="ct-card p-5 text-center">
            <h1 class="ct-title mb-2">{{ __('Tu carrito está vacío') }}</h1>
            <p class="text-muted mb-4">{{ __('Explora el catálogo y agrega lo que te guste.') }}</p>
            <a href="{{ route('product.index') }}" class="ct-pay d-inline-flex" style="max-width: 280px;">{{ __('Ver productos') }}</a>
        </div>
    @else
    @php $itemCount = (int) Cart::getItems()->sum('quantity'); @endphp
    <div class="row g-4">
        {{-- Columna izquierda: productos --}}
        <div class="col-lg-8">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <h1 class="ct-title">{{ __('Carrito') }} <span class="ct-count">({{ $itemCount }} {{ $itemCount === 1 ? __('producto') : __('productos') }})</span></h1>
                <a href="{{ auth()->check() ? route('home', ['section' => 'addresses']) : route('login') }}">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                    {{ $location }} &#9662;
                </a>
            </div>

            {{-- Envío y recogida --}}
            @if(!$requiereEnvio)
            <div class="ct-card px-3 py-2 mb-3">
                <div class="ct-info">
                    <span style="font-size: 22px;">🎁</span>
                    <div><strong>{{ __('Sin envío') }}</strong> · {{ __('las tarjetas de regalo llegan por correo cuando confirmemos tu pago.') }}</div>
                </div>
            </div>
            @else
            <div class="ct-card px-3 py-2 mb-3">
                <div class="ct-info">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 6h11v9H3zM14 9h4l3 3v3h-7z"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/></svg>
                    <div>
                        @if($shipping)
                            <strong>{{ __('Envío') }}
                                @if($shipping['costo'] > 0) <x-precio :valor="$shipping['costo']"/> @else <span class="text-success">{{ __('gratis') }}</span> @endif
                            </strong>
                            {{ __('con') }} {{ $shipping['courier'] ?? $shipping['nombre'] }}
                            @if($shipping['desde']) · {{ $shipping['desde'] === $shipping['hasta'] ? __('recibe el :fecha', ['fecha' => $shipping['desde']]) : __('recibe entre :desde y :hasta', ['desde' => $shipping['desde'], 'hasta' => $shipping['hasta']]) }} @endif
                            en {{ $location }}
                        @elseif($noCoverage)
                            <strong>{{ __('Aún no tenemos envío a') }} {{ $location }}.</strong> {{ __('Puedes elegir otra dirección en el checkout.') }}
                        @else
                            <strong>
                                @if($shippingFrom === null) {{ __('Envío') }}
                                @elseif($shippingFrom <= 0) {{ __('Envío') }} <span class="text-success">{{ __('gratis') }}</span> {{ __('disponible') }}
                                @else {{ __('Envío desde') }} <x-precio :valor="$shippingFrom"/>
                                @endif
                            </strong>
                            {{ __('· el costo exacto depende de tu departamento y se calcula en el checkout') }}
                        @endif
                        <a href="{{ auth()->check() ? route('home', ['section' => 'addresses']) : route('login') }}">{{ auth()->check() ? __('Cambiar') : __('Inicia sesión') }}</a>
                    </div>
                </div>
                @if($pickupPlace)
                <div class="ct-info">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 10v10h16V10M3 10l2-6h14l2 6zM9 20v-5h6v5"/></svg>
                    <div><strong>{{ __('Recoge gratis en') }} {{ $pickupPlace }}</strong> · {{ $pickupDate }} {{ $pickupHours }}</div>
                </div>
                @endif
            </div>
            @endif

            {{-- Productos --}}
            <div class="ct-card">
                @foreach(Cart::getItems() as $item)
                    @if(\App\Support\TarjetasRegalo::esTarjeta($item))
                        @php $tr = $item->configuration['tarjeta_regalo']; @endphp
                        <div class="ct-item">
                            <div class="ct-img" style="background: linear-gradient(135deg, #12808c, #0b5f69); color: #fff; flex-direction: column; font-weight: 800;">
                                <span style="font-size: 34px;">🎁</span>
                                <span>Q{{ number_format($item->price, 0) }}</span>
                            </div>
                            <div class="flex-grow-1" style="min-width: 0;">
                                <div class="d-flex justify-content-between gap-3">
                                    <span class="ct-name">{{ __('Tarjeta de regalo') }}</span>
                                    <div class="text-end"><x-precio :valor="$item->price" class="ct-price"/></div>
                                </div>
                                <div class="small mt-1">
                                    {{ __('Para: :nombre', ['nombre' => $tr['recipient_name']]) }}
                                    @if($tr['recipient_email']) <span class="text-muted">· {{ $tr['recipient_email'] }}</span>@endif
                                </div>
                                @if(!empty($tr['message']))<div class="small text-muted fst-italic">“{{ $tr['message'] }}”</div>@endif
                                <div class="ct-eta"><strong class="text-success">{{ __('Llega por correo') }}</strong> {{ __('cuando confirmemos tu pago, con su código para usarla.') }}</div>
                                <div class="ct-actions">
                                    <form action="{{ route('cart.remove', $item) }}" method="POST">
                                        @csrf
                                        <button class="ct-link">{{ __('Eliminar') }}</button>
                                    </form>
                                    <span class="ct-sep">|</span>
                                    <a href="{{ route('gift-cards.index') }}#comprar">{{ __('Agregar otra tarjeta') }}</a>
                                </div>
                            </div>
                        </div>
                        @continue
                    @endif
                    @php
                        $buyable = $item->getBuyable();
                        $url = route('product.show', $buyable->masterProduct ? $buyable->masterProduct->slug : $buyable->slug);
                        $falta = $faltantes->get(\App\Support\Existencias::clave($item));
                        $quedan = \App\Support\Existencias::disponibles($buyable);
                        $antes = (float) ($buyable->original_price ?? 0);
                        $enOferta = $antes > (float) $item->price && (float) $item->price > 0;
                    @endphp
                    <div class="ct-item">
                        <a href="{{ $url }}" class="ct-img">
                            <img src="{{ $buyable->getThumbnailUrl() ?: '/images/product.jpg' }}" alt="{{ $buyable->getName() }}">
                        </a>
                        <div class="flex-grow-1" style="min-width: 0;">
                            <div class="d-flex justify-content-between gap-3">
                                <a href="{{ $url }}" class="ct-name">{{ $buyable->getName() }}</a>
                                <div class="text-end">
                                    <x-precio :valor="$item->price * $item->quantity" class="ct-price {{ $enOferta ? 'ct-price--sale' : '' }}"/>
                                    @if($enOferta)
                                        <div class="ct-old">Q{{ number_format($antes * $item->quantity, 2) }}</div>
                                    @endif
                                </div>
                            </div>
                            @if($enOferta)
                                <div class="ct-save">{{ __('Ahorras Q') }}{{ number_format(($antes - $item->price) * $item->quantity, 2) }}</div>
                            @endif
                            @if(!$falta)
                                <div class="ct-ok">{{ __('Disponible') }}</div>
                                @if(\App\Support\Existencias::quedanPocas($buyable))
                                    <div class="ct-warn">🔥 {{ __('¡Pocas existencias! No te quedes sin el tuyo') }}</div>
                                @endif
                            @else
                                <div class="ct-warn">
                                    @if($falta['disponibles'] === 1) {{ __('Solo queda 1 unidad') }}
                                    @elseif($falta['disponibles'] > 1) {{ __('Solo quedan :n unidades', ['n' => $falta['disponibles']]) }}
                                    @else {{ __('Ya no hay existencias') }}
                                    @endif
                                </div>
                            @endif
                            <div class="ct-eta">
                                <strong class="text-success">{{ $item->quantity }} {{ $item->quantity == 1 ? __('unidad') : __('unidades') }}</strong>
                                @if($shipping && $shipping['desde'])
                                    {{ $shipping['desde'] === $shipping['hasta'] ? trans_choice('{1} llega el :fecha|[2,*] llegan el :fecha', $item->quantity, ['fecha' => $shipping['desde']]) : trans_choice('{1} llega entre :desde y :hasta|[2,*] llegan entre :desde y :hasta', $item->quantity, ['desde' => $shipping['desde'], 'hasta' => $shipping['hasta']]) }}
                                @endif
                                @if($item->quantity > 1)
                                    <span class="text-muted">· <x-precio :valor="$item->price"/> c/u</span>
                                @endif
                            </div>

                            <div class="ct-actions">
                                <form action="{{ route('cart.update', $item) }}" method="POST">
                                    @csrf
                                    <span class="ct-qty">
                                        <button type="submit" name="qty" value="{{ $item->quantity - 1 }}" aria-label="{{ $item->quantity <= 1 ? __('Eliminar') : __('Quitar uno') }}" dusk="cart-minus-{{ $buyable->id }}">
                                            @if($item->quantity <= 1)
                                                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 13h10l1-13M9 7V4h6v3"/></svg>
                                            @else
                                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M5 12h14"/></svg>
                                            @endif
                                        </button>
                                        <span>{{ $item->quantity }}</span>
                                        <button type="submit" name="qty" value="{{ $item->quantity + 1 }}" aria-label="{{ __('Agregar uno') }}" @disabled($quedan !== null && $item->quantity >= $quedan) @style(['opacity: .35' => $quedan !== null && $item->quantity >= $quedan])>
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 5v14M5 12h14"/></svg>
                                        </button>
                                    </span>
                                </form>

                                <form action="{{ route('cart.remove', $item) }}" method="POST">
                                    @csrf
                                    <button class="ct-link" dusk="cart-delete-{{ $buyable->id }}">{{ __('Eliminar') }}</button>
                                </form>

                                @if($buyable instanceof \Vanilo\Product\Contracts\Product)
                                    <span class="ct-sep">|</span>
                                    @auth
                                        <form action="{{ route('cart.favorite', $item) }}" method="POST">
                                            @csrf
                                            <button class="ct-link">&#9825; {{ __('Mover a favoritos') }}</button>
                                        </form>
                                    @else
                                        <a href="{{ route('login') }}">&#9825; {{ __('Mover a favoritos') }}</a>
                                    @endauth
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach

                <div class="ct-foot">
                    {{ __('Subtotal') }} ({{ $itemCount }} {{ $itemCount === 1 ? __('producto') : __('productos') }}): <strong><x-precio :valor="$subtotal"/></strong>
                </div>
            </div>
        </div>

        {{-- Columna derecha: resumen --}}
        <div class="col-lg-4">
            <div class="ct-sum">
                @if($missingForFree !== null)
                    <div class="text-center">
                        @if($missingForFree > 0)
                            {{ __('Agrega') }} <strong><x-precio :valor="$missingForFree"/></strong> {{ __('más para') }} <strong class="text-success">{{ __('envío gratis') }}</strong>
                        @else
                            <strong class="text-success">{{ __('¡Tienes envío gratis!') }}</strong>
                        @endif
                    </div>
                    <div class="ct-bar"><div style="width: {{ min(100, round($itemsTotal / $freeFrom * 100)) }}%"></div></div>
                @endif

                {{-- Cupón --}}
                <details class="ct-coupon" @if(session('cupon_error')) open @endif>
                    <summary>
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 7h18v3a2 2 0 0 0 0 4v3H3v-3a2 2 0 0 0 0-4z"/><path d="M14 7v10" stroke-dasharray="2 2"/></svg>
                        <span class="flex-grow-1">{{ __('Aplicar cupón') }}</span>
                        <span>&rarr;</span>
                    </summary>
                    <form action="{{ route('cart.coupon.apply') }}" method="POST" class="d-flex gap-2 mt-3">
                        @csrf
                        <input type="text" name="cupon" class="form-control" placeholder="{{ __('Código del cupón') }}" required maxlength="50">
                        <button class="btn btn-outline-primary">{{ __('Aplicar') }}</button>
                    </form>
                    @if(session('cupon_error'))
                        <div class="text-danger small mt-2">{{ session('cupon_error') }}</div>
                    @endif
                </details>

                {{-- Tarjeta de regalo --}}
                <details class="ct-coupon" @if(session('tarjeta_error') || session('tarjeta_ok')) open @endif>
                    <summary>
                        <span style="font-size:20px">🎁</span>
                        <span class="flex-grow-1">{{ __('Aplicar tarjeta de regalo') }}</span>
                        <span>&rarr;</span>
                    </summary>
                    <form action="{{ route('cart.giftcard.apply') }}" method="POST" class="d-flex gap-2 mt-3">
                        @csrf
                        <input type="text" name="tarjeta" class="form-control" placeholder="BITY-XXXX-XXXX-XXXX" required maxlength="40" value="{{ old('tarjeta') }}" autocomplete="off">
                        <button class="btn btn-outline-primary">{{ __('Aplicar') }}</button>
                    </form>
                    @if(session('tarjeta_error'))
                        <div class="text-danger small mt-2">{{ session('tarjeta_error') }}</div>
                    @elseif(session('tarjeta_ok'))
                        <div class="text-success small mt-2">{{ session('tarjeta_ok') }}</div>
                    @endif
                </details>

                @if($giftCost !== null)
                    <form action="{{ route('cart.gift') }}" method="POST" class="ct-coupon d-flex align-items-center gap-2" style="padding: 10px 14px;">
                        @csrf
                        <input type="hidden" name="regalo" value="0">
                        <input type="checkbox" class="form-check-input m-0" id="ct-regalo" name="regalo" value="1" @checked($gift) onchange="this.form.submit()">
                        <label for="ct-regalo" class="flex-grow-1 m-0" style="cursor:pointer; font-weight:600;">{{ __('Agregar empaque para regalo') }}</label>
                        <span class="text-muted small">@if($giftCost > 0) <x-precio :valor="$giftCost"/> @else {{ __('gratis') }} @endif</span>
                    </form>
                @endif

                <div class="ct-row"><span>{{ __('Subtotal productos') }}</span><x-precio :valor="$subtotal"/></div>
                @if($discount < 0)
                    <div class="ct-row text-success">
                        <span>{{ __('Descuento') }}
                            @foreach($coupons as $code)
                                <form action="{{ route('cart.coupon.remove', $code) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button class="badge bg-success-subtle text-success border-0" title="{{ __('Quitar cupón') }}">{{ $code }} &times;</button>
                                </form>
                            @endforeach
                        </span>
                        <span>-<x-precio :valor="abs($discount)"/></span>
                    </div>
                @elseif(count($coupons))
                    <div class="ct-row small text-muted">
                        <span>{{ __('Cupón') }}
                            @foreach($coupons as $code)
                                <form action="{{ route('cart.coupon.remove', $code) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button class="badge bg-secondary-subtle text-secondary border-0" title="{{ __('Quitar cupón') }}">{{ $code }} &times;</button>
                                </form>
                            @endforeach
                        </span>
                        <span>{{ __('sin descuento aún') }}</span>
                    </div>
                @endif
                @if($gift)
                    <div class="ct-row"><span>{{ __('Empaque para regalo') }}</span>@if($giftCost > 0) <x-precio :valor="$giftCost"/> @else <span class="text-success">{{ __('Gratis') }}</span> @endif</div>
                @endif
                <div class="ct-row text-muted">
                    <span>{{ __('Envío') }}</span>
                    @if(!$requiereEnvio) <span>{{ __('No aplica') }}</span>
                    @elseif(\App\Support\Cupones::envioGratis()) <span class="text-success">{{ __('Gratis con tu cupón') }}</span>
                    @elseif(!$shipping) <span>{{ __('Se calcula en el checkout') }}</span>
                    @elseif($shipping['costo'] > 0) <x-precio :valor="$shipping['costo']"/>
                    @else <span class="text-success">{{ __('Gratis') }}</span> @endif
                </div>
                @php
                    $totalAntesTarjeta = $subtotal + $discount + ($gift ? $giftCost : 0) + (\App\Support\Cupones::envioGratis() ? 0 : ($shipping['costo'] ?? 0));
                    $repartoTarjetas = \App\Support\TarjetasRegalo::reparto($totalAntesTarjeta - \App\Support\TarjetasRegalo::noPagableConTarjeta());
                    $noPagable = \App\Support\TarjetasRegalo::noPagableConTarjeta();
                    $descuentoTarjeta = round($repartoTarjetas->sum('usa'), 2);
                @endphp
                @foreach($repartoTarjetas as $rt)
                    @php
                        $gc = $rt['card'];
                        // ¿Ya se usa todo lo posible? (todo el saldo, o lo que cueste la compra si es menos)
                        $usaTodo = \App\Support\TarjetasRegalo::montoElegido($gc) === null || $rt['usa'] >= round((float) $gc->balance, 2);
                        $cubreTodo = $rt['maximo'] < round((float) $gc->balance, 2);
                    @endphp
                    <div class="ct-tarjeta" data-saldo="{{ $gc->balance }}">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <span>🎁 {{ __('Tarjeta de regalo') }}
                                <form action="{{ route('cart.giftcard.remove', $gc->code) }}" method="POST" class="d-inline">
                                    @csrf
                                    <button class="badge bg-success-subtle text-success border-0" title="{{ __('Quitar') }}">{{ $gc->codigoOculto() }} &times;</button>
                                </form>
                            </span>
                            <span class="small text-nowrap">{{ __('saldo') }} Q{{ number_format($gc->balance, 2) }}</span>
                        </div>
                        @if($rt['maximo'] <= 0)
                            <div class="small text-muted mt-2">{{ $loop->first && $noPagable > 0 ? __('No se puede usar en esta compra: tu saldo queda guardado.') : __('No hace falta para esta compra: tu saldo queda guardado.') }}</div>
                        @else
                        <form action="{{ route('cart.giftcard.amount', $gc->code) }}" method="POST" class="mt-2">
                            @csrf
                            {{-- formnovalidate: no importa lo que haya escrito en el monto --}}
                            @if($usaTodo)
                                <div class="ct-tarjeta-todo is-activo mb-2">✓ {{ !$cubreTodo ? __('Estás aprovechando todo tu saldo') : (!$loop->first ? __('Tu tarjeta cubre lo que faltaba') : ($noPagable > 0 ? __('Tu tarjeta cubre todos tus productos') : __('Tu tarjeta cubre toda tu compra'))) }}</div>
                            @else
                                <button name="maximo" value="1" formnovalidate class="ct-tarjeta-todo mb-2">✨ {{ !$cubreTodo ? __('Aprovechar todo mi saldo (:saldo)', ['saldo' => 'Q' . number_format($gc->balance, 2)]) : (!$loop->first ? __('Pagar lo que falta con esta tarjeta') : ($noPagable > 0 ? __('Pagar todos mis productos con esta tarjeta') : __('Pagar toda mi compra con esta tarjeta'))) }}</button>
                            @endif
                            <label class="small fw-bold" for="tr-usar-{{ $gc->id }}">{{ $usaTodo ? __('¿Prefieres usar solo una parte?') : __('¿Cuánto quieres usar?') }}</label>
                            <div class="d-flex gap-2">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text">Q</span>
                                    <input type="number" class="form-control js-usar-tarjeta" id="tr-usar-{{ $gc->id }}" name="monto" step="0.01" min="0.01" max="{{ number_format($gc->balance, 2, '.', '') }}" value="{{ number_format($rt['usa'], 2, '.', '') }}">
                                </div>
                                <button class="btn btn-sm btn-outline-success js-usar-boton">{{ __('Usar') }}</button>
                            </div>
                            <div class="small text-muted mt-1">
                                {{ __('Quedan guardados en la tarjeta:') }} <strong class="js-queda-tarjeta">Q{{ number_format($rt['queda'], 2) }}</strong>
                            </div>
                        </form>
                        @endif
                    </div>
                @endforeach
                @if($noPagable > 0 && $repartoTarjetas->isNotEmpty())
                    <div class="small text-muted mb-2">🎁 {{ __('Las tarjetas de regalo que compras no se pueden pagar con otra tarjeta de regalo.') }}</div>
                @endif
                @if(session('tarjeta_monto_error') || $errors->has('monto'))
                    <div class="text-danger small">{{ session('tarjeta_monto_error') ?: $errors->first('monto') }}</div>
                @elseif(session('tarjeta_monto_ok'))
                    <div class="text-success small">{{ session('tarjeta_monto_ok') }}</div>
                @endif
                @if($descuentoTarjeta > 0)
                    <div class="ct-row text-success"><span>{{ __('Pagado con tarjeta de regalo') }}</span><span>-<x-precio :valor="$descuentoTarjeta"/></span></div>
                @endif
                <div class="ct-total"><span>{{ __('Total') }}</span><x-precio :valor="$totalAntesTarjeta - $descuentoTarjeta"/></div>
                @if($repartoTarjetas->isNotEmpty())
                    {{-- Vista previa al escribir el monto (se guarda al presionar "Usar") --}}
                    <div class="small text-muted js-previa-tarjeta" style="display:none" data-total="{{ $totalAntesTarjeta }}" data-no-pagable="{{ $noPagable }}"></div>
                    <script>
                    (function () {
                        var previa = document.querySelector('.js-previa-tarjeta');
                        var texto = {!! json_encode(__('Con este monto pagarías :total. Presiona "Usar" para aplicarlo.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!};
                        var fmt = function (v) { return 'Q' + v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
                        function pintar() {
                            // Las tarjetas que se compran no se pagan con otra tarjeta
                            var noPagable = parseFloat(previa.dataset.noPagable || '0');
                            var resta = parseFloat(previa.dataset.total) - noPagable;
                            document.querySelectorAll('.ct-tarjeta').forEach(function (c) {
                                if (!c.querySelector('.js-usar-tarjeta')) { return; }
                                var saldo = parseFloat(c.dataset.saldo), v = parseFloat(c.querySelector('.js-usar-tarjeta').value);
                                var usa = Math.max(0, Math.min(isNaN(v) ? saldo : v, saldo, resta));
                                resta -= usa;
                                c.querySelector('.js-queda-tarjeta').textContent = fmt(saldo - usa);
                            });
                            previa.textContent = texto.replace(':total', fmt(Math.max(0, resta) + noPagable));
                            previa.style.display = '';
                        }
                        document.querySelectorAll('.js-usar-tarjeta').forEach(function (i) { i.addEventListener('input', pintar);
                            // Enter usa el monto escrito, no el botón de usar todo
                            i.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); i.form.querySelector('.js-usar-boton').click(); } });
                        });
                        // Si escribió un monto y va a pagar sin presionar "Usar", primero se aplica
                        document.addEventListener('click', function (e) {
                            if (!e.target.closest('a.ct-pay')) { return; }
                            var cambiado = Array.prototype.find.call(document.querySelectorAll('.js-usar-tarjeta'), function (i) { return i.value !== i.defaultValue; });
                            if (cambiado) { e.preventDefault(); cambiado.form.querySelector('.js-usar-boton').click(); }
                        });
                    })();
                    </script>
                @endif

                @if($faltantes->isNotEmpty())
                    <div class="alert alert-danger small mb-2">{{ \App\Support\Existencias::mensaje($faltantes) }} {{ __('Ajusta tu carrito para continuar.') }}</div>
                    <span class="ct-pay" style="background: #e9ecef; color: #868e96 !important; cursor: not-allowed;">{{ __('Proceder al pago') }}</span>
                @else
                <a href="{{ route('checkout.show') }}" class="ct-pay">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                    {{ __('Proceder al pago') }}
                </a>
                @endif
                <a href="{{ route('product.index') }}" class="ct-more">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    {{ __('Seguir comprando') }}
                </a>
            </div>
        </div>
    </div>
    @endif
</div>
@endsection
