<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Notifications\ConfirmarCorreoNuevo;
use App\Notifications\CorreoCambiado;
use App\Support\Superusuario;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Konekt\Acl\Models\RoleProxy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Order\Models\OrderProxy;
use Vanilo\Payment\Factories\PaymentFactory;
use Vanilo\Payment\Models\PaymentMethod;
use Vanilo\Paypal\Models\Order as PaypalOrder;
use Vanilo\Paypal\Models\Payment as PaypalPayment;
use Vanilo\Paypal\Models\PaypalCaptureStatus;
use Vanilo\Paypal\Models\PaypalOrderStatus;
use Vanilo\Paypal\Repository\OrderRepository;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function usuario(string $email, ?string $rol = null): User
    {
        $u = User::create(['name' => 'Usuario ' . $email, 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => $rol ? 'admin' : 'client']);
        $u->email_verified_at = now();
        $u->save();
        if ($rol) {
            $u->assignRole(RoleProxy::where('name', $rol)->firstOrFail());
        }

        return $u->fresh();
    }

    private function tarjeta(array $mas = [], bool $activa = true): GiftCard
    {
        $c = GiftCard::create($mas + ['code' => GiftCard::generarCodigo(), 'initial_amount' => 100, 'balance' => 0, 'status' => GiftCard::PENDIENTE_PAGO, 'source' => GiftCard::COMPRA, 'recipient_name' => 'Victima', 'recipient_email' => 'victima@example.com']);
        if ($activa) {
            $c->activar();
        }

        return $c->fresh();
    }

    private function cambiarCorreo(User $u, string $correo)
    {
        return $this->actingAs($u->fresh())->put(route('profile.update'), ['firstname' => 'Ana', 'lastname' => 'P', 'email' => $correo, 'type' => 'individual']);
    }

    private function misTarjetas(User $u): string
    {
        return $this->actingAs($u->fresh())->get(route('home', ['section' => 'gift-cards']))->getContent()
            . $this->get(route('home', ['section' => 'orders']))->getContent() . $this->get(route('gift-cards.index'))->getContent();
    }

    // ---------------------------------------------------------------- 1. correo

    #[Test]
    public function cambiar_el_correo_al_de_otra_persona_no_da_acceso_a_su_tarjeta()
    {
        $c = $this->tarjeta();
        $a = $this->usuario('atacante@example.com');
        $this->cambiarCorreo($a, 'victima@example.com')->assertSessionHas('success');

        $this->assertSame('atacante@example.com', $a->fresh()->email);
        $this->assertSame('victima@example.com', $a->fresh()->pending_email);
        $this->assertStringNotContainsString($c->code, $this->misTarjetas($a));
        Notification::assertSentTo(new AnonymousNotifiable(), ConfirmarCorreoNuevo::class, fn ($n, $ch, $q) => $q->routes['mail'] === 'victima@example.com');
        // El enlace solo sirve con la sesión de quien lo pidió y con la firma correcta
        $this->get(route('email.change.confirm', ['id' => $a->id, 'hash' => sha1('victima@example.com')]))->assertForbidden();
        $otro = $this->usuario('otro@example.com');
        $this->actingAs($otro)->get(URL::temporarySignedRoute('email.change.confirm', now()->addHour(), ['id' => $a->id, 'hash' => sha1('victima@example.com')]))->assertSessionHas('error');
        $this->assertSame('otro@example.com', $otro->fresh()->email);
    }

    #[Test]
    public function al_confirmar_desde_el_correo_nuevo_se_cambia_y_se_avisa_al_anterior()
    {
        $u = $this->usuario('vieja@example.com');
        $this->cambiarCorreo($u, 'nueva@example.com');
        $url = URL::temporarySignedRoute('email.change.confirm', now()->addHour(), ['id' => $u->id, 'hash' => sha1('nueva@example.com')]);
        $this->actingAs($u->fresh())->get(route('home', ['section' => 'profile']))->assertSee('Falta confirmar tu correo nuevo');
        $this->get($url)->assertSessionHas('success');

        $u = $u->fresh();
        $this->assertSame('nueva@example.com', $u->email);
        $this->assertTrue($u->hasVerifiedEmail());
        $this->assertNull($u->pending_email);
        $this->assertSame('nueva@example.com', $u->customer->email);
        Notification::assertSentTo(new AnonymousNotifiable(), CorreoCambiado::class, fn ($n, $ch, $q) => $q->routes['mail'] === 'vieja@example.com');
        $this->actingAs($u)->get($url)->assertSessionHas('error'); // no se reutiliza
    }

    #[Test]
    public function el_cambio_de_correo_se_puede_cancelar_tiene_limite_y_no_pisa_a_otro_usuario()
    {
        $u = $this->usuario('vieja@example.com');
        $this->cambiarCorreo($u, 'nueva@example.com');
        $this->actingAs($u->fresh())->post(route('email.change.cancel'));
        $this->assertNull($u->fresh()->pending_email);

        $this->cambiarCorreo($u, 'nueva@example.com');
        $this->usuario('nueva@example.com');
        $this->actingAs($u->fresh())->get(URL::temporarySignedRoute('email.change.confirm', now()->addHour(), ['id' => $u->id, 'hash' => sha1('nueva@example.com')]))->assertSessionHas('error');
        $this->assertSame('vieja@example.com', $u->fresh()->email);

        foreach (range(1, 4) as $i) {
            $r = $this->cambiarCorreo($u, "spam$i@example.com");
        }
        $r->assertSessionHas('error');
    }

    #[Test]
    public function registrarse_con_el_correo_de_otro_sin_verificarlo_no_muestra_su_tarjeta()
    {
        $c = $this->tarjeta();
        $u = User::create(['name' => 'X', 'email' => 'victima@example.com', 'password' => bcrypt('secreta123'), 'type' => 'client']);
        $this->actingAs($u->fresh())->get(route('gift-cards.index'))->assertOk()->assertDontSee($c->code)->assertDontSee($c->codigoOculto());
    }

    #[Test]
    public function si_el_correo_se_cambia_desde_el_panel_hay_que_verificarlo_otra_vez()
    {
        $c = $this->tarjeta();
        $admin = $this->usuario('admin@example.com', 'admin');
        $this->actingAs($admin)->put(route('appshell.user.update', $admin), ['name' => $admin->name, 'email' => 'victima@example.com', 'type' => 'admin', 'is_active' => 1, 'roles' => ['admin' => 1]]);
        $this->assertSame('victima@example.com', $admin->fresh()->email);
        $this->assertFalse($admin->fresh()->hasVerifiedEmail());
        $this->actingAs($admin->fresh())->get(route('gift-cards.index'))->assertDontSee($c->code);
    }

    // ---------------------------------------------------------------- 2. PayPal

    private function pagoPaypal(float $monto = 200)
    {
        config(['vanilo.paypal.auto_capture_approved_orders' => true]);
        $m = PaymentMethod::create(['name' => 'PayPal', 'gateway' => 'paypal', 'is_enabled' => true]);
        $o = OrderProxy::create(['number' => 'PP-1', 'status' => 'pending', 'currency' => 'GTQ', 'ordered_at' => now()]);
        $o->items()->create(['product_type' => 'product', 'product_id' => 1, 'name' => 'x', 'quantity' => 1, 'price' => $monto]);
        $p = PaymentFactory::createFromPayable($o->fresh(), $m);
        $p->update(['remote_id' => 'PAYPALORDER1', 'currency' => 'GTQ']);

        return $p->fresh();
    }

    private function diceP(string $estado, array $cobros = [], ?string $custom = null)
    {
        $orden = new PaypalOrder('PAYPALORDER1', PaypalOrderStatus::create($estado), null, 200, 'GTQ');
        $orden->vaniloPaymentId = $custom;
        foreach ($cobros as [$st, $monto, $moneda]) {
            $orden->addPayment(new PaypalPayment('CAP1', PaypalCaptureStatus::create($st), $monto, $moneda, true));
        }

        return $orden;
    }

    private function aviso(string $evento = 'PAYMENT.CAPTURE.COMPLETED', string $id = 'PAYPALORDER1')
    {
        return $this->postJson(route('payment.paypal.webhook'), ['id' => 'WH', 'event_type' => $evento, 'resource' => ['id' => $id, 'status' => 'COMPLETED', 'amount' => ['value' => '200.00'], 'supplementary_data' => ['related_ids' => ['order_id' => $id]]]]);
    }

    #[Test]
    public function un_aviso_falso_de_paypal_no_marca_el_pago_como_pagado()
    {
        $p = $this->pagoPaypal();
        $this->mock(OrderRepository::class, fn ($m) => $m->shouldReceive('get')->andReturn($this->diceP('PAYER_ACTION_REQUIRED', [], $p->hash)));
        $this->aviso();
        $this->aviso('CUALQUIERA');
        $this->assertSame('pending', $p->fresh()->status->value());
        $this->assertEquals(0, (float) $p->fresh()->amount_paid);
    }

    #[Test]
    public function un_pago_real_se_registra_una_sola_vez()
    {
        $p = $this->pagoPaypal();
        $this->mock(OrderRepository::class, fn ($m) => $m->shouldReceive('get')->andReturn($this->diceP('COMPLETED', [['COMPLETED', 200, 'GTQ']], $p->hash)));
        $this->aviso()->assertOk();
        $this->aviso()->assertOk();
        $this->get(route('payment.paypal.return', ['token' => 'PAYPALORDER1']))->assertOk();
        $this->assertSame('paid', $p->fresh()->status->value());
        $this->assertEquals(200, (float) $p->fresh()->amount_paid);
    }

    public static function cobros(): array
    {
        return [
            'menos del total' => [[['COMPLETED', 1, 'GTQ']], 'partially_paid'],
            'otra moneda' => [[['COMPLETED', 200, 'JPY']], 'pending'],
            'rechazado' => [[['DECLINED', 200, 'GTQ']], 'declined'],
            'devuelto' => [[['REFUNDED', 200, 'GTQ']], 'refunded'],
        ];
    }

    #[Test]
    #[DataProvider('cobros')]
    public function el_estado_es_el_del_cobro_real(array $cobros, string $esperado)
    {
        $p = $this->pagoPaypal();
        $this->mock(OrderRepository::class, fn ($m) => $m->shouldReceive('get')->andReturn($this->diceP('COMPLETED', $cobros, $p->hash)));
        $this->aviso();
        $this->assertSame($esperado, $p->fresh()->status->value());
    }

    #[Test]
    public function al_aprobar_se_cobra_solo_si_paypal_dice_que_esta_aprobado()
    {
        $p = $this->pagoPaypal();
        $this->mock(OrderRepository::class, function ($m) use ($p) {
            $m->shouldReceive('get')->andReturn($this->diceP('APPROVED', [], $p->hash), $this->diceP('COMPLETED', [['COMPLETED', 200, 'GTQ']], $p->hash));
            $m->shouldReceive('capture')->once()->andReturnNull();
        });
        $this->aviso('CHECKOUT.ORDER.APPROVED')->assertOk();
        $this->assertSame('paid', $p->fresh()->status->value());
    }

    #[Test]
    public function una_orden_de_paypal_que_no_es_de_ese_pago_se_rechaza()
    {
        $p = $this->pagoPaypal();
        $p->update(['remote_id' => 'OTRAORDEN']);
        $this->mock(OrderRepository::class, fn ($m) => $m->shouldReceive('get')->andReturn($this->diceP('COMPLETED', [['COMPLETED', 200, 'GTQ']], $p->hash)));
        $this->aviso()->assertNotFound();
        $this->aviso('X', '../../v1/malo')->assertNotFound();
        $this->assertSame('pending', $p->fresh()->status->value());
    }

    // ---------------------------------------------------------------- 3. códigos

    public static function personal(): array
    {
        return array_map(fn ($r) => [$r], ['superusuario', 'admin', 'gerente', 'auxiliar', 'analista']);
    }

    #[Test]
    #[DataProvider('personal')]
    public function nadie_del_personal_ve_el_codigo_completo_ni_lo_puede_adivinar(string $rol)
    {
        $c = $this->tarjeta();
        $u = $this->usuario("$rol@example.com", $rol);
        $this->actingAs($u)->get(route('tienda.admin.gift-card.show', $c))->assertOk()->assertDontSee($c->code)->assertSee($c->codigoOculto());
        foreach ([substr($c->code, 0, 8), substr($c->code, 5, 3), substr($c->code, 5, 4) . '-'] as $parte) {
            $this->get(route('tienda.admin.gift-card.index', ['buscar' => $parte]))->assertOk()->assertDontSee($c->codigoOculto());
        }
        $this->get(route('tienda.admin.gift-card.index', ['buscar' => strtolower(substr($c->code, -4))]))->assertSee($c->codigoOculto());
        $this->get(route('tienda.admin.gift-card.index', ['buscar' => 'victima@']))->assertSee($c->codigoOculto());
    }

    #[Test]
    public function el_codigo_se_puede_reenviar_al_cliente()
    {
        $c = $this->tarjeta();
        $this->actingAs($this->usuario('a@example.com', 'analista'))->post(route('tienda.admin.gift-card.resend', $c))->assertForbidden();
        $this->actingAs($this->usuario('b@example.com', 'admin'))->post(route('tienda.admin.gift-card.resend', $c))->assertRedirect();
        Notification::assertSentTo(new AnonymousNotifiable(), \App\Notifications\TarjetaRegaloActivada::class, fn ($n, $ch, $q) => $q->routes['mail'] === 'victima@example.com');
        $this->get(route('tienda.admin.gift-card.show', $c))->assertSee('Código reenviado')->assertDontSee($c->code);
        $this->post(route('tienda.admin.gift-card.resend', $this->tarjeta([], false)))->assertStatus(422);
    }

    #[Test]
    public function quien_la_regala_no_ve_el_codigo_y_quien_la_recibe_si_pero_ya_pagada()
    {
        $compra = $this->usuario('compra@example.com');
        $recibe = $this->usuario('victima@example.com');
        $c = $this->tarjeta(['purchaser_id' => $compra->id], false);
        $this->assertStringNotContainsString($c->code, $this->misTarjetas($compra) . $this->misTarjetas($recibe));

        $c->activar();
        $html = $this->misTarjetas($compra);
        $this->assertStringNotContainsString($c->code, $html);
        $this->assertStringContainsString('el código solo lo ve Victima', $html);
        $this->assertStringContainsString($c->code, $this->misTarjetas($recibe));
    }

    #[Test]
    public function si_la_compra_es_para_si_misma_ve_su_codigo_ya_pagada()
    {
        $u = $this->usuario('ana@example.com');
        $c = $this->tarjeta(['purchaser_id' => $u->id, 'recipient_email' => 'ANA@example.com'], false);
        $this->assertStringNotContainsString($c->code, $this->misTarjetas($u));
        $c->activar();
        $this->assertStringContainsString($c->code, $this->misTarjetas($u));
    }

    #[Test]
    public function para_regalarla_hace_falta_el_correo_de_quien_la_recibe()
    {
        $u = $this->usuario('ana@example.com');
        $pago = PaymentMethod::create(['name' => 'Transferencia', 'gateway' => 'null', 'is_enabled' => true]);
        $d = ['monto' => 250, 'paymentMethod' => $pago->id];
        $this->actingAs($u)->post(route('gift-cards.review'), $d + ['recipient_name' => 'Jose Lopez'])->assertSessionHasErrors('recipient_email');
        $this->post(route('gift-cards.cart'), $d + ['recipient_name' => 'Jose Lopez'])->assertSessionHasErrors('recipient_email');
        $this->post(route('gift-cards.review'), $d + ['recipient_name' => 'Jose Lopez', 'recipient_email' => 'jose@example.com'])->assertOk();
        $this->post(route('gift-cards.review'), $d)->assertOk();
        $this->post(route('gift-cards.review'), $d + ['recipient_name' => mb_strtoupper($u->name)])->assertOk();
    }

    #[Test]
    public function el_codigo_no_queda_en_el_pedido_que_pago()
    {
        $c = $this->tarjeta();
        $o = OrderProxy::create(['number' => 'X-1', 'status' => 'pending', 'ordered_at' => now()]);
        $o->items()->create(['product_type' => 'product', 'product_id' => 999, 'name' => 'x', 'quantity' => 1, 'price' => 60]);
        session([\App\Support\TarjetasRegalo::SESION => [$c->code]]);
        \App\Support\TarjetasRegalo::canjearEnPedido($o->fresh());
        $this->assertSame(1, \DB::table('adjustments')->where('adjustable_id', $o->id)->count());
        $this->assertSame(0, \DB::table('adjustments')->where('origin', $c->code)->orWhere('title', 'like', "%{$c->code}%")->count());
    }

    // ---------------------------------------------------------------- 4. superusuario

    #[Test]
    public function un_admin_no_puede_hacerse_superusuario_ni_cambiar_roles()
    {
        $admin = $this->usuario('admin@example.com', 'admin');
        $super = $this->usuario('super@example.com', Superusuario::ROL);
        $cliente = $this->usuario('cliente@example.com');
        $id = fn ($r) => RoleProxy::where('name', $r)->value('id');
        $datos = fn (User $u, array $roles, array $mas = []) => $mas + ['name' => $u->name, 'email' => $u->email, 'type' => 'admin', 'is_active' => 1, 'roles' => $roles];
        $this->actingAs($admin);

        foreach ([['superusuario' => 1, 'admin' => 1], [$id('superusuario') => 1], ['admin' => 1, 'gerente' => 1], []] as $roles) {
            $this->put(route('appshell.user.update', $admin), $datos($admin, $roles))->assertForbidden();
        }
        $this->put(route('appshell.user.update', $cliente), $datos($cliente, ['gerente' => 1]))->assertForbidden();
        $this->post(route('appshell.user.store'), ['name' => 'Nuevo', 'email' => 'n@example.com', 'password' => 'clave12345', 'type' => 'admin', 'roles' => ['superusuario' => 1]])->assertForbidden();
        $this->post(route('appshell.invitation.store'), ['name' => 'Nuevo', 'email' => 'n@example.com', 'type' => 'admin', 'roles' => ['superusuario' => 1]])->assertForbidden();
        $this->put(route('appshell.role.update', RoleProxy::where('name', 'admin')->first()), ['name' => 'admin', 'permissions' => ['delete gift cards' => 1]])->assertForbidden();
        $this->post(route('appshell.role.store'), ['name' => 'otro'])->assertForbidden();
        $this->delete(route('appshell.role.destroy', RoleProxy::where('name', 'analista')->first()))->assertForbidden();

        $this->put(route('appshell.user.update', $super), $datos($super, ['superusuario' => 1], ['password' => 'robada12345']))->assertForbidden();
        $this->post(route('appshell.user.inactivate', $super))->assertForbidden();
        $this->delete(route('appshell.user.destroy', $super))->assertForbidden();

        $this->assertFalse($admin->fresh()->hasRole('superusuario'));
        $this->assertTrue(Hash::check('secreta123', $super->fresh()->password));
        $this->assertFalse(User::where('email', 'n@example.com')->exists());
        $this->assertTrue(RoleProxy::where('name', 'analista')->exists());
    }

    #[Test]
    public function el_admin_si_puede_editar_usuarios_sin_cambiar_sus_roles()
    {
        $admin = $this->usuario('admin@example.com', 'admin');
        $aux = $this->usuario('aux@example.com', 'auxiliar');
        $this->actingAs($admin)->put(route('appshell.user.update', $aux), ['name' => 'Nombre Nuevo', 'email' => $aux->email, 'type' => 'admin', 'is_active' => 1, 'roles' => ['auxiliar' => 1]])->assertRedirect();
        $this->assertSame('Nombre Nuevo', $aux->fresh()->name);
        $this->assertTrue($aux->fresh()->hasRole('auxiliar'));
        $this->post(route('appshell.user.store'), ['name' => 'Sin Rol', 'email' => 's@example.com', 'password' => 'clave12345', 'type' => 'client'])->assertRedirect();
        $this->assertTrue(User::where('email', 's@example.com')->exists());
    }

    #[Test]
    public function el_superusuario_si_puede_todo_eso()
    {
        $super = $this->usuario('super@example.com', Superusuario::ROL);
        $u = $this->usuario('aux@example.com', 'auxiliar');
        $this->actingAs($super)->put(route('appshell.user.update', $u), ['name' => $u->name, 'email' => $u->email, 'type' => 'admin', 'is_active' => 1, 'roles' => ['admin' => 1]])->assertRedirect();
        $this->assertTrue($u->fresh()->hasRole('admin'));
        $this->put(route('appshell.role.update', RoleProxy::where('name', 'analista')->first()), ['name' => 'analista', 'permissions' => ['list orders' => 1]])->assertRedirect();
    }

    // ---------------------------------------------------------------- 5. desactivados

    #[Test]
    public function un_usuario_desactivado_no_entra_y_pierde_su_sesion()
    {
        $u = $this->usuario('baja@example.com', 'admin');
        $this->actingAs($u)->get(route('vanilo.admin.order.index'))->assertOk();

        $u->forceFill(['is_active' => false])->save();
        $this->actingAs($u->fresh())->get(route('vanilo.admin.order.index'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->post('/login', ['email' => 'baja@example.com', 'password' => 'secreta123'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $u->forceFill(['is_active' => true])->save();
        $this->post('/login', ['email' => 'baja@example.com', 'password' => 'secreta123']);
        $this->assertTrue(Auth::check());
    }
}
