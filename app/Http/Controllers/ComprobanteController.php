<?php

namespace App\Http\Controllers;

use App\Models\PaymentReceipt;
use App\Notifications\ComprobanteRecibido;
use App\Support\Pagos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/** El cliente sube el comprobante de su transferencia; el archivo solo lo ven él y el personal con permiso */
class ComprobanteController extends Controller
{
    public const DISCO = 'local';
    public const MAX_POR_PEDIDO = 5;

    public function __construct()
    {
        $this->middleware(['auth', 'verified']);
        $this->middleware('throttle:10,1')->only('store');
    }

    public function store(Request $request, $orderId)
    {
        $order = Auth::user()->orders()->findOrFail($orderId);
        $volver = redirect()->route('home', ['section' => 'orders'])->withFragment('pedido-' . $order->id);

        if (!Pagos::puedeSubirComprobante($order)) {
            return $volver->with('error', __('Este pedido no necesita comprobante.'));
        }
        $existentes = PaymentReceipt::where('order_id', $order->id);
        if ((clone $existentes)->where('status', PaymentReceipt::EN_REVISION)->exists()) {
            return $volver->with('error', __('Ya tienes un comprobante en revisión para este pedido.'));
        }
        if ((clone $existentes)->count() >= self::MAX_POR_PEDIDO) {
            return $volver->with('error', __('Llegaste al máximo de comprobantes para este pedido. Escríbenos para ayudarte.'));
        }

        $request->validate([
            'comprobante' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:' . config('tienda.comprobante.max_kb', 5120)],
            'reference' => ['required', 'string', 'max:60'],
            'amount' => ['nullable', 'numeric', 'min:0.01', 'max:9999999'],
            'note' => ['nullable', 'string', 'max:300'],
        ], [
            'comprobante.required' => __('Adjunta la foto o el PDF del comprobante.'),
            'comprobante.mimes' => __('El comprobante debe ser una imagen (JPG, PNG, WEBP) o un PDF.'),
            'comprobante.max' => __('El archivo no puede pesar más de :max MB.', ['max' => round(config('tienda.comprobante.max_kb', 5120) / 1024)]),
            'reference.required' => __('Escribe el número de boleta o de la transferencia.'),
        ]);

        $archivo = $request->file('comprobante');
        $ruta = $archivo->store('comprobantes/' . $order->id, self::DISCO);

        $recibo = DB::transaction(function () use ($order, $ruta, $archivo, $request) {
            // Si se canceló mientras se subía el archivo, no se guarda
            $actual = Auth::user()->orders()->whereKey($order->id)->lockForUpdate()->first();
            if (!$actual || !Pagos::puedeSubirComprobante($actual)) {
                return null;
            }

            return PaymentReceipt::create([
                'order_id' => $order->id,
                'user_id' => Auth::id(),
                'path' => $ruta,
                'original_name' => mb_substr($archivo->getClientOriginalName(), 0, 190),
                'mime' => $archivo->getMimeType(),
                'size' => $archivo->getSize(),
                'reference' => trim($request->input('reference')),
                'amount' => $request->filled('amount') ? round((float) $request->input('amount'), 2) : null,
                'note' => $request->input('note'),
                'status' => PaymentReceipt::EN_REVISION,
            ]);
        });
        if (!$recibo) {
            Storage::disk(self::DISCO)->delete($ruta);

            return $volver->with('error', __('Este pedido no necesita comprobante.'));
        }

        self::avisarAdmins($recibo);

        return $volver->with('success', __('¡Recibimos tu comprobante! Lo revisaremos y te avisaremos por correo cuando confirmemos el pago.'));
    }

    /** Muestra el archivo: al dueño del pedido o a quien puede ver pedidos en el admin */
    public function archivo(PaymentReceipt $recibo)
    {
        $user = Auth::user();
        $esDueno = (int) $recibo->order?->user_id === (int) $user->id;
        if (!$esDueno && !self::puedeRevisar($user, 'view orders')) {
            abort(403);
        }
        abort_unless(Storage::disk(self::DISCO)->exists($recibo->path), 404);

        $extension = pathinfo($recibo->path, PATHINFO_EXTENSION);

        return Storage::disk(self::DISCO)->response($recibo->path, 'comprobante-' . $recibo->order?->number . '-' . $recibo->id . '.' . $extension, [
            'Content-Type' => $recibo->mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }

    public static function puedeRevisar($user, string $permiso = 'edit orders'): bool
    {
        if (!$user) {
            return false;
        }
        try {
            return $user->can($permiso);
        } catch (\Throwable) {
            return false;
        }
    }

    /** Correo al personal que puede editar pedidos */
    public static function avisarAdmins(PaymentReceipt $recibo): void
    {
        try {
            $personal = \App\User::where('type', '!=', 'client')->get()
                ->filter(fn ($u) => $u->is_active && self::puedeRevisar($u));
            if ($personal->isNotEmpty()) {
                Notification::send($personal, new ComprobanteRecibido($recibo));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
