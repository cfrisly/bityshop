<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Support\TarjetasRegalo;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Foundation\Models\Product;
use Vanilo\Order\Models\OrderProxy;
use Vanilo\Payment\Models\PaymentMethod;
use Vanilo\Product\Models\ProductState;

/** El cliente elige cuánto usar de su tarjeta de regalo y guarda el resto */
class GiftCardPartialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $u = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => bcrypt('secreta123'), 'type' => 'client']);
        $u->email_verified_at = now();
        $u->save();
        $this->actingAs($u);
    }

    private function tarjeta(string $fin, float $monto): GiftCard
    {
        $c = GiftCard::create(['code' => "BITY-AAAA-BBBB-$fin", 'initial_amount' => $monto, 'balance' => 0, 'status' => GiftCard::PENDIENTE_PAGO, 'source' => GiftCard::COMPRA, 'recipient_email' => 'ana@example.com']);
        $c->activar();
        $this->post(route('cart.giftcard.apply'), ['tarjeta' => $c->code]);

        return $c;
    }

    private function carrito(float $precio): void
    {
        $p = Product::create(['name' => 'Reloj', 'sku' => "R-$precio", 'stock' => 100, 'state' => ProductState::ACTIVE(), 'price' => $precio]);
        $this->post(route('cart.add', $p));
    }

    private function usar(GiftCard $c, $monto)
    {
        return $this->post(route('cart.giftcard.amount', $c->code), ['monto' => $monto]);
    }

    private function pagar()
    {
        if (!DB::table('countries')->where('id', 'GT')->exists()) {
            DB::table('countries')->insert(['id' => 'GT', 'name' => 'Guatemala', 'phonecode' => 502, 'is_eu_member' => false]);
        }
        $depto = DB::table('provinces')->where('country_id', 'GT')->value('id')
            ?? DB::table('provinces')->insertGetId(['country_id' => 'GT', 'type' => 'department', 'code' => 'GU', 'name' => 'Guatemala']);
        $this->followingRedirects()->post(route('checkout.submit'), [
            'billpayer' => ['firstname' => 'Ana', 'lastname' => 'Pérez', 'email' => 'ana@example.com', 'address' => ['address' => '5a calle', 'city' => 'Guatemala', 'country_id' => 'GT', 'province_id' => $depto]],
            'ship_to_billing_address' => 1,
            'paymentMethod' => PaymentMethod::create(['name' => 'Pago contra entrega', 'gateway' => 'null', 'is_enabled' => true])->id,
        ])->assertOk();

        return OrderProxy::latest('id')->firstOrFail();
    }

    #[Test]
    public function sin_elegir_monto_se_usa_lo_maximo_como_siempre()
    {
        $this->carrito(400);
        $c = $this->tarjeta('CCC1', 250);
        $this->get(route('cart.show'))->assertSee('Estás aprovechando todo tu saldo')->assertSee('¿Prefieres usar solo una parte?')->assertSee('value="250.00"', false)->assertDontSee('Aprovechar todo mi saldo');
        $this->assertEquals(150, (float) $this->pagar()->total());
        $this->assertEquals(0, $c->fresh()->balance);
    }

    #[Test]
    public function puede_usar_una_parte_y_guardar_el_resto()
    {
        $this->carrito(400);
        $c = $this->tarjeta('CCC1', 250);
        $this->usar($c, 100)->assertRedirect(route('cart.show'))->assertSessionHas('tarjeta_monto_ok');

        $this->get(route('cart.show'))->assertOk()->assertSee('value="100.00"', false)->assertSee('Q150.00')->assertSee('Aprovechar todo mi saldo (Q250.00)')->assertSee('¿Cuánto quieres usar?');
        $this->get(route('checkout.show'))->assertOk()->assertSee('data-tarjeta="100"', false);

        $order = $this->pagar();
        $this->assertEquals(300, (float) $order->total());
        $this->assertEquals(150, $c->fresh()->balance);

        // Lo elegido no se arrastra a la siguiente compra
        $this->assertNull(session(TarjetasRegalo::SESION_MONTOS));

        // Al cancelar regresa solo lo usado
        $this->post(route('orders.cancel', $order->id));
        $this->assertEquals(250, $c->fresh()->balance);
    }

    #[Test]
    public function puede_volver_a_usar_lo_maximo()
    {
        $this->carrito(400);
        $c = $this->tarjeta('CCC1', 250);
        $this->usar($c, 100);
        $this->post(route('cart.giftcard.amount', $c->code), ['monto' => 100, 'maximo' => 1]);
        $this->assertEquals(250, TarjetasRegalo::descuentoPara(400));
        $this->usar($c, 100);
        $this->usar($c, ''); // vacío también es lo máximo
        $this->assertEquals(250, TarjetasRegalo::descuentoPara(400));
    }

    #[Test]
    public function no_puede_usar_mas_que_el_saldo_ni_montos_invalidos()
    {
        $this->carrito(400);
        $c = $this->tarjeta('CCC1', 250);
        foreach ([250.01, 9999, 0, -50] as $monto) {
            $this->usar($c, $monto)->assertSessionHas('tarjeta_monto_error');
        }
        $this->usar($c, 'abc')->assertSessionHasErrors('monto');
        $this->assertNull(TarjetasRegalo::montoElegido($c));
    }

    #[Test]
    public function nunca_se_usa_mas_que_el_total_de_la_compra()
    {
        $this->carrito(80);
        $c = $this->tarjeta('CCC1', 250);
        $this->get(route('cart.show'))->assertSee('Tu tarjeta cubre toda tu compra');
        $this->usar($c, 50);
        $this->get(route('cart.show'))->assertSee('Pagar toda mi compra con esta tarjeta');
        $this->usar($c, 200);
        $this->assertEquals(0, (float) $this->pagar()->total());
        $this->assertEquals(170, $c->fresh()->balance);
    }

    #[Test]
    public function elige_el_monto_de_cada_tarjeta()
    {
        $this->carrito(400);
        $a = $this->tarjeta('CCC2', 250);
        $b = $this->tarjeta('CCC1', 100);
        $this->usar($a, 50);
        $this->usar($b, 30.5);
        $this->assertEquals(319.5, (float) $this->pagar()->total());
        $this->assertEquals(200, $a->fresh()->balance);
        $this->assertEquals(69.5, $b->fresh()->balance);
    }

    #[Test]
    public function solo_se_elige_monto_de_tarjetas_aplicadas_y_al_quitarla_se_olvida()
    {
        $this->carrito(400);
        $ajena = GiftCard::create(['code' => 'BITY-ZZZZ-ZZZZ-ZZZZ', 'initial_amount' => 500, 'balance' => 0, 'status' => GiftCard::PENDIENTE_PAGO, 'source' => GiftCard::COMPRA]);
        $ajena->activar();
        $this->usar($ajena, 10)->assertSessionHas('tarjeta_monto_error');

        $c = $this->tarjeta('CCC1', 250);
        $this->usar($c, 100);
        $this->post(route('cart.giftcard.remove', $c->code));
        $this->post(route('cart.giftcard.apply'), ['tarjeta' => $c->code]);
        $this->assertEquals(250, TarjetasRegalo::descuentoPara(400));
    }

    #[Test]
    public function con_dos_tarjetas_los_mensajes_son_correctos()
    {
        $this->carrito(80);
        $a = $this->tarjeta('CCC1', 250);
        $this->tarjeta('CCC2', 100);
        $this->get(route('cart.show'))->assertOk()->assertSee('Tu tarjeta cubre toda tu compra')->assertSee('No hace falta para esta compra');

        $this->usar($a, 50);
        $this->get(route('cart.show'))->assertOk()->assertSee('Pagar toda mi compra con esta tarjeta')->assertSee('Tu tarjeta cubre lo que faltaba')->assertDontSee('No hace falta');
    }
}
