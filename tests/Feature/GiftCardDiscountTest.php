<?php

namespace Tests\Feature;

use App\Support\Carrito;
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
use Vanilo\Product\Models\ProductState;
use Vanilo\Promotion\Models\Promotion;
use Vanilo\Shipment\Models\ShippingMethod;

/** Las tarjetas de regalo valen su monto completo: ni cupones ni promociones las rebajan */
class GiftCardDiscountTest extends TestCase
{
    use RefreshDatabase;

    private User $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->cliente = User::create(['name' => 'Ana Pérez', 'email' => 'ana@example.com', 'password' => bcrypt('secreta123'), 'type' => 'client']);
        $this->cliente->email_verified_at = now();
        $this->cliente->save();
        $this->actingAs($this->cliente);
    }

    private function promocion(string $accion, array $config, array $reglas = [], ?string $cupon = null, string $nombre = 'Promo'): Promotion
    {
        $promo = Promotion::create(['name' => $nombre, 'is_coupon_based' => $cupon !== null]);
        $promo->actions()->create(['type' => $accion, 'configuration' => $config]);
        foreach ($reglas as $tipo => $c) {
            $promo->rules()->create(['type' => $tipo, 'configuration' => $c]);
        }
        if ($cupon) {
            $promo->coupons()->create(['code' => $cupon]);
        }

        return $promo;
    }

    private function producto(float $precio): void
    {
        $p = Product::create(['name' => 'Taza', 'sku' => 'TAZA-' . $precio, 'stock' => 100, 'state' => ProductState::ACTIVE(), 'price' => $precio]);
        $this->post(route('cart.add', $p));
    }

    private function tarjeta(float $monto = 1000): void
    {
        $this->post(route('gift-cards.cart'), ['monto' => $monto])->assertRedirect(route('cart.show'));
    }

    public static function descuentos(): array
    {
        return [
            'porcentaje del carrito' => ['cart_percentage_discount', ['percent' => 10]],
            'porcentaje por artículo' => ['cart_item_percentage_discount', ['percent' => 10]],
            'escalonado por cantidad' => ['staggered_discount', ['discount' => ['1' => 10]]],
            'monto fijo' => ['cart_fixed_discount', ['amount' => 50]],
        ];
    }

    #[Test]
    #[DataProvider('descuentos')]
    public function con_productos_y_tarjeta_el_descuento_es_solo_de_los_productos(string $accion, array $config)
    {
        $this->promocion($accion, $config);
        $this->producto(200);
        $sinTarjeta = Cart::total() - 200;
        $this->assertLessThan(0, $sinTarjeta);

        $this->tarjeta();
        $this->assertEqualsWithDelta($sinTarjeta, Cart::total() - 1200, 0.001);
        $this->assertEqualsWithDelta($sinTarjeta, Cart::fresh()->total() - 1200, 0.001);
    }

    #[Test]
    public function un_descuento_fijo_mayor_que_los_productos_no_sale_de_la_tarjeta()
    {
        $this->promocion('cart_fixed_discount', ['amount' => 500]);
        $this->producto(200);
        $this->tarjeta();
        $this->assertEquals(1000, Cart::total());
        $this->assertEquals(1000, Cart::fresh()->total());
    }

    #[Test]
    #[DataProvider('descuentos')]
    public function un_carrito_solo_con_tarjetas_no_tiene_descuento(string $accion, array $config)
    {
        $this->promocion($accion, $config);
        $this->tarjeta();
        $this->assertEquals(1000, Cart::total());
    }

    #[Test]
    #[DataProvider('descuentos')]
    public function un_cupon_tampoco_rebaja_la_tarjeta(string $accion, array $config)
    {
        $this->promocion($accion, $config, [], 'AHORRA');
        $this->tarjeta();
        $this->post(route('cart.coupon.apply'), ['cupon' => 'AHORRA']);
        $this->get(route('cart.show'))->assertOk();
        $this->assertEquals(1000, Cart::total());
        $this->assertEquals(0, Carrito::descuento());
    }

    #[Test]
    public function la_tarjeta_no_ayuda_a_llegar_al_monto_minimo()
    {
        $this->promocion('cart_percentage_discount', ['percent' => 10], ['cart_minimum_value' => ['amount' => 500]], null, 'Minimo');
        $this->producto(200);
        $this->tarjeta();
        $this->assertEquals(1200, Cart::total());

        // Con productos que sí cumplen, el descuento se aplica (solo sobre los productos)
        $this->producto(400);
        $this->assertEquals(1600 - 60, Cart::total());
    }

    #[Test]
    public function el_pedido_cobra_la_tarjeta_completa_y_el_envio_gratis_solo_cuenta_productos()
    {
        $this->promocion('cart_percentage_discount', ['percent' => 10]);
        $envio = ShippingMethod::create(['name' => 'Courier', 'is_active' => true, 'calculator' => 'flat_fee', 'configuration' => ['title' => 'Envío', 'cost' => 30.0, 'free_threshold' => 500.0]]);
        $pago = PaymentMethod::create(['name' => 'Transferencia', 'gateway' => 'null', 'is_enabled' => true]);
        if (!DB::table('countries')->where('id', 'GT')->exists()) {
            DB::table('countries')->insert(['id' => 'GT', 'name' => 'Guatemala', 'phonecode' => 502, 'is_eu_member' => false]);
        }
        $depto = DB::table('provinces')->where('country_id', 'GT')->value('id')
            ?? DB::table('provinces')->insertGetId(['country_id' => 'GT', 'type' => 'department', 'code' => 'GU', 'name' => 'Guatemala']);

        $zona = \Konekt\Address\Models\Zone::create(['name' => 'Todo', 'scope' => 'shipping']);
        $zona->members()->create(['member_type' => 'country', 'member_id' => 'GT']);
        $envio->update(['zone_id' => $zona->id]);

        $this->producto(200);
        $this->tarjeta();
        $this->followingRedirects()->post(route('checkout.submit'), [
            'billpayer' => ['firstname' => 'Ana', 'lastname' => 'Pérez', 'email' => 'ana@example.com', 'address' => ['address' => '5a calle', 'city' => 'Guatemala', 'country_id' => 'GT', 'province_id' => $depto]],
            'ship_to_billing_address' => 1,
            'shipping_method_id' => $envio->id,
            'paymentMethod' => $pago->id,
        ])->assertOk();

        $order = OrderProxy::firstOrFail();
        // 1000 tarjeta + 200 producto - 20 descuento + 30 envío
        $this->assertEquals(1210, (float) $order->total());
        $tarjeta = \App\Models\GiftCard::firstOrFail();
        $this->assertEquals(1000, (float) $tarjeta->initial_amount);
    }

    #[Test]
    public function la_promocion_exclusiva_se_respeta_y_tampoco_rebaja_la_tarjeta()
    {
        $this->promocion('cart_fixed_discount', ['amount' => 150], [], null, 'Normal');
        $this->promocion('cart_fixed_discount', ['amount' => 120], [], null, 'Exclusiva')->update(['is_exclusive' => true, 'priority' => 5]);
        $this->producto(200);
        $this->tarjeta();
        $this->assertEquals(1080, Cart::fresh()->total());
    }

    #[Test]
    public function varias_promociones_juntas_no_pasan_del_total_de_productos()
    {
        $this->promocion('cart_fixed_discount', ['amount' => 150], [], null, 'Uno');
        $this->promocion('cart_fixed_discount', ['amount' => 120], [], null, 'Dos');
        $this->producto(200);
        $this->tarjeta();
        $this->assertEquals(1000, Cart::total());
        $this->assertEquals(1000, Cart::fresh()->total());
    }
}
