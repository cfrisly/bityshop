<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Models\PaymentReceipt;
use App\Notifications\TarjetaPendienteAutorizacion;
use App\Notifications\TarjetaRegaloActivada;
use App\Support\Superusuario;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Konekt\Acl\Models\RoleProxy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Order\Models\OrderProxy;
use Vanilo\Payment\Models\PaymentMethod;

/** Nadie puede autorizarse una tarjeta: ni quien la emite ni quien la compra. Basta con dos personas distintas */
class GiftCardApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
    }

    private function usuario(string $email, ?string $rol = null): User
    {
        $u = User::create(['name' => 'Usuario ' . $email, 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => $rol ? 'admin' : 'client']);
        $u->email_verified_at = now();
        $u->save();
        if ($rol) {
            $u->assignRole(RoleProxy::firstOrCreate(['name' => $rol]));
        }

        return $u;
    }

    private function emitir(User $quien, string $para = 'cliente@example.com')
    {
        return $this->actingAs($quien)->post(route('tienda.admin.gift-card.store'), [
            'monto' => 100, 'recipient_name' => 'Cliente', 'recipient_email' => $para, 'issue_reason' => 'Compensación por pedido dañado',
        ]);
    }

    private function comprar(User $quien, string $para = '')
    {
        $pago = PaymentMethod::create(['name' => 'Transferencia', 'gateway' => 'null', 'is_enabled' => true]);
        $this->actingAs($quien)->followingRedirects()->post(route('gift-cards.buy'), ['confirmado' => 1, 'monto' => 250, 'recipient_email' => $para, 'paymentMethod' => $pago->id])->assertOk();

        return GiftCard::firstOrFail();
    }

    public static function roles(): array
    {
        return ['superusuario' => [Superusuario::ROL], 'admin' => ['admin']];
    }

    #[Test]
    #[DataProvider('roles')]
    public function otra_persona_la_autoriza_sin_contrasena(string $rol)
    {
        $emisor = $this->usuario('emisor@example.com', $rol);
        $otro = $this->usuario('otro@example.com', $rol);
        $this->emitir($emisor)->assertRedirect();
        $card = GiftCard::firstOrFail();

        $this->actingAs($otro)->get(route('tienda.admin.gift-card.show', $card))->assertOk()->assertSee('Autorizar y enviar')->assertDontSee('password-autorizar');
        $this->actingAs($otro)->post(route('tienda.admin.gift-card.approve', $card))->assertRedirect();
        $this->assertTrue($card->fresh()->sePuedeUsar());
        $this->assertSame($otro->id, (int) $card->fresh()->approved_by);
    }

    #[Test]
    #[DataProvider('roles')]
    public function quien_emite_para_otra_persona_la_autoriza_con_su_contrasena(string $rol)
    {
        $emisor = $this->usuario('emisor@example.com', $rol);
        $this->emitir($emisor)->assertRedirect();
        $card = GiftCard::firstOrFail();
        $show = route('tienda.admin.gift-card.show', $card);

        $this->actingAs($emisor)->get($show)->assertOk()->assertSee('Autorizar y enviar')->assertSee('password-autorizar', false);

        // Sin contraseña o con una equivocada no se autoriza ni se envía nada
        $this->from($show)->post(route('tienda.admin.gift-card.approve', $card))->assertRedirect($show)->assertSessionHasErrors('password');
        $this->from($show)->post(route('tienda.admin.gift-card.approve', $card), ['password' => 'otra-cosa'])->assertRedirect($show)->assertSessionHasErrors('password');
        $this->assertSame(GiftCard::PENDIENTE_AUTORIZACION, $card->fresh()->status);

        $this->from($show)->post(route('tienda.admin.gift-card.approve', $card), ['password' => 'secreta123'])->assertRedirect($show)->assertSessionHasNoErrors();
        $card->refresh();
        $this->assertTrue($card->sePuedeUsar());
        $this->assertSame($emisor->id, (int) $card->approved_by);
        $this->assertStringContainsString('confirmó su contraseña', $card->transactions()->latest('id')->first()->note);
    }

    #[Test]
    public function demasiados_intentos_de_contrasena_se_bloquean_un_rato()
    {
        $emisor = $this->usuario('emisor@example.com', 'admin');
        $this->emitir($emisor)->assertRedirect();
        $card = GiftCard::firstOrFail();

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($emisor)->post(route('tienda.admin.gift-card.approve', $card), ['password' => 'mal' . $i])->assertSessionHasErrors('password');
        }
        // Ni la contraseña correcta pasa mientras dura el bloqueo
        $this->actingAs($emisor)->post(route('tienda.admin.gift-card.approve', $card), ['password' => 'secreta123'])->assertSessionHasErrors('password');
        $this->assertSame(GiftCard::PENDIENTE_AUTORIZACION, $card->fresh()->status);
    }

    #[Test]
    #[DataProvider('roles')]
    public function una_tarjeta_para_uno_mismo_la_tiene_que_autorizar_otra_persona(string $rol)
    {
        $emisor = $this->usuario('emisor@example.com', $rol);
        $otro = $this->usuario('otro@example.com', $rol);
        $this->emitir($emisor, 'EMISOR@example.com')->assertRedirect()->assertSessionHasNoErrors();
        $card = GiftCard::firstOrFail();
        $this->assertSame(GiftCard::PENDIENTE_AUTORIZACION, $card->status);

        // Ni con su contraseña: es para él
        $this->actingAs($emisor)->get(route('tienda.admin.gift-card.show', $card))->assertOk()->assertDontSee('Autorizar y enviar')->assertSee('Esta tarjeta es para ti');
        $this->actingAs($emisor)->post(route('tienda.admin.gift-card.approve', $card), ['password' => 'secreta123'])->assertForbidden();
        $this->assertSame(GiftCard::PENDIENTE_AUTORIZACION, $card->fresh()->status);

        $this->actingAs($otro)->post(route('tienda.admin.gift-card.approve', $card))->assertRedirect();
        $this->assertSame($otro->id, (int) $card->fresh()->approved_by);
    }

    #[Test]
    public function dos_superusuarios_se_autorizan_entre_si_sin_una_tercera_persona()
    {
        $frisly = $this->usuario('frisly@example.com', Superusuario::ROL);
        $super = $this->usuario('super@example.com', Superusuario::ROL);

        foreach ([[$frisly, $super], [$super, $frisly]] as [$emite, $recibe]) {
            $this->emitir($emite, $recibe->email)->assertRedirect();
            $card = GiftCard::latest('id')->firstOrFail();
            Notification::assertSentTo($recibe, TarjetaPendienteAutorizacion::class);

            // Sin su contraseña, quien la emitió no la autoriza
            $this->actingAs($emite)->post(route('tienda.admin.gift-card.approve', $card))->assertSessionHasErrors('password');
            $this->assertSame(GiftCard::PENDIENTE_AUTORIZACION, $card->fresh()->status);
            $this->actingAs($recibe)->post(route('tienda.admin.gift-card.approve', $card))->assertRedirect();
            $this->assertTrue($card->fresh()->sePuedeUsar());
            $this->assertSame($recibe->id, (int) $card->fresh()->approved_by);
        }
    }

    #[Test]
    public function quien_compra_no_la_activa_completando_su_propio_pedido()
    {
        $super = $this->usuario('super@example.com', Superusuario::ROL);
        $otro = $this->usuario('otro@example.com', Superusuario::ROL);
        $card = $this->comprar($super);

        $this->actingAs($super)->put(route('vanilo.admin.order.update', $card->order_id), ['status' => 'completed'])->assertRedirect();
        $this->assertSame('completed', OrderProxy::find($card->order_id)->status->value());
        $this->assertSame(GiftCard::PENDIENTE_AUTORIZACION, $card->fresh()->status);
        $this->assertFalse($card->fresh()->sePuedeUsar());
        Notification::assertSentTo($otro, TarjetaPendienteAutorizacion::class);
        Notification::assertNotSentTo($super, TarjetaPendienteAutorizacion::class);

        $this->actingAs($super)->post(route('tienda.admin.gift-card.approve', $card))->assertForbidden();
        // Repetir el cambio de estado tampoco la activa
        $this->actingAs($super)->put(route('vanilo.admin.order.update', $card->order_id), ['status' => 'pending']);
        $this->actingAs($super)->put(route('vanilo.admin.order.update', $card->order_id), ['status' => 'completed']);
        $this->assertFalse($card->fresh()->sePuedeUsar());

        $this->actingAs($otro)->post(route('tienda.admin.gift-card.approve', $card))->assertRedirect();
        $this->assertTrue($card->fresh()->sePuedeUsar());
        Notification::assertSentOnDemand(TarjetaRegaloActivada::class);
    }

    #[Test]
    public function quien_compra_no_la_activa_aceptando_su_propio_comprobante()
    {
        $super = $this->usuario('super@example.com', Superusuario::ROL);
        $card = $this->comprar($super);
        $this->actingAs($super)->post(route('orders.receipt.store', $card->order_id), ['comprobante' => UploadedFile::fake()->image('b.jpg'), 'reference' => '1'])->assertSessionHas('success');
        $this->actingAs($super)->post(route('tienda.admin.receipt.accept', PaymentReceipt::firstOrFail()));
        $this->assertFalse($card->fresh()->sePuedeUsar());
    }

    #[Test]
    public function quien_recibe_una_tarjeta_que_compro_otra_persona_puede_confirmar_el_pago()
    {
        $cliente = $this->usuario('cliente@example.com');
        $super = $this->usuario('super@example.com', Superusuario::ROL);
        $card = $this->comprar($cliente, 'super@example.com');
        $this->actingAs($super)->put(route('vanilo.admin.order.update', $card->order_id), ['status' => 'completed']);
        $this->assertTrue($card->fresh()->sePuedeUsar());
    }

    #[Test]
    public function si_otra_persona_confirma_el_pago_se_activa_como_siempre()
    {
        $super = $this->usuario('super@example.com', Superusuario::ROL);
        $otro = $this->usuario('otro@example.com', Superusuario::ROL);
        $card = $this->comprar($super);
        $this->actingAs($otro)->put(route('vanilo.admin.order.update', $card->order_id), ['status' => 'completed']);
        $this->assertTrue($card->fresh()->sePuedeUsar());
    }

    #[Test]
    public function si_se_cancela_el_pedido_la_tarjeta_por_autorizar_tambien_se_cancela()
    {
        $super = $this->usuario('super@example.com', Superusuario::ROL);
        $card = $this->comprar($super);
        $this->actingAs($super)->put(route('vanilo.admin.order.update', $card->order_id), ['status' => 'completed']);
        $this->actingAs($super)->put(route('vanilo.admin.order.update', $card->order_id), ['status' => 'cancelled']);
        $this->assertSame(GiftCard::CANCELADA, $card->fresh()->status);
    }

    #[Test]
    public function al_emitir_se_puede_elegir_a_cualquier_usuario_registrado_incluido_uno_mismo()
    {
        $this->usuario('cliente@example.com');
        $super = $this->usuario('super@example.com', Superusuario::ROL);
        $this->actingAs($super)->get(route('tienda.admin.gift-card.create'))->assertOk()
            ->assertSee('value="cliente@example.com"', false)
            ->assertSee('value="super@example.com"', false);

        $this->emitir($super, 'cliente@example.com')->assertRedirect();
        $this->assertSame('cliente@example.com', GiftCard::firstOrFail()->recipient_email);
    }

    #[Test]
    public function presionar_emitir_varias_veces_crea_una_sola_tarjeta()
    {
        $emisor = $this->usuario('emisor@example.com', 'admin');
        $otro = $this->usuario('otro@example.com', 'admin');

        // Tres clics seguidos en «Emitir» con los mismos datos
        $this->emitir($emisor)->assertRedirect();
        $card = GiftCard::firstOrFail();
        $this->emitir($emisor)->assertRedirect(route('tienda.admin.gift-card.show', $card))->assertSessionHas('flash_notification');
        $this->emitir($emisor)->assertRedirect(route('tienda.admin.gift-card.show', $card));
        $this->assertSame(1, GiftCard::count(), 'una sola tarjeta, con un solo código');
        Notification::assertSentTimes(\App\Notifications\TarjetaPendienteAutorizacion::class, 1);

        // Otra persona o la misma persona para otro destinatario sí crea otra
        $this->emitir($emisor, 'otra@example.com')->assertRedirect();
        $this->assertSame(2, GiftCard::count());

        // Pasados los minutos de protección se puede emitir una igual a propósito
        $this->travel(\App\Http\Controllers\Admin\GiftCardController::MINUTOS_REPETIDA + 1)->minutes();
        $this->emitir($emisor)->assertRedirect();
        $this->assertSame(3, GiftCard::count());

        // Autorizar dos veces: se activa una vez, sin error y con un solo correo al cliente
        $this->actingAs($otro)->post(route('tienda.admin.gift-card.approve', $card))->assertRedirect(route('tienda.admin.gift-card.show', $card));
        $this->actingAs($otro)->post(route('tienda.admin.gift-card.approve', $card))->assertRedirect(route('tienda.admin.gift-card.show', $card));
        $this->assertSame(GiftCard::ACTIVA, $card->fresh()->status);
        $this->assertSame(1, $card->transactions()->where('type', 'issue')->count());
        Notification::assertSentOnDemandTimes(\App\Notifications\TarjetaRegaloActivada::class, 1);

        $html = $this->actingAs($emisor)->get(route('tienda.admin.gift-card.create'))->getContent();
        $this->assertStringContainsString('data-un-solo-envio', $html);
    }
}
