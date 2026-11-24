<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Order\Models\OrderProxy;

class HomeOrdersTest extends TestCase
{
    use RefreshDatabase;

    private User $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->cliente = $this->usuario('ana@example.com');
        $this->actingAs($this->cliente);
    }

    private function usuario(string $email): User
    {
        $u = User::create(['name' => 'Ana', 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => 'client']);
        $u->email_verified_at = now();
        $u->save();

        return $u;
    }

    private function pedido(string $numero, string $estado, ?User $de = null)
    {
        return OrderProxy::create(['number' => $numero, 'status' => $estado, 'user_id' => ($de ?? $this->cliente)->id, 'ordered_at' => now()]);
    }

    #[Test]
    public function mis_pedidos_muestra_pendientes_y_realizadas_pero_no_canceladas()
    {
        $this->pedido('PEND-1', 'pending');
        $this->pedido('PROC-1', 'processing');
        $this->pedido('COMP-1', 'completed');
        $this->pedido('CANC-1', 'cancelled');

        foreach ([route('home'), route('home', ['section' => 'orders'])] as $url) {
            $this->get($url)->assertOk()
                ->assertSeeInOrder(['Compras pendientes', 'PROC-1', 'PEND-1', 'Compras realizadas', 'COMP-1'])
                ->assertSee('Ver historial')
                ->assertDontSee('CANC-1');
        }
    }

    #[Test]
    public function el_historial_muestra_todos_los_pedidos_del_cliente_y_de_nadie_mas()
    {
        $this->pedido('PEND-1', 'pending');
        $this->pedido('COMP-1', 'completed');
        $this->pedido('CANC-1', 'cancelled');
        $this->pedido('AJENO-1', 'completed', $this->usuario('otro@example.com'));

        $this->get(route('home', ['section' => 'orders', 'ver' => 'historial']))->assertOk()
            ->assertSee('Historial de pedidos')->assertSee('PEND-1')->assertSee('COMP-1')
            ->assertSee('CANC-1')->assertSee('Cancelado')
            ->assertSee('Volver a Mis pedidos')->assertDontSee('AJENO-1');
    }

    #[Test]
    public function el_historial_se_divide_en_paginas()
    {
        foreach (range(1, 12) as $i) {
            $this->pedido('H-' . str_pad($i, 2, '0', STR_PAD_LEFT), 'cancelled');
        }
        $this->get(route('home', ['section' => 'orders', 'ver' => 'historial']))->assertSee('H-12')->assertDontSee('H-02')->assertSee('ver=historial', false);
        $this->get(route('home', ['section' => 'orders', 'ver' => 'historial', 'page' => 2]))->assertSee('H-02')->assertDontSee('H-12');
    }

    #[Test]
    public function se_ven_todas_las_pendientes_y_las_cinco_ultimas_realizadas()
    {
        foreach (range(1, 7) as $i) {
            $this->pedido("P-$i", 'pending');
            $this->pedido("R-$i", 'completed');
        }
        $this->get(route('home'))->assertOk()
            ->assertSee('P-1')->assertSee('P-7')
            ->assertSee('R-7')->assertSee('R-3')->assertDontSee('R-2')
            ->assertSee('Mostramos las 5 más recientes.');
    }

    #[Test]
    public function al_cancelar_un_pedido_pasa_al_historial()
    {
        $o = $this->pedido('PEND-1', 'pending');
        $this->pedido('COMP-1', 'completed');
        // El botón de cancelar sale solo en el pedido pendiente
        $this->assertSame(1, substr_count($this->get(route('home'))->getContent(), '/orders/' . $o->id . '/cancel'));
        $this->assertSame(1, substr_count($this->get(route('home'))->getContent(), '/cancel"'));

        $this->post(route('orders.cancel', $o->id))->assertRedirect(route('home', ['section' => 'orders']))->assertSessionHas('success');
        $this->get(route('home'))->assertDontSee('PEND-1')->assertSee('No tienes compras pendientes.');
        $this->get(route('home', ['ver' => 'historial']))->assertSee('PEND-1')->assertDontSee('Cancelar pedido');
    }

    #[Test]
    public function sin_pedidos_la_pagina_abre_bien()
    {
        $this->get(route('home'))->assertOk()->assertSee('No tienes compras pendientes.')->assertSee('Aún no tienes compras realizadas.');
        $this->get(route('home', ['ver' => 'historial']))->assertOk()->assertSee('Aún no tienes pedidos realizados.');
        foreach (['profile', 'favorites', 'addresses', 'gift-cards', 'cards'] as $s) {
            $this->get(route('home', ['section' => $s]))->assertOk();
        }
    }

    #[Test]
    public function mis_pedidos_muestra_el_codigo_de_la_tarjeta_solo_si_es_para_quien_la_compro_y_esta_activa()
    {
        $pago = \Vanilo\Payment\Models\PaymentMethod::create(['name' => 'Transferencia', 'gateway' => 'null', 'is_enabled' => true]);
        $this->followingRedirects()->post(route('gift-cards.buy'), ['confirmado' => 1, 'monto' => 250, 'paymentMethod' => $pago->id])->assertOk();
        $this->followingRedirects()->post(route('gift-cards.buy'), ['confirmado' => 1, 'monto' => 100, 'recipient_name' => 'Luis', 'recipient_email' => 'luis@example.com', 'paymentMethod' => $pago->id])->assertOk();
        [$mia, $deLuis] = \App\Models\GiftCard::orderBy('id')->get()->all();

        $this->get(route('home'))->assertOk()->assertSee('El código aparecerá aquí')
            ->assertDontSee($mia->code)->assertDontSee('TARJETA-REGALO');

        $mia->activar();
        $deLuis->activar();
        $this->get(route('home'))->assertSee($mia->code)->assertDontSee('TARJETA-REGALO')
            ->assertSee('Enviada a Luis')->assertDontSee($deLuis->code);
    }

    #[Test]
    public function en_tarjetas_de_regalo_primero_salen_las_mias_y_luego_el_formulario()
    {
        $this->get(route('home', ['section' => 'gift-cards']))->assertOk()
            ->assertSeeInOrder(['Mis tarjetas de regalo', 'Comprar una tarjeta de regalo']);
    }

    #[Test]
    public function cada_tarjeta_de_regalo_muestra_todos_sus_datos()
    {
        $base = ['initial_amount' => 250, 'balance' => 0, 'source' => \App\Models\GiftCard::COMPRA, 'purchaser_id' => $this->cliente->id, 'recipient_name' => 'Ana', 'recipient_email' => $this->cliente->email];
        $activa = \App\Models\GiftCard::create($base + ['code' => 'BITY-AAAA-BBBB-CCCC', 'status' => \App\Models\GiftCard::PENDIENTE_PAGO]);
        $activa->activar();
        $activa->canjear(50, 1);
        $pendiente = \App\Models\GiftCard::create(['code' => 'BITY-DDDD-EEEE-FFFF', 'status' => \App\Models\GiftCard::PENDIENTE_PAGO, 'recipient_name' => 'Luis'] + $base);

        foreach ([route('home', ['section' => 'gift-cards']), route('gift-cards.index')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('BITY-AAAA-BBBB-CCCC')->assertSee('Q200.00')->assertSee('Q250.00')->assertSee('Activa')
                ->assertSee($activa->fresh()->expires_at->format('d/m/Y'))->assertSee('Copiar')
                ->assertSee('BITY-****-****-FFFF')->assertDontSee($pendiente->code)->assertSee('Luis')->assertSee('Pendiente de pago');
        }
    }
}
