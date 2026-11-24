{{-- Cuentas para transferir o depositar (Admin → Cuentas bancarias). Sin cuentas todavía se muestra XXXX --}}
@php
    $cuentasPorMoneda = \App\Models\BankAccount::paraMostrar();
    $porConfirmar = ! $cuentasPorMoneda->first()->first()->exists;
@endphp
    <div class="mb-2">
        @if($porConfirmar)
            <div class="alert alert-warning py-2 small mb-2">
                <strong>{{ __('Todavía no transfieras.') }}</strong>
                {{ __('Estamos registrando nuestras cuentas: los números aparecerán aquí en cuanto estén listos.') }}
                @if($whatsappCuentas = \App\Support\Ajustes::whatsapp())
                    <a href="https://wa.me/{{ $whatsappCuentas }}" target="_blank" rel="noopener">{{ __('Escríbenos por WhatsApp') }}</a>
                @endif
            </div>
        @endif
        @foreach($cuentasPorMoneda as $moneda => $cuentas)
            <div class="small fw-bold text-uppercase mt-2 mb-1" style="color:#0b5f69; letter-spacing:.03em;">
                {{ $moneda === 'USD' ? __('Cuentas en dólares (US$)') : __('Cuentas en quetzales (Q)') }}
            </div>
            <div class="row g-2">
                @foreach($cuentas as $c)
                    <div class="col-md-6">
                        <div class="h-100 p-3 bg-white border rounded-3">
                            <div class="d-flex justify-content-between align-items-start">
                                <strong>{{ $c->bank_name }}</strong>
                                <span class="badge rounded-pill" style="background:{{ $moneda === 'USD' ? '#2f6f3e' : '#12808c' }};">{{ $moneda === 'USD' ? 'US$' : 'Q' }}</span>
                            </div>
                            @unless($porConfirmar)<div class="small text-muted">{{ __('Cuenta :tipo', ['tipo' => mb_strtolower($c->tipoTexto())]) }}</div>@endunless
                            <div class="fs-5 fw-bold my-1 {{ $porConfirmar ? 'text-muted' : 'user-select-all' }}" style="letter-spacing:.04em;">{{ $c->number }}</div>
                            <div class="small">{{ __('A nombre de: :titular', ['titular' => $c->holder]) }}</div>
                            @if($c->notes)<div class="small text-muted mt-1">{{ $c->notes }}</div>@endif
                        </div>
                    </div>
                @endforeach
            </div>
            @if($moneda === 'USD' && !$porConfirmar)
                <p class="small text-muted mb-0 mt-1">{{ __('Si pagas en dólares, deposita el equivalente del total en quetzales según el tipo de cambio de tu banco.') }}</p>
            @endif
        @endforeach
    </div>
