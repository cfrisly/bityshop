<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Cart\Facades\Cart;
use Vanilo\Foundation\Models\Product;
use Vanilo\Order\Models\OrderProxy;
use Vanilo\Payment\Models\PaymentMethod;
use Vanilo\Promotion\Models\Coupon;
use Vanilo\Promotion\Models\Promotion;

class CouponTest extends TestCase
{
    use RefreshDatabase;

    private PaymentMethod $pago;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->pago = PaymentMethod::create(['name' => 'Transferencia', 'gateway' => 'null', 'is_enabled' => true]);
    }

    private function usuario(string $email): User
    {
        $u = User::create(['name' => 'Ana', 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => 'client']);
        $u->email_verified_at = now();
        $u->save();

        return $u->fresh();
    }

    private function promo(string $accion, array $config, array $mas = [], array $cupon = ['code' => 'AHORRA']): Promotion
    {
        $p = Promotion::create($mas + ['name' => 'Promo', 'is_coupon_based' => $cupon !== []]);
        $p->actions()->create(['type' => $accion, 'configuration' => $config]);
        if ($cupon) {
            $p->coupons()->create($cupon);
        }

        return $p;
    }

    private function producto(string $sku, float $precio, ?float $antes = null): void
    {
        $p = Product::firstOrCreate(['sku' => $sku], ['name' => $sku, 'stock' => 50, 'state' => 'active', 'price' => $precio, 'original_price' => $antes]);
        $this->post(route('cart.add', $p));
    }

    private function cupon(string $codigo = 'AHORRA')
    {
        return $this->post(route('cart.coupon.apply'), ['cupon' => $codigo]);
    }

    private function descuento(): float
    {
        return round(Cart::fresh()->total() - Cart::getItems()->sum(fn ($i) => $i->price * $i->quantity), 2);
    }

    private function pagar(string $correo = 'ana@example.com')
    {
        if (!DB::table('countries')->where('id', 'GT')->exists()) {
            DB::table('countries')->insert(['id' => 'GT', 'name' => 'Guatemala', 'phonecode' => 502, 'is_eu_member' => false]);
        }
        $depto = DB::table('provinces')->where('country_id', 'GT')->value('id')
            ?? DB::table('provinces')->insertGetId(['country_id' => 'GT', 'type' => 'department', 'code' => 'GU', 'name' => 'Guatemala']);

        return $this->post(route('checkout.submit'), [
            'billpayer' => ['firstname' => 'Ana', 'lastname' => 'Pérez', 'email' => $correo, 'address' => ['address' => '5a calle', 'city' => 'Guatemala', 'country_id' => 'GT', 'province_id' => $depto]],
            'ship_to_billing_address' => 1,
            'paymentMethod' => $this->pago->id,
        ]);
    }

    // ---------------------------------------------------------------- 1. productos en oferta

    public static function acciones(): array
    {
        return [
            'porcentaje del carrito' => ['cart_percentage_discount', ['percent' => 10], -20.0],
            'porcentaje por producto' => ['cart_item_percentage_discount', ['percent' => 10], -20.0],
            'escalonado' => ['staggered_discount', ['discount' => ['1' => 10]], -20.0],
            'monto fijo' => ['cart_fixed_discount', ['amount' => 50], -50.0],
            'monto fijo mayor que lo rebajable' => ['cart_fixed_discount', ['amount' => 500], -200.0],
        ];
    }

    #[Test]
    #[DataProvider('acciones')]
    public function si_no_aplica_a_ofertas_solo_rebaja_los_que_no_estan_en_oferta(string $accion, array $config, float $esperado)
    {
        $this->promo($accion, $config, ['applies_to_discounted' => false]);
        $this->producto('NORMAL', 200);
        $this->producto('OFERTA', 300, 400);
        $this->cupon()->assertSessionHas('flash_notification');
        $this->assertEquals($esperado, $this->descuento());
    }

    #[Test]
    #[DataProvider('acciones')]
    public function si_aplica_a_ofertas_rebaja_todo(string $accion, array $config, float $soloNormales)
    {
        $esperado = ['cart_fixed_discount' => fn ($c) => -min($c['amount'], 500)][$accion] ?? fn () => -50.0;
        $this->promo($accion, $config, ['applies_to_discounted' => true]);
        $this->producto('NORMAL', 200);
        $this->producto('OFERTA', 300, 400);
        $this->cupon();
        $this->assertEquals($esperado($config), $this->descuento());
    }

    #[Test]
    public function con_solo_productos_en_oferta_no_hay_descuento_y_se_avisa()
    {
        $this->promo('cart_percentage_discount', ['percent' => 10], ['applies_to_discounted' => false]);
        $this->producto('OFERTA', 300, 400);
        $this->cupon();
        $this->assertEquals(0, $this->descuento());
        $this->assertStringContainsString('todavía no cumple', json_encode(session('flash_notification'), JSON_UNESCAPED_UNICODE));
    }

    #[Test]
    public function las_reglas_cuentan_todo_el_carrito_aunque_no_aplique_a_ofertas()
    {
        $p = $this->promo('cart_percentage_discount', ['percent' => 10], ['applies_to_discounted' => false]);
        $p->rules()->create(['type' => 'cart_minimum_value', 'configuration' => ['amount' => 400]]);
        $this->producto('NORMAL', 200);
        $this->cupon();
        $this->assertEquals(0, $this->descuento());
        $this->producto('OFERTA', 300, 400); // 500 en total: ya cumple, y rebaja solo los 200
        $this->assertEquals(-20, $this->descuento());
    }

    #[Test]
    public function la_promocion_automatica_tambien_lo_respeta_y_el_pedido_cobra_lo_mismo()
    {
        $this->promo('cart_percentage_discount', ['percent' => 10], ['applies_to_discounted' => false], []);
        $this->producto('NORMAL', 200);
        $this->producto('OFERTA', 300, 400);
        $this->assertEquals(-20, $this->descuento());
        $this->pagar()->assertRedirectContains('/gracias/');
        $this->assertEquals(480, (float) OrderProxy::firstOrFail()->total());
    }

    // ---------------------------------------------------------------- 2. límite por cliente

    #[Test]
    public function un_cliente_no_usa_el_cupon_mas_veces_de_las_permitidas()
    {
        $this->promo('cart_fixed_discount', ['amount' => 20], [], ['code' => 'UNAVEZ', 'per_customer_usage_limit' => 1]);
        $ana = $this->usuario('ana@example.com');
        $this->actingAs($ana);

        $this->producto('A', 100);
        $this->cupon('UNAVEZ');
        $this->pagar()->assertRedirectContains('/gracias/');
        $this->assertEquals(80, (float) OrderProxy::latest('id')->first()->total());

        $this->producto('A', 100);
        $this->cupon('UNAVEZ')->assertSessionHas('cupon_error', 'Ya usaste el cupón UNAVEZ las veces permitidas.');
        $this->assertEquals(0, $this->descuento());

        // Otra persona sí puede
        $this->flushSession();
        $this->actingAs($this->usuario('luis@example.com'));
        $this->producto('A', 100);
        $this->cupon('UNAVEZ')->assertSessionMissing('cupon_error');
        $this->assertEquals(-20, $this->descuento());
    }

    #[Test]
    public function un_invitado_tampoco_lo_repite_con_el_mismo_correo()
    {
        $this->promo('cart_fixed_discount', ['amount' => 20], [], ['code' => 'UNAVEZ', 'per_customer_usage_limit' => 1]);
        $this->producto('A', 100);
        $this->cupon('UNAVEZ');
        $this->pagar('invitado@example.com')->assertRedirectContains('/gracias/');

        $this->producto('A', 100);
        $this->cupon('UNAVEZ');
        $this->assertEquals(-20, $this->descuento()); // todavía no se sabe quién es
        $this->pagar('INVITADO@example.com')->assertRedirect(route('cart.show'));
        $this->assertSame(1, OrderProxy::count());
        $this->assertStringContainsString('las veces permitidas', json_encode(session('flash_notification'), JSON_UNESCAPED_UNICODE));
        $this->assertEquals(0, $this->descuento()); // se quitó del carrito
    }

    #[Test]
    public function si_cancela_el_pedido_puede_volver_a_usarlo()
    {
        $this->promo('cart_fixed_discount', ['amount' => 20], [], ['code' => 'UNAVEZ', 'per_customer_usage_limit' => 1]);
        $ana = $this->usuario('ana@example.com');
        $this->actingAs($ana);
        $this->producto('A', 100);
        $this->cupon('UNAVEZ');
        $this->pagar();
        $this->post(route('orders.cancel', OrderProxy::firstOrFail()->id));

        $this->producto('A', 100);
        $this->cupon('UNAVEZ')->assertSessionMissing('cupon_error');
    }

    // ---------------------------------------------------------------- 3. tope sin pasarse

    #[Test]
    public function si_el_cupon_se_agota_mientras_compra_no_se_crea_el_pedido()
    {
        $this->promo('cart_fixed_discount', ['amount' => 20], [], ['code' => 'POCOS', 'usage_limit' => 1]);
        $this->producto('A', 100);
        $this->cupon('POCOS');
        // Otra persona usa el último mientras tanto
        Coupon::where('code', 'POCOS')->update(['usage_count' => 1]);

        $this->pagar()->assertRedirect(route('cart.show'));
        $this->assertSame(0, OrderProxy::count());
        $this->assertSame(1, Coupon::where('code', 'POCOS')->value('usage_count'));
        $this->assertEquals(0, $this->descuento());
        $this->pagar()->assertRedirectContains('/gracias/'); // sin el cupón sí compra
    }

    #[Test]
    public function cada_compra_cuenta_un_solo_uso_del_cupon_y_de_la_promocion()
    {
        $p = $this->promo('cart_fixed_discount', ['amount' => 20], ['usage_limit' => 5], ['code' => 'CINCO', 'usage_limit' => 5]);
        $this->producto('A', 100);
        $this->cupon('CINCO');
        $this->pagar()->assertRedirectContains('/gracias/');
        $this->assertSame(1, Coupon::where('code', 'CINCO')->value('usage_count'));
        $this->assertSame(1, $p->fresh()->usage_count);
    }

    #[Test]
    public function la_promocion_agotada_tampoco_se_pasa()
    {
        $p = $this->promo('cart_fixed_discount', ['amount' => 20], ['usage_limit' => 1], []);
        $this->producto('A', 100);
        $this->assertEquals(-20, $this->descuento());
        $p->update(['usage_count' => 1]);
        $this->pagar()->assertRedirect(route('cart.show'));
        $this->assertStringContainsString('ya no está disponible', json_encode(session('flash_notification'), JSON_UNESCAPED_UNICODE));
        $this->assertSame(0, OrderProxy::count());
        $this->assertSame(1, $p->fresh()->usage_count);
        // El carrito se actualiza y la siguiente vez compra sin la promoción
        $this->get(route('cart.show'))->assertOk();
        $this->assertEquals(0, $this->descuento());
        $this->pagar()->assertRedirectContains('/gracias/');
        $this->assertEquals(100, (float) OrderProxy::firstOrFail()->total());
    }

    // ---------------------------------------------------------------- 4. intentos

    #[Test]
    public function despues_de_diez_cupones_que_no_existen_se_bloquea_un_rato()
    {
        $this->promo('cart_fixed_discount', ['amount' => 20]);
        $this->producto('A', 100);
        foreach (range(1, 10) as $i) {
            $this->cupon("FALSO$i")->assertSessionHas('cupon_error', 'Ese cupón no existe o ya no está vigente.');
        }
        $this->assertStringContainsString('Demasiados intentos', $this->cupon('AHORRA')->getSession()->get('cupon_error'));
        $this->assertEquals(0, $this->descuento());

        $this->travel(61)->seconds();
        $this->cupon('AHORRA')->assertSessionMissing('cupon_error');
        $this->assertEquals(-20, $this->descuento());
    }

    #[Test]
    public function los_intentos_de_cupones_y_tarjetas_se_cuentan_aparte()
    {
        foreach (range(1, 10) as $i) {
            $this->cupon("FALSO$i");
        }
        $this->post(route('cart.giftcard.apply'), ['tarjeta' => 'BITY-AAAA-BBBB-CCCC'])->assertSessionHas('tarjeta_error', 'No encontramos una tarjeta de regalo con ese código.');
    }

    // ---------------------------------------------------------------- envío gratis

    private function conEnvio(): \Vanilo\Shipment\Models\ShippingMethod
    {
        $envio = \Vanilo\Shipment\Models\ShippingMethod::create(['name' => 'Courier', 'is_active' => true, 'calculator' => 'flat_fee', 'configuration' => ['title' => 'Envío', 'cost' => 30.0]]);
        if (!DB::table('countries')->where('id', 'GT')->exists()) {
            DB::table('countries')->insert(['id' => 'GT', 'name' => 'Guatemala', 'phonecode' => 502, 'is_eu_member' => false]);
        }
        $zona = \Konekt\Address\Models\Zone::create(['name' => 'Todo', 'scope' => 'shipping']);
        $zona->members()->create(['member_type' => 'country', 'member_id' => 'GT']);
        $envio->update(['zone_id' => $zona->id]);

        return $envio;
    }

    private function pagarConEnvio($envio)
    {
        $depto = DB::table('provinces')->where('country_id', 'GT')->value('id')
            ?? DB::table('provinces')->insertGetId(['country_id' => 'GT', 'type' => 'department', 'code' => 'GU', 'name' => 'Guatemala']);

        return $this->post(route('checkout.submit'), [
            'billpayer' => ['firstname' => 'Ana', 'lastname' => 'Pérez', 'email' => 'ana@example.com', 'address' => ['address' => '5a calle', 'city' => 'Guatemala', 'country_id' => 'GT', 'province_id' => $depto]],
            'ship_to_billing_address' => 1, 'shipping_method_id' => $envio->id, 'paymentMethod' => $this->pago->id,
        ]);
    }

    #[Test]
    public function un_cupon_de_envio_gratis_no_cobra_el_envio()
    {
        $envio = $this->conEnvio();
        $this->promo('envio_gratis', [], [], ['code' => 'ENVIOGRATIS']);
        $this->producto('A', 100);

        $this->pagarConEnvio($envio)->assertRedirectContains('/gracias/');
        $this->assertEquals(130, (float) OrderProxy::latest('id')->first()->total()); // sin cupón paga el envío

        $this->producto('A', 100);
        $this->cupon('ENVIOGRATIS')->assertSessionMissing('cupon_error');
        $this->get(route('cart.show'))->assertSee('Gratis con tu cupón');
        $this->get(route('checkout.show'))->assertSee('data-envio-gratis="1"', false);
        $this->pagarConEnvio($envio)->assertRedirectContains('/gracias/');
        $this->assertEquals(100, (float) OrderProxy::latest('id')->first()->total());
        $this->assertSame(1, Coupon::where('code', 'ENVIOGRATIS')->value('usage_count'));
    }

    #[Test]
    public function el_envio_gratis_se_suma_a_un_descuento_y_no_rebaja_productos()
    {
        $envio = $this->conEnvio();
        $p = $this->promo('envio_gratis', [], [], ['code' => 'DOBLE']);
        $p->actions()->create(['type' => 'cart_percentage_discount', 'configuration' => ['percent' => 10]]);
        $this->producto('A', 20);
        $this->cupon('DOBLE');
        $this->pagarConEnvio($envio)->assertRedirectContains('/gracias/');
        $this->assertEquals(18, (float) OrderProxy::firstOrFail()->total()); // 20 - 2 (10%) + 30 - 30
    }

    #[Test]
    public function el_admin_ofrece_envio_gratis_como_accion()
    {
        $this->assertArrayHasKey('envio_gratis', \Vanilo\Promotion\PromotionActionTypes::choices());
        $u = $this->usuario('s@example.com');
        $u->assignRole(\App\Support\Superusuario::ROL);
        $p = $this->promo('cart_fixed_discount', ['amount' => 1]);
        $this->actingAs($u)->get(route('vanilo.admin.promotion.action.create', [$p, 'type' => 'envio_gratis']))->assertOk();
        $this->post(route('vanilo.admin.promotion.action.store', $p), ['type' => 'envio_gratis', 'configuration' => '{}'])->assertRedirect();
        $this->assertTrue($p->actions()->where('type', 'envio_gratis')->exists());
    }
}
