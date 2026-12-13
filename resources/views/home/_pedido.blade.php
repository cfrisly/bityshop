{{-- Un pedido en Mis pedidos. Variables: $order, $comprobantes --}}
<div class="card mb-4" id="pedido-{{ $order->id }}">

    {{-- CABECERA DEL PEDIDO --}}
    <div class="card-header">

        <div class="d-flex justify-content-between align-items-center">

            {{-- Información del pedido --}}
            <div>

                <strong>
                    {{ __('Orden #') }}{{ $order->number }}
                </strong>

                <br>

                <small class="text-muted">
                    {{ __('Fecha:') }}
                    {{ \Carbon\Carbon::parse($order->ordered_at)->format('d/m/Y H:i') }}
                </small>

            </div>


            {{-- Estado y botón --}}
            <div class="d-flex align-items-center gap-2">

                <span class="badge text-bg-{{ \App\Support\Pagos::colorEstadoPedido($order) }}">
                    {{ \App\Support\Pagos::estadoPedido($order) }}
                </span>


                {{-- Cancelar pedido --}}
                @if (\App\Support\Pagos::motivoNoCancela($order) === null)

                    <form
                        action="{{ route('orders.cancel', $order->id) }}"
                        method="POST"
                        style="display: inline;"
                        onsubmit="return confirm(@js(__('¿Seguro que deseas cancelar este pedido?')));"
                    >

                        @csrf

                        <button
                            type="submit"
                            class="btn btn-sm btn-danger"
                        >
                            {{ __('Cancelar pedido') }}
                        </button>

                    </form>

                @endif

            </div>

        </div>

    </div>


    {{-- SEGUIMIENTO: dónde va el pedido y cuánto paga al recibir --}}
    @include('home._seguimiento')

    {{-- PAGO: siguiente paso (subir comprobante de transferencia) --}}
    @if (in_array($order->status->value(), ['pending', 'processing'], true))
            @include('home._pago_pedido', ['comprobantes' => $comprobantes->get($order->id, collect())])
        @endif

    {{-- PRODUCTOS DEL PEDIDO --}}
    <div class="card-body">

        @foreach ($order->items as $item)

            <div class="row align-items-center mb-3">

                {{-- Imagen --}}
                <div class="col-md-2">

                    <div class="border rounded p-2 text-center">

                        @if ($item->product && $item->product->hasImage())

                            <img
                                src="{{ $item->product->getThumbnailUrl() }}"
                                alt="{{ $item->name }}"
                                class="img-fluid"
                                style="max-height: 100px; object-fit: contain;"
                            >

                        @else

                            <span style="font-size: 35px;">
                                🛍️
                            </span>

                        @endif

                    </div>

                </div>


                {{-- Información --}}
                <div class="col-md-6">

                    <h6 class="mb-1">
                        {{ $item->name }}
                    </h6>

                    @if ($item->product?->sku === \App\Support\TarjetasRegalo::SKU)
                        @include('home._codigo_tarjeta', ['tarjetasDelArticulo' => $tarjetasPedido->get($order->id, collect())
                            ->filter(fn ($t) => $t->order_item_id === null || (int) $t->order_item_id === (int) $item->id)])
                    @else
                    <small class="text-muted">
                        {{ __('Código:') }}
                        {{ $item->product->sku ?? 'Sin codigo' }}
                    </small>
                    @endif

                    <br>

                    <small>
                        {{ __('Cantidad:') }}
                        {{ $item->quantity }}
                    </small>

                </div>


                {{-- Precio --}}
                <div class="col-md-4 text-end">

                    <strong>
                        {{ format_price($item->price) }}
                    </strong>

                </div>

            </div>

        @endforeach

    </div>

</div>
