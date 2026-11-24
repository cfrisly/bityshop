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

/** Recargar la página de gracias, regresar o hacer doble clic no repite la compra */
class DuplicateOrderTest extends TestCase
{
    use RefreshDatabase;

    private PaymentMethod $pago;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->pago = PaymentMethod::create(['name' => 'Transferencia Bancaria', 'gateway' => 'null', 'is_enabled' => true]);
    }

    private function usuario(string $email): User
    {
        $u = User::create(['name' => 'Ana', 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => 'client']);
        $u->email_verified_at = now();
        $u->save();

        return $u;
    }

    private function producto(): void
    {
        $p = Product::create(['name' => 'Reloj', 'sku' => 'R-1', 'stock' => 10, 'state' => ProductState::ACTIVE(), 'price' => 200]);
        $this->post(route('cart.add', $p));
    }

    private function datosCheckout(array $mas = []): array
    {
        if (!DB::table('countries')->where('id', 'GT')->exists()) {
            DB::table('countries')->insert(['id' => 'GT', 'name' => 'Guatemala', 'phonecode' => 502, 'is_eu_member' => false]);
        }
        $depto = DB::table('provinces')->where('country_id', 'GT')->value('id')
            ?? DB::table('provinces')->insertGetId(['country_id' => 'GT', 'type' => 'department', 'code' => 'GU', 'name' => 'Guatemala']);

        return $mas + [
            'billpayer' => ['firstname' => 'Ana', 'lastname' => 'Pérez', 'email' => 'ana@example.com', 'address' => ['address' => '5a calle', 'city' => 'Guatemala', 'country_id' => 'GT', 'province_id' => $depto]],
            'ship_to_billing_address' => 1,
            'paymentMethod' => $this->pago->id,
        ];
    }

    /** Valor del campo oculto que identifica este intento de compra */
    private function intento(string $html): string
    {
        $this->assertSame(1, preg_match('/name="intento" value="([0-9a-f-]{36})"/', $html, $m), 'Falta el campo intento');

        return $m[1];
    }

    #[Test]
    public function la_compra_de_la_tarjeta_lleva_a_una_pagina_que_se_puede_recargar()
    {
        $this->actingAs($this->usuario('ana@example.com'));
        $revision = $this->post(route('gift-cards.review'), ['monto' => 250, 'paymentMethod' => $this->pago->id])->getContent();
        $compra = ['confirmado' => 1, 'monto' => 250, 'paymentMethod' => $this->pago->id, 'intento' => $this->intento($revision)];

        $gracias = $this->post(route('gift-cards.buy'), $compra)->assertRedirect()->headers->get('Location');
        $numero = OrderProxy::firstOrFail()->number;
        foreach ([1, 2, 3] as $recarga) {
            $this->get($gracias)->assertOk()->assertSee($numero)->assertSee('XXXX-XXXXXX-X');
        }

        // Regresar a la confirmación y volver a presionar, o un doble clic: es la misma compra
        $this->post(route('gift-cards.buy'), $compra)->assertRedirect($gracias);
        $this->assertSame(1, OrderProxy::count());
        $this->assertSame(1, GiftCard::count());

        // Otra compra igual, empezando de nuevo, sí se permite
        $otra = $this->intento($this->post(route('gift-cards.review'), ['monto' => 250, 'paymentMethod' => $this->pago->id])->getContent());
        $this->post(route('gift-cards.buy'), ['intento' => $otra] + $compra)->assertRedirect();
        $this->assertSame(2, OrderProxy::count());
    }

    #[Test]
    public function el_checkout_lleva_a_una_pagina_que_se_puede_recargar()
    {
        $this->producto();
        $datos = $this->datosCheckout(['intento' => $this->intento($this->get(route('checkout.show'))->getContent())]);

        $gracias = $this->post(route('checkout.submit'), $datos)->assertRedirect()->headers->get('Location');
        $numero = OrderProxy::firstOrFail()->number;
        $this->get($gracias)->assertOk()->assertSee($numero);
        $this->get($gracias)->assertOk()->assertSee($numero);

        $this->post(route('checkout.submit'), $datos)->assertRedirect($gracias);
        $this->assertSame(1, OrderProxy::count());
    }

    #[Test]
    public function con_el_carrito_vacio_no_se_crea_ningun_pedido()
    {
        $this->post(route('checkout.submit'), $this->datosCheckout())->assertRedirect(route('cart.show'));
        $this->assertSame(0, OrderProxy::count());
    }

    #[Test]
    public function si_la_compra_falla_se_puede_volver_a_intentar()
    {
        $this->producto();
        $intento = $this->intento($this->get(route('checkout.show'))->getContent());
        Product::where('sku', 'R-1')->first()->update(['stock' => 0]);
        $this->post(route('checkout.submit'), $this->datosCheckout(['intento' => $intento]))->assertRedirect(route('cart.show'));

        Product::where('sku', 'R-1')->first()->update(['stock' => 5]);
        $this->post(route('checkout.submit'), $this->datosCheckout(['intento' => $intento]))->assertRedirectContains('/gracias/');
        $this->assertSame(1, OrderProxy::count());
    }

    #[Test]
    public function nadie_mas_puede_ver_la_pagina_de_gracias()
    {
        $this->actingAs($this->usuario('ana@example.com'));
        $gracias = $this->post(route('gift-cards.buy'), ['confirmado' => 1, 'monto' => 250, 'paymentMethod' => $this->pago->id])->headers->get('Location');
        $this->assertNotNull($gracias);
        $numero = OrderProxy::firstOrFail()->number;

        $this->flushSession();
        $this->actingAs($this->usuario('otro@example.com'));
        $this->followingRedirects()->get($gracias)->assertDontSee($numero);
    }
}
