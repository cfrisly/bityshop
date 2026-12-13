<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Support\Superusuario;
use App\Support\TarjetasRegalo;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CambiaEstadoPedido;
use Tests\TestCase;
use Vanilo\Foundation\Models\Product;
use Vanilo\Order\Models\OrderProxy;
use Vanilo\Payment\Models\PaymentMethod;

class SecurityMediumTest extends TestCase
{
    use CambiaEstadoPedido;
    use RefreshDatabase;

    private User $cliente;
    private User $super;
    private PaymentMethod $pago;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->cliente = $this->usuario('ana@example.com');
        $this->super = $this->usuario('super@example.com', Superusuario::ROL);
        $this->pago = PaymentMethod::create(['name' => 'Transferencia', 'gateway' => 'null', 'is_enabled' => true]);
        $this->actingAs($this->cliente);
    }

    private function usuario(string $email, ?string $rol = null): User
    {
        $u = User::create(['name' => 'Ana', 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => $rol ? 'admin' : 'client']);
        $u->email_verified_at = now();
        $u->save();
        if ($rol) {
            $u->assignRole($rol);
        }

        return $u->fresh();
    }

    private function comprar(): GiftCard
    {
        $this->actingAs($this->cliente)->post(route('gift-cards.buy'), ['confirmado' => 1, 'monto' => 250, 'paymentMethod' => $this->pago->id]);

        return GiftCard::latest('id')->firstOrFail();
    }

    private function estado(GiftCard $c, string $estado): GiftCard
    {
        $this->actingAs($this->super);
        $this->cambiarEstado($c->order_id, $estado);

        return $c->fresh();
    }

    private function tarjeta(float $monto): GiftCard
    {
        $c = GiftCard::create(['code' => GiftCard::generarCodigo(), 'initial_amount' => $monto, 'balance' => 0, 'status' => GiftCard::PENDIENTE_PAGO, 'source' => GiftCard::COMPRA, 'recipient_email' => 'ana@example.com']);
        $c->activar();

        return $c->fresh();
    }

    private function producto(float $precio): void
    {
        $p = Product::create(['name' => 'Reloj', 'sku' => "R-$precio", 'stock' => 10, 'state' => 'active', 'price' => $precio]);
        $this->post(route('cart.add', $p));
    }

    private function pagar($metodo)
    {
        if (!DB::table('countries')->where('id', 'GT')->exists()) {
            DB::table('countries')->insert(['id' => 'GT', 'name' => 'Guatemala', 'phonecode' => 502, 'is_eu_member' => false]);
        }
        $depto = DB::table('provinces')->where('country_id', 'GT')->value('id')
            ?? DB::table('provinces')->insertGetId(['country_id' => 'GT', 'type' => 'department', 'code' => 'GU', 'name' => 'Guatemala']);

        return $this->post(route('checkout.submit'), [
            'billpayer' => ['firstname' => 'Ana', 'lastname' => 'Pérez', 'email' => 'ana@example.com', 'address' => ['address' => '5a calle', 'city' => 'Guatemala', 'country_id' => 'GT', 'province_id' => $depto]],
            'ship_to_billing_address' => 1,
            'paymentMethod' => $metodo,
        ]);
    }

    // ---------------------------------------------------------------- 6

    #[Test]
    public function al_cancelar_un_pedido_pagado_su_tarjeta_deja_de_servir()
    {
        $c = $this->estado($this->comprar(), 'completed');
        $this->assertTrue($c->sePuedeUsar());
        $c = $this->estado($c, 'cancelled');
        $this->assertFalse($c->sePuedeUsar());
        $this->assertSame(GiftCard::CANCELADA, $c->status);
        $this->assertEquals(0, $c->balance);
        $this->assertSame('order_cancel', $c->transactions()->first()->type);
        $this->assertEquals(-250, $c->transactions()->first()->amount);
    }

    #[Test]
    public function si_ya_se_habia_usado_una_parte_se_anula_el_resto_y_se_avisa()
    {
        $c = $this->estado($this->comprar(), 'completed');
        $c->canjear(100, 9999);
        $c = $this->estado($c, 'cancelled');
        $this->assertEquals(0, $c->balance);
        $this->assertStringContainsString('ya se habían usado Q100.00', json_encode(session('flash_notification'), JSON_UNESCAPED_UNICODE));
        // Si después se cancela la compra en que se usó, no recupera saldo
        $c->devolver(9999);
        $this->assertEquals(0, $c->fresh()->balance);
        // Y al reactivar el pedido no se vuelve a dar el monto completo
        $this->assertSame(GiftCard::CANCELADA, $this->estado($c, 'pending')->status);
        $this->assertFalse($this->estado($c, 'completed')->sePuedeUsar());
    }

    #[Test]
    public function si_se_reactiva_el_pedido_la_tarjeta_sin_usar_se_recupera()
    {
        foreach ([null, 'completed'] as $antes) {
            $c = $this->comprar();
            if ($antes) {
                $c = $this->estado($c, $antes);
            }
            $c = $this->estado($c, 'cancelled');
            $c = $this->estado($c, 'pending');
            $this->assertSame(GiftCard::PENDIENTE_PAGO, $c->status);
            $c = $this->estado($c, 'completed');
            $this->assertTrue($c->sePuedeUsar());
            $this->assertEquals(250, $c->balance);
        }
        // Directo de cancelado a completado
        $c = $this->estado($this->estado($this->comprar(), 'cancelled'), 'completed');
        $this->assertTrue($c->sePuedeUsar());
    }

    #[Test]
    public function una_tarjeta_anulada_a_mano_no_se_recupera_al_reactivar_el_pedido()
    {
        $c = $this->estado($this->comprar(), 'completed');
        $this->actingAs($this->super)->post(route('tienda.admin.gift-card.cancel', $c), ['nota' => 'Fraude']);
        $this->estado($c, 'cancelled');
        $this->assertSame(GiftCard::CANCELADA, $this->estado($c, 'completed')->status);
    }

    // ---------------------------------------------------------------- 7

    #[Test]
    public function solo_se_aceptan_formas_de_pago_activas()
    {
        $des = PaymentMethod::create(['name' => 'Desactivada', 'gateway' => 'null', 'is_enabled' => false]);
        $this->producto(100);
        foreach ([$des->id, 99999, 'x', ['a']] as $malo) {
            $this->pagar($malo)->assertSessionHasErrors('paymentMethod');
        }
        $this->assertSame(0, OrderProxy::count());
        $this->pagar($this->pago->id)->assertRedirectContains('/gracias/');
    }

    // ---------------------------------------------------------------- 8

    #[Test]
    public function una_tarjeta_no_se_paga_con_otra_tarjeta()
    {
        $vieja = $this->tarjeta(500);
        $this->post(route('gift-cards.cart'), ['monto' => 250]);
        $this->post(route('cart.giftcard.apply'), ['tarjeta' => $vieja->code]);
        $this->get(route('cart.show'))->assertOk()->assertSee('no se pueden pagar con otra tarjeta de regalo')->assertSee('No se puede usar en esta compra')->assertDontSee('Tu tarjeta cubre');
        $this->get(route('checkout.show'))->assertOk()->assertSee('data-no-pagable="250"', false);
        $this->pagar($this->pago->id)->assertRedirectContains('/gracias/');
        $this->assertEquals(250, (float) OrderProxy::firstOrFail()->total());
        $this->assertEquals(500, $vieja->fresh()->balance);
    }

    #[Test]
    public function con_productos_y_tarjeta_solo_se_pagan_los_productos()
    {
        $vieja = $this->tarjeta(500);
        $this->producto(80);
        $this->post(route('gift-cards.cart'), ['monto' => 250]);
        $this->post(route('cart.giftcard.apply'), ['tarjeta' => $vieja->code]);
        $this->get(route('cart.show'))->assertOk()->assertSee('Q420.00')->assertSee('Tu tarjeta cubre todos tus productos');
        $this->pagar($this->pago->id)->assertRedirectContains('/gracias/');
        $this->assertEquals(250, (float) OrderProxy::firstOrFail()->total());
        $this->assertEquals(420, $vieja->fresh()->balance);
    }

    // ---------------------------------------------------------------- 9

    #[Test]
    public function despues_de_diez_codigos_malos_se_bloquea_por_un_rato()
    {
        $buena = $this->tarjeta(100);
        foreach (range(1, 10) as $i) {
            $this->post(route('cart.giftcard.apply'), ['tarjeta' => "BITY-AAAA-BBBB-$i"])->assertSessionHas('tarjeta_error', 'No encontramos una tarjeta de regalo con ese código.');
        }
        // Ni el código bueno, ni por la consulta de saldo
        $r = $this->post(route('cart.giftcard.apply'), ['tarjeta' => $buena->code]);
        $this->assertStringContainsString('Demasiados intentos', session('tarjeta_error'));
        $this->get(route('gift-cards.balance', ['codigo' => $buena->code]));
        $this->assertStringContainsString('Demasiados intentos', session('saldo_bloqueo'));
        $this->assertTrue(TarjetasRegalo::aplicadas()->isEmpty());

        $this->travel(61)->seconds();
        $this->post(route('cart.giftcard.apply'), ['tarjeta' => $buena->code])->assertSessionHas('tarjeta_ok');
    }

    #[Test]
    public function los_codigos_buenos_no_cuentan_como_intentos()
    {
        $c = $this->tarjeta(100);
        foreach (range(1, 15) as $i) {
            $this->post(route('cart.giftcard.apply'), ['tarjeta' => $c->code])->assertSessionHas('tarjeta_ok');
        }
    }

    #[Test]
    public function tampoco_se_puede_adivinar_de_a_pocos()
    {
        foreach (range(1, 40) as $i) {
            $this->post(route('cart.giftcard.apply'), ['tarjeta' => "BITY-AAAA-BBBB-$i"]);
            $this->travel(7)->seconds();
        }
        $this->travel(61)->seconds();
        $this->post(route('cart.giftcard.apply'), ['tarjeta' => 'BITY-AAAA-BBBB-99']);
        $this->assertStringContainsString('Demasiados intentos', session('tarjeta_error'));
    }
}
