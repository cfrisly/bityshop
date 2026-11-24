<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Cart\Facades\Cart;
use Vanilo\Foundation\Models\Product;
use Vanilo\Product\Models\ProductState;
use Vanilo\Promotion\Models\Promotion;

class PromotionTest extends TestCase
{
    use RefreshDatabase;

    private function promocion(string $accion, array $config, array $reglas = [], ?string $cupon = null): Promotion
    {
        $promo = Promotion::create(['name' => 'Promo', 'is_coupon_based' => $cupon !== null]);
        $promo->actions()->create(['type' => $accion, 'configuration' => $config]);
        foreach ($reglas as $tipo => $c) {
            $promo->rules()->create(['type' => $tipo, 'configuration' => $c]);
        }
        if ($cupon) {
            $promo->coupons()->create(['code' => $cupon]);
        }

        return $promo;
    }

    private function agregar(string $sku, float $precio, int $cantidad = 1): void
    {
        $p = Product::firstOrCreate(['sku' => $sku], ['name' => $sku, 'stock' => 100, 'state' => ProductState::ACTIVE(), 'price' => $precio]);
        $this->post(route('cart.add', $p), ['qty' => $cantidad])->assertRedirect(route('cart.show'));
    }

    private function descuento(): float
    {
        return round(Cart::fresh()->total() - Cart::getItems()->sum(fn ($i) => $i->price * $i->quantity), 2);
    }

    public static function acciones(): array
    {
        return [
            'porcentaje del carrito' => ['cart_percentage_discount', ['percent' => 10], -50.0],
            'porcentaje por artículo' => ['cart_item_percentage_discount', ['percent' => 10], -50.0],
            'monto fijo' => ['cart_fixed_discount', ['amount' => 30], -30.0],
            'escalonado' => ['staggered_discount', ['discount' => ['1' => 10]], -50.0],
        ];
    }

    #[Test]
    #[DataProvider('acciones')]
    public function la_cantidad_minima_cuenta_todo_el_carrito(string $accion, array $config, float $esperado)
    {
        $this->promocion($accion, $config, ['cart_quantity' => ['count' => 2]]);

        $this->agregar('A', 200);
        $this->assertEquals(0, $this->descuento());

        $this->agregar('B', 300);
        $this->assertEquals($esperado, $this->descuento());
        $this->get(route('cart.show'))->assertOk();
    }

    #[Test]
    public function la_cantidad_minima_tambien_suma_unidades_del_mismo_producto_y_se_quita_al_bajar()
    {
        $this->promocion('cart_percentage_discount', ['percent' => 10], ['cart_quantity' => ['count' => 3]]);
        $this->agregar('A', 100, 3);
        $this->assertEquals(-30, $this->descuento());

        Cart::removeItem(Cart::getItems()->first());
        $this->agregar('A', 100, 2);
        $this->assertEquals(0, $this->descuento());
    }

    #[Test]
    #[DataProvider('acciones')]
    public function las_tarjetas_de_regalo_no_cuentan_para_la_cantidad_minima(string $accion, array $config, float $esperado)
    {
        $u = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => bcrypt('secreta123'), 'type' => 'client']);
        $u->email_verified_at = now();
        $u->save();
        $this->actingAs($u);
        $this->promocion($accion, $config, ['cart_quantity' => ['count' => 2]]);

        $this->agregar('A', 500);
        $this->post(route('gift-cards.cart'), ['monto' => 100]);
        $this->assertEquals(0, $this->descuento());
    }

    #[Test]
    public function el_descuento_escalonado_se_aplica_una_vez_y_segun_la_cantidad()
    {
        $this->promocion('staggered_discount', ['discount' => ['2' => 10, '5' => 20]]);
        $this->agregar('A', 100);
        $this->assertEquals(0, $this->descuento());
        $this->agregar('A', 100);           // 2 unidades: 10% de 200
        $this->assertEquals(-20, $this->descuento());
        $this->agregar('A', 100, 3);        // 5 unidades: 20% de 500
        $this->assertEquals(-100, $this->descuento());
        $this->agregar('B', 100);           // otro producto con 1 unidad: sin descuento
        $this->assertEquals(-100, $this->descuento());
    }

    #[Test]
    public function el_escalonado_con_cupon_se_aplica_una_vez()
    {
        $this->promocion('staggered_discount', ['discount' => ['1' => 10]], [], 'ESCALA');
        $this->agregar('A', 200);
        $this->assertEquals(0, $this->descuento());
        $this->post(route('cart.coupon.apply'), ['cupon' => 'ESCALA'])->assertRedirect();
        $this->assertEquals(-20, $this->descuento());
    }

    #[Test]
    public function el_admin_sigue_ofreciendo_las_dos_opciones_con_su_nombre()
    {
        $this->assertArrayHasKey('cart_quantity', \Vanilo\Promotion\PromotionRuleTypes::choices());
        $this->assertArrayHasKey('staggered_discount', \Vanilo\Promotion\PromotionActionTypes::choices());
    }

    #[Test]
    public function al_cambiar_la_cantidad_en_el_carrito_se_recalculan_los_descuentos()
    {
        $this->promocion('staggered_discount', ['discount' => ['2' => 10, '5' => 20]]);
        $this->promocion('cart_fixed_discount', ['amount' => 15], ['cart_quantity' => ['count' => 3]]);
        $this->agregar('A', 100);
        $this->assertEquals(0, $this->descuento());

        $this->post(route('cart.update', Cart::getItems()->first()), ['qty' => 5])->assertRedirect(route('cart.show'));
        $this->assertEquals(-115, $this->descuento());

        $this->post(route('cart.update', Cart::getItems()->first()), ['qty' => 1]);
        $this->assertEquals(0, $this->descuento());
        $this->get(route('cart.show'))->assertOk();
    }
}
