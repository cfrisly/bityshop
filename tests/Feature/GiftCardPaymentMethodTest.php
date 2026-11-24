<?php

namespace Tests\Feature;

use App\Models\GiftCard;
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

/** Las tarjetas de regalo no se pagan contra entrega */
class GiftCardPaymentMethodTest extends TestCase
{
    use RefreshDatabase;

    private PaymentMethod $contraEntrega;
    private PaymentMethod $transferencia;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $u = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => bcrypt('secreta123'), 'type' => 'client']);
        $u->email_verified_at = now();
        $u->save();
        $this->actingAs($u);
        $this->contraEntrega = PaymentMethod::create(['name' => 'Pago Contra Entrega', 'gateway' => 'null', 'is_enabled' => true]);
        $this->transferencia = PaymentMethod::create(['name' => 'Transferencia Bancaria', 'gateway' => 'null', 'is_enabled' => true]);
    }

    private function producto(): void
    {
        $p = Product::create(['name' => 'Reloj', 'sku' => 'R-1', 'stock' => 10, 'state' => ProductState::ACTIVE(), 'price' => 200]);
        $this->post(route('cart.add', $p));
    }

    private function pagar(PaymentMethod $metodo)
    {
        if (!DB::table('countries')->where('id', 'GT')->exists()) {
            DB::table('countries')->insert(['id' => 'GT', 'name' => 'Guatemala', 'phonecode' => 502, 'is_eu_member' => false]);
        }
        $depto = DB::table('provinces')->where('country_id', 'GT')->value('id')
            ?? DB::table('provinces')->insertGetId(['country_id' => 'GT', 'type' => 'department', 'code' => 'GU', 'name' => 'Guatemala']);

        return $this->post(route('checkout.submit'), [
            'billpayer' => ['firstname' => 'Ana', 'lastname' => 'Pérez', 'email' => 'ana@example.com', 'address' => ['address' => '5a calle', 'city' => 'Guatemala', 'country_id' => 'GT', 'province_id' => $depto]],
            'ship_to_billing_address' => 1,
            'paymentMethod' => $metodo->id,
        ]);
    }

    #[Test]
    public function no_aparece_al_comprar_una_tarjeta()
    {
        foreach ([route('gift-cards.index'), route('home', ['section' => 'gift-cards'])] as $url) {
            $this->get($url)->assertOk()->assertSee('Transferencia Bancaria')->assertDontSee('Contra Entrega');
        }
    }

    #[Test]
    public function no_se_acepta_aunque_se_envie_directo()
    {
        $datos = ['monto' => 250, 'paymentMethod' => $this->contraEntrega->id];
        $this->post(route('gift-cards.review'), $datos)->assertSessionHasErrors('paymentMethod');
        $this->post(route('gift-cards.buy'), $datos + ['confirmado' => 1])->assertSessionHasErrors('paymentMethod');
        $this->assertSame(0, GiftCard::count());

        $this->transferencia->update(['is_enabled' => false]);
        $this->post(route('gift-cards.review'), ['monto' => 250, 'paymentMethod' => $this->transferencia->id])->assertSessionHasErrors('paymentMethod');
    }

    #[Test]
    public function en_el_carrito_con_tarjeta_no_aparece_ni_se_acepta()
    {
        $this->producto();
        $this->post(route('gift-cards.cart'), ['monto' => 100]);

        $this->get(route('checkout.show'))->assertOk()->assertSee('Transferencia Bancaria')
            ->assertDontSee('Pago Contra Entrega')->assertSee('no se pueden pagar contra entrega');
        $this->pagar($this->contraEntrega)->assertSessionHasErrors('paymentMethod');
        $this->assertSame(0, OrderProxy::count());

        $this->pagar($this->transferencia)->assertRedirectContains('/gracias/');
        $this->assertSame(1, GiftCard::count());
    }

    #[Test]
    public function los_demas_productos_si_se_pagan_contra_entrega()
    {
        $this->producto();
        $this->get(route('checkout.show'))->assertOk()->assertSee('Pago Contra Entrega')->assertDontSee('no se pueden pagar contra entrega');
        $this->pagar($this->contraEntrega)->assertRedirectContains('/gracias/');
        $this->assertSame(1, OrderProxy::count());
    }
}
