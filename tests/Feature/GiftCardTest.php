<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Support\TarjetasRegalo;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Konekt\Acl\Models\RoleProxy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Order\Events\OrderWasCancelled;
use Vanilo\Order\Events\OrderWasCompleted;
use Vanilo\Payment\Models\PaymentMethod;

class GiftCardTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $email, array $roles = []): User
    {
        $u = User::create(['name' => 'Usuario ' . $email, 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => $roles ? 'admin' : 'client']);
        $u->email_verified_at = now();
        $u->save();
        foreach ($roles as $rol) {
            $u->assignRole(RoleProxy::firstOrCreate(['name' => $rol]));
        }

        return $u;
    }

    private function formaDePago(): PaymentMethod
    {
        return PaymentMethod::create(['name' => 'Transferencia', 'gateway' => 'null', 'is_enabled' => true]);
    }

    #[Test]
    public function una_tarjeta_comprada_se_activa_al_completar_el_pedido()
    {
        Notification::fake();
        $cliente = $this->usuario('cliente@example.com');
        $pago = $this->formaDePago();

        $this->actingAs($cliente)->followingRedirects()->post(route('gift-cards.buy'), ['confirmado' => 1, 'monto' => 250, 'recipient_email' => 'luis@example.com', 'paymentMethod' => $pago->id])->assertOk();

        $card = GiftCard::firstOrFail();
        $this->assertSame(GiftCard::PENDIENTE_PAGO, $card->status);
        $this->assertFalse($card->sePuedeUsar());

        event(new OrderWasCompleted(\Vanilo\Order\Models\OrderProxy::find($card->order_id)));

        $card->refresh();
        $this->assertTrue($card->sePuedeUsar());
        $this->assertEquals(250, $card->balance);
        $this->assertNotNull($card->expires_at);

        // El pago del pedido queda registrado como pagado
        $pagoDelPedido = \Vanilo\Payment\Models\Payment::where('payable_id', $card->order_id)->firstOrFail();
        $this->assertSame('paid', $pagoDelPedido->status->value());
        $this->assertEquals(250, (float) $pagoDelPedido->amount_paid);
    }

    #[Test]
    public function el_saldo_se_descuenta_y_vuelve_si_se_cancela_el_pedido()
    {
        $card = GiftCard::create(['code' => GiftCard::generarCodigo(), 'initial_amount' => 100, 'balance' => 0, 'status' => GiftCard::PENDIENTE_AUTORIZACION, 'source' => GiftCard::ADMIN]);
        $card->activar();

        $this->assertEquals(60, $card->canjear(60, 999));
        $this->assertEquals(40, $card->fresh()->balance);
        // No se puede usar más de lo que queda
        $this->assertEquals(40, $card->canjear(500, 1000));
        $this->assertEquals(0, $card->fresh()->balance);

        $card->devolver(999);
        $this->assertEquals(60, $card->fresh()->balance);
    }

    #[Test]
    public function quien_emite_no_puede_autorizar_pero_otro_admin_si()
    {
        Notification::fake();
        $admin = $this->usuario('admin1@example.com', ['admin']);
        $otroAdmin = $this->usuario('admin2@example.com', ['admin']);
        $vendedor = $this->usuario('vendedor@example.com', ['vendedor']);

        $this->actingAs($admin)->post(route('tienda.admin.gift-card.store'), [
            'monto' => 100, 'recipient_name' => 'Marta', 'recipient_email' => 'marta@example.com', 'issue_reason' => 'Compensación por pedido dañado',
        ])->assertRedirect();
        $card = GiftCard::firstOrFail();
        $this->assertSame(GiftCard::PENDIENTE_AUTORIZACION, $card->status);

        // Quien la emitió necesita su contraseña para autorizarla
        $this->actingAs($admin)->post(route('tienda.admin.gift-card.approve', $card))->assertSessionHasErrors('password');
        $this->actingAs($vendedor)->post(route('tienda.admin.gift-card.approve', $card))->assertForbidden();
        $this->assertSame(GiftCard::PENDIENTE_AUTORIZACION, $card->fresh()->status);

        $this->actingAs($otroAdmin)->post(route('tienda.admin.gift-card.approve', $card))->assertRedirect();
        $card->refresh();
        $this->assertSame(GiftCard::ACTIVA, $card->status);
        $this->assertEquals(100, $card->balance);
        $this->assertSame($otroAdmin->id, (int) $card->approved_by);
    }

    #[Test]
    public function un_gerente_no_puede_autorizar_una_tarjeta_que_se_emitio_para_el()
    {
        $gerente = $this->usuario('gerente@example.com', ['gerente']);
        $card = GiftCard::create(['code' => GiftCard::generarCodigo(), 'initial_amount' => 100, 'balance' => 0, 'status' => GiftCard::PENDIENTE_AUTORIZACION, 'source' => GiftCard::ADMIN, 'issued_by' => $gerente->id, 'recipient_email' => 'gerente@example.com']);

        $this->actingAs($gerente)->post(route('tienda.admin.gift-card.approve', $card), ['password' => 'secreta123'])->assertForbidden();
    }

    #[Test]
    public function el_codigo_se_acepta_con_minusculas_y_espacios()
    {
        $card = GiftCard::create(['code' => 'BITY-7KQ2-M9XH-4RTP', 'initial_amount' => 50, 'balance' => 0, 'status' => GiftCard::PENDIENTE_AUTORIZACION, 'source' => GiftCard::ADMIN]);
        $card->activar();

        [$ok] = TarjetasRegalo::aplicar(' bity 7kq2 m9xh 4rtp ');
        $this->assertTrue($ok);
    }
}
