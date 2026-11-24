<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Models\PaymentReceipt;
use App\Notifications\ComprobanteRecibido;
use App\Notifications\ComprobanteRevisado;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Konekt\Acl\Models\PermissionProxy;
use Konekt\Acl\Models\RoleProxy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Payment\Models\Payment;
use Vanilo\Payment\Models\PaymentMethod;

class PaymentReceiptTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $email, string $tipo = 'client'): User
    {
        $u = User::create(['name' => 'Usuario ' . $email, 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => $tipo]);
        $u->email_verified_at = now();
        $u->save();

        return $u;
    }

    private function encargado(): User
    {
        $u = $this->usuario('encargado@example.com', 'admin');
        $rol = RoleProxy::firstOrCreate(['name' => 'encargado-pedidos']);
        foreach (['view orders', 'edit orders'] as $p) {
            $rol->givePermissionTo(PermissionProxy::firstOrCreate(['name' => $p]));
        }
        $u->assignRole($rol);

        return $u;
    }

    /** Compra una tarjeta de regalo por transferencia: deja un pedido pendiente de pago */
    private function pedidoPorTransferencia(User $cliente, string $metodo = 'Transferencia Bancaria')
    {
        $pago = PaymentMethod::create(['name' => $metodo, 'gateway' => 'null', 'is_enabled' => true]);
        $this->actingAs($cliente)->followingRedirects()->post(route('gift-cards.buy'), ['confirmado' => 1, 'monto' => 250, 'paymentMethod' => $pago->id])->assertOk();

        return \Vanilo\Order\Models\OrderProxy::find(GiftCard::firstOrFail()->order_id);
    }

    #[Test]
    public function mi_cuenta_muestra_el_siguiente_paso_y_el_cliente_sube_su_comprobante()
    {
        Storage::fake('local');
        Notification::fake();
        $encargado = $this->encargado();
        $cliente = $this->usuario('cliente@example.com');
        $order = $this->pedidoPorTransferencia($cliente);

        $this->actingAs($cliente)->get(route('home', ['section' => 'orders']))
            ->assertOk()
            ->assertSee('Siguiente paso: paga y sube tu comprobante')
            ->assertSee('Ya transferí — subir comprobante');

        $this->actingAs($cliente)->post(route('orders.receipt.store', $order->id), [
            'comprobante' => UploadedFile::fake()->image('boleta.jpg'),
            'reference' => '  987654 ',
            'amount' => 250,
        ])->assertRedirect()->assertSessionHas('success');

        $recibo = PaymentReceipt::firstOrFail();
        $this->assertSame(PaymentReceipt::EN_REVISION, $recibo->status);
        $this->assertSame('987654', $recibo->reference);
        Storage::disk('local')->assertExists($recibo->path);
        Notification::assertSentTo($encargado, ComprobanteRecibido::class);

        $this->actingAs($cliente)->get(route('home', ['section' => 'orders']))
            ->assertSee('Comprobante en revisión')
            ->assertDontSee('Siguiente paso: paga y sube tu comprobante');

        // No puede subir otro mientras está en revisión
        $this->actingAs($cliente)->post(route('orders.receipt.store', $order->id), [
            'comprobante' => UploadedFile::fake()->image('otra.jpg'), 'reference' => '1',
        ])->assertSessionHas('error');
        $this->assertSame(1, PaymentReceipt::count());
    }

    #[Test]
    public function el_archivo_solo_lo_ven_el_dueno_y_el_personal()
    {
        Storage::fake('local');
        Notification::fake();
        $encargado = $this->encargado();
        $cliente = $this->usuario('cliente@example.com');
        $otro = $this->usuario('otro@example.com');
        $order = $this->pedidoPorTransferencia($cliente);
        $this->actingAs($cliente)->post(route('orders.receipt.store', $order->id), [
            'comprobante' => UploadedFile::fake()->create('boleta.pdf', 100, 'application/pdf'), 'reference' => 'A1',
        ]);
        $recibo = PaymentReceipt::firstOrFail();

        $this->actingAs($cliente)->get(route('receipts.file', $recibo))->assertOk();
        $this->actingAs($encargado)->get(route('receipts.file', $recibo))->assertOk();
        $this->actingAs($otro)->get(route('receipts.file', $recibo))->assertForbidden();
        // Otro cliente tampoco puede subir comprobantes a un pedido ajeno
        $this->actingAs($otro)->post(route('orders.receipt.store', $order->id), [
            'comprobante' => UploadedFile::fake()->image('x.jpg'), 'reference' => 'X',
        ])->assertNotFound();
    }

    #[Test]
    public function no_acepta_archivos_que_no_son_imagen_ni_pdf()
    {
        Storage::fake('local');
        Notification::fake();
        $cliente = $this->usuario('cliente@example.com');
        $order = $this->pedidoPorTransferencia($cliente);

        $this->actingAs($cliente)->post(route('orders.receipt.store', $order->id), [
            'comprobante' => UploadedFile::fake()->create('virus.html', 10, 'text/html'), 'reference' => 'A1',
        ])->assertSessionHasErrors('comprobante');
        $this->assertSame(0, PaymentReceipt::count());
    }

    #[Test]
    public function al_aceptar_el_pago_queda_pagado_y_la_tarjeta_se_activa()
    {
        Storage::fake('local');
        Notification::fake();
        $encargado = $this->encargado();
        $cliente = $this->usuario('cliente@example.com');
        $order = $this->pedidoPorTransferencia($cliente);
        $this->actingAs($cliente)->post(route('orders.receipt.store', $order->id), [
            'comprobante' => UploadedFile::fake()->image('boleta.png'), 'reference' => 'B-55',
        ]);
        $recibo = PaymentReceipt::firstOrFail();

        // Un cliente no puede aceptar comprobantes
        $this->actingAs($cliente)->post(route('tienda.admin.receipt.accept', $recibo))->assertForbidden();

        $this->actingAs($encargado)->post(route('tienda.admin.receipt.accept', $recibo))->assertRedirect();

        $this->assertSame(PaymentReceipt::ACEPTADO, $recibo->fresh()->status);
        $this->assertSame('paid', Payment::where('payable_id', $order->id)->firstOrFail()->status->value());
        $this->assertSame('completed', $order->fresh()->status->value());
        $this->assertTrue(GiftCard::firstOrFail()->sePuedeUsar());
        Notification::assertSentOnDemand(ComprobanteRevisado::class);
    }

    #[Test]
    public function al_rechazar_el_cliente_ve_el_motivo_y_puede_subir_otro()
    {
        Storage::fake('local');
        Notification::fake();
        $encargado = $this->encargado();
        $cliente = $this->usuario('cliente@example.com');
        $order = $this->pedidoPorTransferencia($cliente);
        $this->actingAs($cliente)->post(route('orders.receipt.store', $order->id), [
            'comprobante' => UploadedFile::fake()->image('boleta.png'), 'reference' => 'B-55',
        ]);
        $recibo = PaymentReceipt::firstOrFail();

        $this->actingAs($encargado)->post(route('tienda.admin.receipt.reject', $recibo), ['review_note' => 'La imagen no se lee'])->assertRedirect();
        $this->assertSame(PaymentReceipt::RECHAZADO, $recibo->fresh()->status);
        $this->assertSame('pending', $order->fresh()->status->value());

        $this->actingAs($cliente)->get(route('home', ['section' => 'orders']))
            ->assertSee('La imagen no se lee')
            ->assertSee('Ya transferí — subir comprobante');

        $this->actingAs($cliente)->post(route('orders.receipt.store', $order->id), [
            'comprobante' => UploadedFile::fake()->image('nueva.png'), 'reference' => 'B-56',
        ])->assertSessionHas('success');
        $this->assertSame(2, PaymentReceipt::count());
    }

    #[Test]
    public function contra_entrega_no_pide_comprobante()
    {
        Storage::fake('local');
        Notification::fake();
        $cliente = $this->usuario('cliente@example.com');
        $pago = PaymentMethod::create(['name' => 'Pago contra entrega', 'gateway' => 'null', 'is_enabled' => true]);
        $order = \Vanilo\Order\Models\OrderProxy::create(['number' => 'CE-1', 'status' => 'pending', 'user_id' => $cliente->id, 'ordered_at' => now()]);
        $order->items()->create(['product_type' => 'product', 'product_id' => 1, 'name' => 'Reloj', 'quantity' => 1, 'price' => 200]);
        \Vanilo\Payment\Factories\PaymentFactory::createFromPayable($order, $pago);

        $this->actingAs($cliente)->get(route('home', ['section' => 'orders']))
            ->assertOk()->assertDontSee('Ya transferí — subir comprobante');
        $this->actingAs($cliente)->post(route('orders.receipt.store', $order->id), [
            'comprobante' => UploadedFile::fake()->image('x.png'), 'reference' => '1',
        ])->assertSessionHas('error');
    }
}
