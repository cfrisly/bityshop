<?php

namespace Tests\Feature;

use App\Support\Superusuario;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Cart\Facades\Cart;
use Vanilo\Foundation\Models\Product;
use Vanilo\Order\Models\OrderProxy;
use Vanilo\Payment\Models\PaymentMethod;
use Vanilo\Product\Models\ProductState;

/** No se vende más de lo que hay */
class StockTest extends TestCase
{
    use RefreshDatabase;

    private PaymentMethod $pago;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->pago = PaymentMethod::create(['name' => 'Pago contra entrega', 'gateway' => 'null', 'is_enabled' => true]);
        if (!DB::table('countries')->where('id', 'GT')->exists()) {
            DB::table('countries')->insert(['id' => 'GT', 'name' => 'Guatemala', 'phonecode' => 502, 'is_eu_member' => false]);
        }
        if (!DB::table('provinces')->where('country_id', 'GT')->exists()) {
            DB::table('provinces')->insert(['country_id' => 'GT', 'type' => 'department', 'code' => 'GU', 'name' => 'Guatemala']);
        }
    }

    private function usuario(string $email, ?string $rol = null): User
    {
        $u = User::create(['name' => 'Ana', 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => $rol ? 'admin' : 'client']);
        $u->email_verified_at = now();
        $u->save();
        if ($rol) {
            $u->assignRole($rol);
        }

        return $u;
    }

    private function producto(float $stock, array $mas = []): Product
    {
        static $n = 0;
        $n++;

        return Product::create($mas + ['name' => "Reloj $n", 'sku' => "R-$n", 'state' => ProductState::ACTIVE(), 'price' => 200, 'stock' => $stock]);
    }

    private function pagar()
    {
        return $this->post(route('checkout.submit'), [
            'billpayer' => ['firstname' => 'Ana', 'lastname' => 'Pérez', 'email' => 'ana@example.com', 'address' => ['address' => '5a calle', 'city' => 'Guatemala', 'country_id' => 'GT', 'province_id' => DB::table('provinces')->where('country_id', 'GT')->value('id')]],
            'ship_to_billing_address' => 1,
            'paymentMethod' => $this->pago->id,
        ]);
    }

    private function stock(Product $p): float
    {
        return (float) $p->fresh()->stock;
    }

    /** Deja el producto en el carrito y luego otra persona se lleva las existencias */
    private function carritoConExistenciasPerdidas(float $queda = 0): Product
    {
        $p = $this->producto(2);
        $this->post(route('cart.add', $p), ['qty' => 2]);
        $p->update(['stock' => $queda]);

        return $p;
    }

    #[Test]
    public function al_vender_se_descuentan_las_existencias()
    {
        $p = $this->producto(5);
        $this->post(route('cart.add', $p), ['qty' => 2])->assertRedirect(route('cart.show'));
        $this->assertSame(5.0, $this->stock($p)); // estar en el carrito no aparta
        $this->pagar()->assertRedirectContains('/gracias/');
        $this->assertSame(3.0, $this->stock($p));
    }

    #[Test]
    public function un_producto_agotado_no_se_puede_agregar_al_carrito()
    {
        $p = $this->producto(0);
        $this->post(route('cart.add', $p));
        $this->post(route('cart.add', $p), ['accion' => 'comprar']);
        $this->assertTrue(Cart::isEmpty());
    }

    #[Test]
    public function no_se_agregan_mas_unidades_de_las_que_hay()
    {
        $p = $this->producto(3);
        $this->post(route('cart.add', $p), ['qty' => 2]);
        $this->post(route('cart.add', $p), ['qty' => 2]);
        $this->assertEquals(3, Cart::getItems()->sum('quantity'));
        $this->post(route('cart.add', $p));
        $this->assertEquals(3, Cart::getItems()->sum('quantity'));

        $this->post(route('cart.update', Cart::getItems()->first()), ['qty' => 9]);
        $this->assertEquals(3, Cart::fresh()->getItems()->sum('quantity'));
    }

    #[Test]
    public function si_otra_persona_compro_la_ultima_unidad_no_se_puede_pagar()
    {
        $p = $this->carritoConExistenciasPerdidas();

        $this->get(route('cart.show'))->assertOk()->assertSee('Ya no hay existencias')->assertDontSee(route('checkout.show'));
        $this->get(route('checkout.show'))->assertRedirect(route('cart.show'));
        $this->pagar()->assertRedirect(route('cart.show'));

        $this->assertSame(0, OrderProxy::count());
        $this->assertSame(0.0, $this->stock($p));
        $this->assertFalse(Cart::isEmpty()); // no pierde el resto de su carrito
    }

    #[Test]
    public function si_quedan_menos_de_las_que_pidio_tampoco_se_puede_pagar_hasta_ajustar()
    {
        $p = $this->carritoConExistenciasPerdidas(1);
        $this->pagar()->assertRedirect(route('cart.show'));
        $this->assertSame(0, OrderProxy::count());

        $this->post(route('cart.update', Cart::getItems()->first()), ['qty' => 1]);
        $this->pagar()->assertRedirectContains('/gracias/');
        $this->assertSame(0.0, $this->stock($p));
    }

    #[Test]
    public function si_falta_un_producto_no_se_descuenta_ninguno()
    {
        $hay = $this->producto(5);
        $this->post(route('cart.add', $hay));
        $this->carritoConExistenciasPerdidas();
        $this->pagar()->assertRedirect(route('cart.show'));
        $this->assertSame(5.0, $this->stock($hay));
    }

    #[Test]
    public function al_cancelar_el_pedido_las_existencias_regresan_una_sola_vez()
    {
        $cliente = $this->usuario('ana@example.com');
        $this->actingAs($cliente);
        $p = $this->producto(1);
        $this->post(route('cart.add', $p));
        $this->pagar()->assertRedirectContains('/gracias/');
        $this->assertSame(0.0, $this->stock($p));

        $order = OrderProxy::firstOrFail();
        $this->post(route('orders.cancel', $order->id));
        $this->assertSame(1.0, $this->stock($p));
        $this->post(route('orders.cancel', $order->id));
        $order->fresh()->update(['status' => 'cancelled']);
        $this->assertSame(1.0, $this->stock($p));
    }

    #[Test]
    public function el_admin_cancela_y_reactiva_solo_si_hay_existencias()
    {
        $p = $this->producto(1);
        $this->post(route('cart.add', $p));
        $this->pagar()->assertRedirectContains('/gracias/');
        $order = OrderProxy::firstOrFail();

        $this->actingAs($this->usuario('super@example.com', Superusuario::ROL));
        $this->put(route('vanilo.admin.order.update', $order), ['status' => 'completed']);
        $this->assertSame(0.0, $this->stock($p)); // completar no descuenta otra vez
        $this->put(route('vanilo.admin.order.update', $order), ['status' => 'cancelled']);
        $this->assertSame(1.0, $this->stock($p));
        $this->put(route('vanilo.admin.order.update', $order), ['status' => 'pending']);
        $this->assertSame('pending', $order->fresh()->status->value());
        $this->assertSame(0.0, $this->stock($p));

        // Se cancela y alguien más se lleva la unidad: ya no se puede reactivar
        $this->put(route('vanilo.admin.order.update', $order), ['status' => 'cancelled']);
        $p->fresh()->update(['stock' => 0]);
        $this->put(route('vanilo.admin.order.update', $order), ['status' => 'pending']);
        $this->assertSame('cancelled', $order->fresh()->status->value());
        $this->assertSame(0.0, $this->stock($p));
    }

    #[Test]
    public function al_borrar_un_pedido_pendiente_las_existencias_regresan()
    {
        $p = $this->producto(1);
        $this->post(route('cart.add', $p));
        $this->pagar()->assertRedirectContains('/gracias/');
        OrderProxy::firstOrFail()->delete();
        $this->assertSame(1.0, $this->stock($p));
    }

    #[Test]
    public function los_pedidos_de_antes_no_suman_existencias_al_cancelarse()
    {
        $p = $this->producto(1);
        $order = OrderProxy::create(['number' => 'VIEJO', 'status' => 'pending', 'ordered_at' => now()]);
        $order->items()->create(['product_type' => 'product', 'product_id' => $p->id, 'name' => 'x', 'quantity' => 1, 'price' => 200]);
        $order->update(['status' => 'cancelled']);
        $this->assertSame(1.0, $this->stock($p));
    }

    #[Test]
    public function la_venta_sin_existencias_solo_si_el_admin_puso_una_cantidad()
    {
        $sinLimite = $this->producto(0, ['backorder' => null]);
        $this->post(route('cart.add', $sinLimite));
        $this->assertTrue(Cart::isEmpty());

        $conDos = $this->producto(1, ['backorder' => 2]);
        $this->post(route('cart.add', $conDos), ['qty' => 9]);
        $this->assertEquals(3, Cart::getItems()->sum('quantity'));
        $this->pagar()->assertRedirectContains('/gracias/');
        $this->assertSame(-2.0, $this->stock($conDos));
        $this->post(route('cart.add', $conDos));
        $this->assertTrue(Cart::isEmpty());
    }

    #[Test]
    public function un_producto_inactivo_o_sin_precio_no_se_puede_comprar()
    {
        $this->post(route('cart.add', $this->producto(5, ['state' => ProductState::INACTIVE()])));
        $this->post(route('cart.add', $this->producto(5, ['price' => 0])));
        $this->assertTrue(Cart::isEmpty());
    }

    #[Test]
    public function si_borran_un_producto_que_estaba_en_el_carrito_se_quita_y_el_carrito_abre()
    {
        $p = $this->producto(5);
        $this->post(route('cart.add', $p));
        $p->delete();
        $this->get(route('cart.show'))->assertOk();
        $this->assertTrue(Cart::fresh()->isEmpty());
    }

    #[Test]
    public function los_agotados_no_salen_en_los_listados_pero_su_pagina_dice_agotado()
    {
        $hay = $this->producto(5, ['name' => 'Laptop Disponible', 'original_price' => 300]);
        $no = $this->producto(0, ['name' => 'Laptop Vendida', 'original_price' => 300]);

        foreach ([route('product.index'), route('product.ofertas'), route('product.nuevo'), route('product.search', ['q' => 'laptop']), route('product.suggest', ['q' => 'laptop'])] as $url) {
            $this->get($url)->assertOk()->assertSee('Laptop Disponible')->assertDontSee('Laptop Vendida');
        }
        $this->get(route('product.show', $hay->slug))->assertOk()->assertDontSee('Laptop Vendida');
        $this->get(route('product.show', $no->slug))->assertOk()->assertSee('Agotado por ahora.');
    }

    #[Test]
    public function en_favoritos_el_agotado_se_ve_como_agotado_y_sin_boton_de_comprar()
    {
        $u = $this->usuario('ana@example.com');
        $this->actingAs($u);
        $no = $this->producto(0);
        $u->favoriteProducts()->attach($no->id);
        $this->get(route('home', ['section' => 'favorites']))->assertOk()->assertSee('Agotado')->assertDontSee(route('cart.add', $no));
    }

    #[Test]
    public function con_menos_de_dos_existencias_se_muestra_el_mensaje_de_urgencia()
    {
        $urgencia = '¡Pocas existencias! No te quedes sin el tuyo';
        $uno = $this->producto(1);
        $this->get(route('product.index'))->assertSee($urgencia);
        $this->get(route('product.show', $uno->slug))->assertSee($urgencia);

        $uno->update(['stock' => 2]);
        $this->get(route('product.index'))->assertDontSee($urgencia);
        $this->get(route('product.show', $uno->slug))->assertDontSee($urgencia);

        $uno->update(['stock' => 0]);
        $this->get(route('product.show', $uno->slug))->assertDontSee($urgencia);
    }

    #[Test]
    public function las_tarjetas_de_regalo_no_dependen_de_existencias()
    {
        $this->actingAs($this->usuario('ana@example.com'));
        $this->pago->update(['name' => 'Transferencia']);
        $this->post(route('gift-cards.cart'), ['monto' => 100]);
        $this->get(route('cart.show'))->assertOk()->assertSee(route('checkout.show'));
        $this->pagar()->assertRedirectContains('/gracias/');
        $this->assertSame(1, OrderProxy::count());
    }
}
