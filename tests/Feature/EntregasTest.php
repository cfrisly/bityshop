<?php

namespace Tests\Feature;

use App\Models\SeguimientoPedido;
use App\Notifications\PedidoEnCamino;
use App\Notifications\PedidoEntregado;
use App\Support\Entregas;
use App\Support\Pagos;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Konekt\Acl\Models\PermissionProxy;
use Konekt\Acl\Models\RoleProxy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Order\Models\OrderProxy;
use Vanilo\Payment\Models\PaymentMethod;
use Vanilo\Product\Models\ProductProxy;

/** Admin → Pedido → Envío y entrega: pasos, cobro contra entrega, liquidación y lo que ve el cliente */
class EntregasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function usuario(string $email, string $tipo = 'client'): User
    {
        $u = User::create(['name' => 'Usuario ' . $email, 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => $tipo]);
        $u->email_verified_at = now();
        $u->save();

        return $u;
    }

    private function encargado(): User
    {
        $u = $this->usuario('encargado@example.com', 'admin');
        $rol = RoleProxy::firstOrCreate(['name' => 'encargado-pedidos']);
        foreach (['view orders', 'edit orders', 'list orders'] as $p) {
            $rol->givePermissionTo(PermissionProxy::firstOrCreate(['name' => $p]));
        }
        $u->assignRole($rol);

        return $u->fresh();
    }

    /** Pedido pendiente de un reloj (Q200) + envío Q25 con la forma de pago indicada */
    private function pedido(User $cliente, string $metodo = 'Pago contra entrega', float $envio = 25)
    {
        $producto = ProductProxy::create(['name' => 'Reloj', 'sku' => 'R-' . uniqid(), 'price' => 200, 'state' => 'active', 'stock' => 5]);
        $pago = PaymentMethod::firstOrCreate(['name' => $metodo], ['gateway' => 'null', 'is_enabled' => true]);
        DB::table('countries')->insertOrIgnore(['id' => 'GT', 'name' => 'Guatemala', 'phonecode' => 502, 'is_eu_member' => 0]);
        $direccion = \Konekt\Address\Models\AddressProxy::create(['name' => $cliente->name, 'country_id' => 'GT', 'city' => 'Guatemala', 'address' => '1a calle 1-1']);
        $billpayer = \Vanilo\Order\Models\BillpayerProxy::create(['email' => $cliente->email, 'firstname' => 'Ana', 'lastname' => 'Cliente', 'address_id' => $direccion->id]);
        $order = OrderProxy::create(['number' => 'CE-' . uniqid(), 'status' => 'pending', 'user_id' => $cliente->id, 'ordered_at' => now(), 'payment_method_id' => $pago->id, 'billpayer_id' => $billpayer->id]);
        $order->items()->create(['product_type' => $producto->getMorphClass(), 'product_id' => $producto->id, 'name' => 'Reloj', 'quantity' => 1, 'price' => 200]);
        if ($envio > 0) {
            DB::table('adjustments')->insert(['type' => 'shipping', 'adjustable_type' => $order->getMorphClass(), 'adjustable_id' => $order->id, 'adjuster' => 'x',
                'title' => 'Envío', 'amount' => $envio, 'is_locked' => true, 'is_included' => false, 'data' => '[]']);
        }
        \Vanilo\Payment\Factories\PaymentFactory::createFromPayable($order->fresh(), $pago);

        return $order->fresh();
    }

    private function paso($order, string $accion, array $datos = [])
    {
        return $this->post(route('tienda.admin.order.entrega', $order->id), ['accion' => $accion] + $datos);
    }

    #[Test]
    public function recorrido_completo_de_un_pedido_contra_entrega()
    {
        $encargado = $this->encargado();
        $cliente = $this->usuario('cliente@example.com');
        $order = $this->pedido($cliente);

        $r = Entregas::resumen($order);
        $this->assertEquals([200.0, 25.0, 225.0, 225.0], [$r['productos'], $r['envio'], $r['total'], $r['aCobrar']]);
        $this->actingAs($encargado)->get(route('vanilo.admin.order.show', $order))->assertOk()
            ->assertSee('Envío y entrega')->assertSee('Q225.00')->assertSee('Confirmar y preparar');

        // Preparar → En proceso
        $this->paso($order, Entregas::PREPARANDO)->assertRedirect();
        $this->assertSame('processing', $order->fresh()->status->value());
        $this->assertSame(Entregas::PREPARANDO, Entregas::etapa($order->fresh()));

        // En ruta: pide quién lo lleva y avisa al cliente con lo que debe pagar
        $this->paso($order, Entregas::EN_RUTA)->assertSessionHasErrors('mensajeria');
        $this->paso($order, Entregas::EN_RUTA, ['mensajeria' => 'Guatex', 'guia' => 'GT-123', 'fecha_estimada' => now()->addDays(2)->format('Y-m-d')])->assertSessionHasNoErrors();
        $this->assertSame(Entregas::EN_RUTA, Entregas::etapa($order->fresh()));
        Notification::assertSentTo(new AnonymousNotifiable(), PedidoEnCamino::class, function ($n, $canales, $notifiable) {
            $texto = implode(' ', $n->toMail($notifiable)->introLines);

            return $notifiable->routes['mail'] === 'cliente@example.com' && str_contains($texto, 'Q225.00') && str_contains($texto, 'GT-123');
        });
        $this->actingAs($cliente)->get(route('home', ['section' => 'orders']))->assertOk()
            ->assertSee('En ruta')->assertSee('Lo lleva Guatex')->assertSee('Total a pagar: Q225.00')
            // La misma línea de pasos que en el admin, con «En ruta» como paso actual
            ->assertSee('class="ent-linea"', false)
            ->assertSeeInOrder(['Pedido recibido', 'Preparando', 'En ruta', 'Entregado'])
            ->assertSee('ent-paso hecho actual', false);

        // Cobró otra cantidad sin explicar → no se acepta
        $this->actingAs($encargado);
        $this->paso($order, Entregas::ENTREGADO, ['monto' => 200])->assertSessionHasErrors('nota');
        $this->assertSame(Entregas::EN_RUTA, Entregas::etapa($order->fresh()));

        // Entregado y cobrado → Completado y pago Pagado
        $this->paso($order, Entregas::ENTREGADO, ['monto' => 225])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame('completed', $order->status->value());
        $this->assertTrue(Pagos::estaPagado($order));
        $this->assertSame(Entregas::ENTREGADO, Entregas::etapa($order));
        Notification::assertSentTo(new AnonymousNotifiable(), PedidoEntregado::class);
        $this->assertSame(1, Entregas::porLiquidar());

        // La mensajería deposita lo cobrado menos su comisión
        $this->paso($order, Entregas::LIQUIDADO, ['monto' => 215, 'comision' => 10])->assertSessionHasNoErrors();
        $this->assertSame(Entregas::LIQUIDADO, Entregas::etapa($order->fresh()));
        $this->assertSame(0, Entregas::porLiquidar());
        $this->assertSame([], Entregas::acciones($order->fresh()));
        $this->assertSame(
            ['preparando', 'en_ruta', 'entregado', 'liquidado'],
            SeguimientoPedido::where('order_id', $order->id)->orderBy('id')->pluck('etapa')->all()
        );
    }

    #[Test]
    public function no_entregado_se_reintenta_o_se_cancela_y_el_producto_regresa()
    {
        $this->actingAs($this->encargado());
        $order = $this->pedido($this->usuario('cliente@example.com'));
        $producto = ProductProxy::find($order->items->first()->product_id);
        $stockAntes = (float) $producto->fresh()->stock;

        $this->paso($order, Entregas::EN_RUTA, ['mensajeria' => 'Repartidor Juan']);
        $this->paso($order, Entregas::NO_ENTREGADO)->assertSessionHasErrors('nota');
        $this->paso($order, Entregas::NO_ENTREGADO, ['nota' => 'No estaba en casa'])->assertSessionHasNoErrors();
        $this->assertSame(Entregas::NO_ENTREGADO, Entregas::etapa($order->fresh()));
        $this->assertArrayHasKey(Entregas::EN_RUTA, Entregas::acciones($order->fresh()));

        // Desde aquí no se puede marcar entregado sin volver a enviarlo
        $this->paso($order, Entregas::ENTREGADO, ['monto' => 225])->assertSessionHasErrors('entrega');

        $this->paso($order, Entregas::CANCELADO, ['nota' => 'El cliente ya no lo quiere'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $order->fresh()->status->value());
        $this->assertSame(Entregas::CANCELADO, Entregas::etapa($order->fresh()));
        $this->assertGreaterThanOrEqual($stockAntes, (float) $producto->fresh()->stock);
    }

    #[Test]
    public function por_transferencia_no_se_envia_hasta_que_este_pagado()
    {
        $this->actingAs($this->encargado());
        $order = $this->pedido($this->usuario('cliente@example.com'), 'Transferencia Bancaria');
        $this->assertSame(0.0, Entregas::resumen($order)['aCobrar']);

        $this->paso($order, Entregas::EN_RUTA, ['mensajeria' => 'Guatex'])->assertSessionHasErrors('entrega');
        $this->assertSame(Entregas::RECIBIDO, Entregas::etapa($order->fresh()));

        Pagos::marcarPagados($order);
        $this->paso($order, Entregas::EN_RUTA, ['mensajeria' => 'Guatex'])->assertSessionHasNoErrors();
        // Ya pagado: al entregar no se pide monto
        $this->paso($order, Entregas::ENTREGADO)->assertSessionHasNoErrors();
        $this->assertSame('completed', $order->fresh()->status->value());
    }

    #[Test]
    public function si_el_estado_cambia_por_otro_lado_el_panel_lo_respeta()
    {
        $order = $this->pedido($this->usuario('cliente@example.com'));
        $order->update(['status' => 'completed']);
        $this->assertSame(Entregas::ENTREGADO, Entregas::etapa($order->fresh()));
        // Completado sin pasar por el panel: nada por cobrar ni por liquidar
        $this->assertSame(0.0, Entregas::resumen($order->fresh())['aCobrar']);
        $this->assertSame([], Entregas::acciones($order->fresh()));
        $order->update(['status' => 'cancelled']);
        $this->assertSame(Entregas::CANCELADO, Entregas::etapa($order->fresh()));
        $this->assertSame([], Entregas::acciones($order->fresh()));
    }

    #[Test]
    public function sin_permiso_de_editar_pedidos_no_se_cambia_la_entrega()
    {
        $order = $this->pedido($this->usuario('cliente@example.com'));
        $this->actingAs($this->usuario('otro@example.com'))->post(route('tienda.admin.order.entrega', $order->id), ['accion' => Entregas::PREPARANDO])->assertForbidden();
        $this->assertSame('pending', $order->fresh()->status->value());
    }

    #[Test]
    public function el_estado_no_se_cambia_a_mano_solo_en_orden_con_el_panel()
    {
        $this->actingAs($this->encargado());
        $order = $this->pedido($this->usuario('cliente@example.com'));

        // Sin menú «Actualizar estado» en la ficha
        $pagina = $this->get(route('vanilo.admin.order.show', $order))->assertOk();
        $pagina->assertDontSee('Actualizar estado');
        $pagina->assertSee('El pedido avanza en orden');

        // Aunque se envíe el formulario a mano, el estado no cambia
        $this->put(route('vanilo.admin.order.update', $order), ['status' => 'completed'])
            ->assertRedirect(route('vanilo.admin.order.show', $order));
        $this->assertSame('pending', $order->fresh()->status->value());

        // Tampoco se puede saltar pasos: «Entregado» no existe hasta que va en ruta
        $this->paso($order, Entregas::ENTREGADO, ['monto' => 225])->assertSessionHasErrors('entrega');
        $this->paso($order, Entregas::LIQUIDADO, ['monto' => 225])->assertSessionHasErrors('entrega');
        $this->assertSame('pending', $order->fresh()->status->value());
    }

    #[Test]
    public function un_pedido_solo_de_tarjetas_de_regalo_se_confirma_con_el_panel()
    {
        $cliente = $this->usuario('cliente@example.com');
        $pago = PaymentMethod::firstOrCreate(['name' => 'Transferencia Bancaria'], ['gateway' => 'null', 'is_enabled' => true]);
        $this->actingAs($cliente)->post(route('gift-cards.buy'), ['confirmado' => 1, 'monto' => 250, 'paymentMethod' => $pago->id]);
        $card = \App\Models\GiftCard::latest('id')->firstOrFail();
        $order = \Vanilo\Order\Models\OrderProxy::findOrFail($card->order_id);

        $this->actingAs($this->encargado());
        $this->assertArrayHasKey(Entregas::ENTREGADO, Entregas::acciones($order));
        $this->assertArrayNotHasKey(Entregas::EN_RUTA, Entregas::acciones($order));
        $this->paso($order, Entregas::ENTREGADO)->assertSessionHasNoErrors();
        $this->assertSame('completed', $order->fresh()->status->value());
        $this->assertTrue($card->fresh()->sePuedeUsar());
        $this->assertSame([], Entregas::acciones($order->fresh()));
    }
}
