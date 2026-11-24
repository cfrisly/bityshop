<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\GiftCard;
use App\Support\Carrito;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Cart\Facades\Cart;
use Vanilo\Foundation\Models\Product;
use Vanilo\Order\Events\OrderWasCompleted;
use Vanilo\Order\Models\OrderProxy;
use Vanilo\Payment\Models\PaymentMethod;
use Vanilo\Product\Models\ProductState;

class GiftCardCartTest extends TestCase
{
    use RefreshDatabase;

    private User $cliente;
    private PaymentMethod $transferencia;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->cliente = User::create(['name' => 'Ana Pérez', 'email' => 'ana@example.com', 'password' => bcrypt('secreta123'), 'type' => 'client']);
        $this->cliente->email_verified_at = now();
        $this->cliente->save();
        $this->transferencia = PaymentMethod::create(['name' => 'Transferencia Bancaria', 'gateway' => 'null', 'is_enabled' => true]);
        BankAccount::query()->delete();
        BankAccount::create(['bank_name' => 'Banco Industrial', 'account_type' => 'monetaria', 'currency' => 'GTQ', 'number' => '111-111111-1', 'holder' => 'BityShop', 'is_active' => true]);
        BankAccount::create(['bank_name' => 'BAM', 'account_type' => 'monetaria', 'currency' => 'USD', 'number' => '222-222222-2', 'holder' => 'BityShop', 'is_active' => true]);
    }

    #[Test]
    public function comprar_primero_pide_confirmar_y_no_crea_el_pedido()
    {
        $this->actingAs($this->cliente)->post(route('gift-cards.review'), ['monto' => 250, 'recipient_name' => 'Luis', 'recipient_email' => 'luis@example.com', 'paymentMethod' => $this->transferencia->id])
            ->assertOk()
            ->assertSee('Revisa tu compra')
            ->assertSee('Confirmar compra')
            ->assertSee('Agregar al carrito')
            ->assertSee('111-111111-1')   // cuenta en quetzales
            ->assertSee('222-222222-2');  // cuenta en dólares

        // Aunque se envíe directo a "comprar", sin confirmar solo muestra la revisión
        $this->actingAs($this->cliente)->post(route('gift-cards.buy'), ['monto' => 250, 'paymentMethod' => $this->transferencia->id])
            ->assertOk()->assertSee('Revisa tu compra');

        $this->assertSame(0, GiftCard::count());
        $this->assertSame(0, OrderProxy::count());
    }

    #[Test]
    public function la_tarjeta_se_agrega_al_carrito_como_un_producto()
    {
        $this->actingAs($this->cliente)->post(route('gift-cards.cart'), ['monto' => 150, 'recipient_name' => 'Luis', 'recipient_email' => 'luis@example.com', 'message' => 'Feliz cumpleaños'])
            ->assertRedirect(route('cart.show'));
        $this->actingAs($this->cliente)->post(route('gift-cards.cart'), ['monto' => 100]);

        $items = Cart::getItems();
        $this->assertCount(2, $items);
        $this->assertEquals(150, $items->first()->price);
        $this->assertSame('Luis', $items->first()->configuration['tarjeta_regalo']['recipient_name']);
        // Sin destinatario: es para quien la compra
        $this->assertSame('ana@example.com', $items->last()->configuration['tarjeta_regalo']['recipient_email']);
        $this->assertSame(0, GiftCard::count());

        $this->actingAs($this->cliente)->get(route('cart.show'))
            ->assertOk()->assertSee('Tarjeta de regalo')->assertSee('Para: Luis')->assertSee('Feliz cumpleaños')->assertSee('Llega por correo');

        // El precio de la tarjeta no se "actualiza" al precio del producto interno, y no cuenta para el envío
        Carrito::actualizarPrecios();
        $this->assertEquals(150, Cart::fresh()->getItems()->first()->price);
        $this->assertEquals(0, Carrito::totalParaEnvio());

        // No se puede subir la cantidad: cada tarjeta es para una persona
        $this->actingAs($this->cliente)->post(route('cart.update', $items->first()), ['qty' => 3]);
        $this->assertSame(1, (int) Cart::fresh()->getItems()->first()->quantity);
    }

    #[Test]
    public function al_pagar_el_carrito_se_crea_la_tarjeta_con_su_monto_y_se_activa_al_confirmar_el_pago()
    {
        $producto = Product::create(['name' => 'Taza', 'sku' => 'TAZA-1', 'stock' => 100, 'state' => ProductState::ACTIVE(), 'price' => 80]);
        $this->actingAs($this->cliente)->post(route('cart.add', $producto));
        $this->actingAs($this->cliente)->post(route('gift-cards.cart'), ['monto' => 150, 'recipient_name' => 'Luis', 'recipient_email' => 'luis@example.com']);

        $this->actingAs($this->cliente)->get(route('checkout.show'))->assertOk()->assertSee('checkout-cuentas', false)->assertSee('222-222222-2');

        if (!\DB::table('countries')->where('id', 'GT')->exists()) {
            \DB::table('countries')->insert(['id' => 'GT', 'name' => 'Guatemala', 'phonecode' => 502, 'is_eu_member' => false]);
        }
        $departamento = \DB::table('provinces')->where('country_id', 'GT')->value('id')
            ?? \DB::table('provinces')->insertGetId(['country_id' => 'GT', 'type' => 'department', 'code' => 'GU', 'name' => 'Guatemala']);

        $this->actingAs($this->cliente)->followingRedirects()->post(route('checkout.submit'), [
            'billpayer' => ['firstname' => 'Ana', 'lastname' => 'Pérez', 'email' => 'ana@example.com', 'address' => ['address' => '5a calle 1-23', 'city' => 'Guatemala', 'country_id' => 'GT', 'province_id' => $departamento]],
            'ship_to_billing_address' => 1,
            'paymentMethod' => $this->transferencia->id,
        ])->assertOk()->assertSee('111-111111-1');

        $order = OrderProxy::firstOrFail();
        $tarjetaItem = $order->items->first(fn ($i) => $i->product?->sku === 'TARJETA-REGALO');
        $this->assertEquals(150, (float) $tarjetaItem->price);
        $this->assertSame('Tarjeta de regalo Q150.00 para Luis', $tarjetaItem->name);
        $this->assertEquals(230, (float) $order->total());

        $card = GiftCard::firstOrFail();
        $this->assertSame(GiftCard::PENDIENTE_PAGO, $card->status);
        $this->assertSame($tarjetaItem->id, (int) $card->order_item_id);
        $this->assertSame('luis@example.com', $card->recipient_email);
        $this->assertSame($this->cliente->id, (int) $card->purchaser_id);

        event(new OrderWasCompleted($order));
        $this->assertTrue($card->fresh()->sePuedeUsar());
        $this->assertEquals(150, $card->fresh()->balance);
    }

    #[Test]
    public function un_carrito_solo_con_tarjetas_no_pide_envio()
    {
        $this->actingAs($this->cliente)->post(route('gift-cards.cart'), ['monto' => 100]);
        $this->assertFalse(\App\Support\TarjetasRegalo::carritoRequiereEnvio());
        $this->actingAs($this->cliente)->get(route('checkout.show'))->assertOk()->assertSee('no necesita envío');
    }

    #[Test]
    public function un_invitado_no_puede_agregar_tarjetas_al_carrito()
    {
        $this->post(route('gift-cards.cart'), ['monto' => 100])->assertRedirect(route('login'));
        $this->assertTrue(Cart::isEmpty());
    }
}
