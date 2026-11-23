@extends('layouts.app')

@section('breadcrumbs')
    <li class="breadcrumb-item"><a href="{{ route('gift-cards.index') }}">{{ __('Tarjetas de regalo') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Pedido completado') }}</li>
@stop

@section('content')
<div class="container">
    <h1>{{ __('Thank you, :name!', ['name' => $order->getBillpayer()->firstname]) }}</h1>
    <hr>
    <div class="alert alert-success">
        {!! __('Your order has been registered with number :number.', ['number' => '<strong>' . e($order->getNumber()) . '</strong>']) !!}
        <br>{{ __('La tarjeta de regalo de :monto para :nombre se activará cuando confirmemos tu pago, y la enviaremos por correo con su código.', ['monto' => 'Q' . number_format($tarjeta->initial_amount, 2), 'nombre' => $tarjeta->recipient_name ?: $tarjeta->recipient_email]) }}
    </div>
    <h3>{{ __('Payment') }}</h3>
    {!! $paymentRequest->getHtmlSnippet(); !!}
    @include('checkout._instrucciones_pago', ['paymentMethod' => $paymentMethod ?? null])
    <p class="mt-4">
        <a href="{{ route('home', ['section' => 'gift-cards']) }}" class="btn btn-outline-secondary">{{ __('Ver mis tarjetas de regalo') }}</a>
        <a href="{{ route('product.index') }}" class="btn btn-link">{{ __('Seguir comprando') }}</a>
    </p>
</div>
@endsection
