{{-- Comprobantes de transferencia que subió el cliente (Mi cuenta → Mis pedidos) --}}
@php
    $recibos = \App\Models\PaymentReceipt::where('order_id', $order->id)->latest('id')->get();
    $puedeRevisar = \App\Http\Controllers\ComprobanteController::puedeRevisar(auth()->user());
@endphp
@if($recibos->isNotEmpty())
<div class="row mb-4">
    <div class="col-12">
        <x-appshell::card accent="{{ $recibos->first()->status === \App\Models\PaymentReceipt::EN_REVISION ? 'warning' : 'secondary' }}">
            <x-slot:title>{{ __('Comprobantes de pago') }}</x-slot:title>
            @foreach($recibos as $r)
                <div class="row g-3 {{ !$loop->last ? 'border-bottom pb-3 mb-3' : '' }}">
                    <div class="col-md-4 col-lg-3">
                        <a href="{{ route('receipts.file', $r) }}" target="_blank" rel="noopener" class="d-block border rounded p-1 text-center bg-light">
                            @if($r->esImagen())
                                <img src="{{ route('receipts.file', $r) }}" alt="{{ __('Comprobante') }}" class="img-fluid" style="max-height:260px; object-fit:contain;">
                            @else
                                <div class="py-5"><div class="display-6">📄</div>{{ __('Abrir PDF') }}</div>
                            @endif
                        </a>
                    </div>
                    <div class="col-md-8 col-lg-9">
                        <span class="badge bg-{{ $r->estadoColor() }} mb-2">{{ $r->estadoTexto() }}</span>
                        <table class="table table-sm mb-2">
                            <tr><th class="w-25">{{ __('Subido') }}</th><td>{{ $r->created_at->format('d/m/Y H:i') }} · {{ $r->user?->name }}</td></tr>
                            <tr><th>{{ __('Número de boleta o transferencia') }}</th><td class="fw-bold user-select-all">{{ $r->reference }}</td></tr>
                            <tr><th>{{ __('Monto que indica el cliente') }}</th><td>
                                {{ $r->amount !== null ? 'Q' . number_format((float) $r->amount, 2) : '—' }}
                                <span class="text-muted">· {{ __('Total del pedido: :total', ['total' => 'Q' . number_format((float) $order->total(), 2)]) }}</span>
                                @if($r->amount !== null && abs((float) $r->amount - (float) $order->total()) > 0.009)
                                    <span class="badge bg-danger">{{ __('No coincide con el total') }}</span>
                                @endif
                            </td></tr>
                            @if($r->note)<tr><th>{{ __('Nota del cliente') }}</th><td>{{ $r->note }}</td></tr>@endif
                            @if($r->reviewed_at)<tr><th>{{ __('Revisado por') }}</th><td>{{ $r->reviewer?->name }} · {{ $r->reviewed_at->format('d/m/Y H:i') }}@if($r->review_note) — {{ $r->review_note }}@endif</td></tr>@endif
                        </table>

                        @if($r->status === \App\Models\PaymentReceipt::EN_REVISION && $puedeRevisar)
                            <p class="small text-muted mb-2">{{ __('Antes de aceptar, confirma en tu banca en línea que el dinero ya está en la cuenta.') }}</p>
                            <div class="d-flex flex-wrap gap-2 align-items-start">
                                <form method="POST" action="{{ route('tienda.admin.receipt.accept', $r) }}" onsubmit="return confirm(@js(__('¿Confirmas que el pago llegó a la cuenta?')));">
                                    @csrf
                                    <button class="btn btn-success">{{ __('Aceptar y marcar pagado') }}</button>
                                </form>
                                <form method="POST" action="{{ route('tienda.admin.receipt.reject', $r) }}" class="d-flex gap-2 flex-grow-1">
                                    @csrf
                                    <input class="form-control" name="review_note" maxlength="300" required placeholder="{{ __('Motivo del rechazo (lo verá el cliente)') }}">
                                    <button class="btn btn-outline-danger text-nowrap">{{ __('Rechazar') }}</button>
                                </form>
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </x-appshell::card>
    </div>
</div>
@endif
