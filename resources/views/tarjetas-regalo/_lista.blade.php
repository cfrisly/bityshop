{{-- Tarjetas que el cliente compró o recibió. Variable: $tarjetas --}}
@if($tarjetas->isEmpty())
    <div class="alert alert-light border">{{ __('Todavía no tienes tarjetas de regalo.') }}</div>
@else
    <div class="table-responsive">
        <table class="table align-middle">
            <thead>
                <tr>
                    <th>{{ __('Código') }}</th>
                    <th>{{ __('Para') }}</th>
                    <th class="text-end">{{ __('Monto') }}</th>
                    <th class="text-end">{{ __('Saldo') }}</th>
                    <th>{{ __('Estado') }}</th>
                    <th>{{ __('Vence') }}</th>
                </tr>
            </thead>
            <tbody>
            @foreach($tarjetas as $t)
                <tr>
                    <td>
                        @if($t->status === \App\Models\GiftCard::ACTIVA)
                            <code class="fs-6 user-select-all">{{ $t->code }}</code>
                        @else
                            <code class="text-muted">{{ $t->codigoOculto() }}</code>
                        @endif
                    </td>
                    <td>{{ $t->recipient_name ?: $t->recipient_email }}</td>
                    <td class="text-end">Q{{ number_format($t->initial_amount, 2) }}</td>
                    <td class="text-end fw-bold">Q{{ number_format($t->balance, 2) }}</td>
                    <td>
                        <span class="badge bg-{{ $t->estadoColor() }}">{{ $t->estadoTexto() }}</span>
                        @if($t->status === \App\Models\GiftCard::PENDIENTE_PAGO && $t->order_id && auth()->id() === (int) $t->purchaser_id)
                            @php $reciboTarjeta = \App\Models\PaymentReceipt::where('order_id', $t->order_id)->latest('id')->first(); @endphp
                            <div class="small mt-1">
                                @if($reciboTarjeta && $reciboTarjeta->status === \App\Models\PaymentReceipt::EN_REVISION)
                                    <span class="text-muted">{{ __('Comprobante en revisión') }}</span>
                                @else
                                    <a href="{{ route('home', ['section' => 'orders']) }}#pedido-{{ $t->order_id }}">{{ __('Siguiente paso: sube tu comprobante') }} →</a>
                                @endif
                            </div>
                        @endif
                    </td>
                    <td>{{ $t->expires_at?->format('d/m/Y') ?? '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <p class="small text-muted">{{ __('El código completo se muestra cuando la tarjeta está activa. Las tarjetas compradas se activan al confirmar el pago.') }} {{ __('Si pagaste por transferencia, sube el comprobante en Mis pedidos.') }}</p>
@endif
