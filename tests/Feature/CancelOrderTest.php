<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Models\PaymentReceipt;
use App\Support\Superusuario;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Payment\Models\Payment;
use Vanilo\Payment\Models\PaymentMethod;

/** El cliente puede cancelar una compra sin pagar mientras no haya subido el comprobante */
class CancelOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        $this->cliente = $this->usuario('ana@example.com');
        $this->actingAs($this->cliente);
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

    private function comprar(): GiftCard
    {
        $pago = PaymentMethod::firstOrCreate(['name' => 'Transferencia'], ['gateway' => 'null', 'is_enabled' => true]);
        $this->post(route('gift-cards.buy'), ['confirmado' => 1, 'monto' => 250, 'paymentMethod' => $pago->id])->assertRedirect();

        return GiftCard::latest('id')->firstOrFail();
    }

    private function subir(GiftCard $c)
    {
        return $this->post(route('orders.receipt.store', $c->order_id), ['comprobante' => UploadedFile::fake()->image('b.jpg'), 'reference' => '1']);
    }

    private function cancelar(GiftCard $c)
    {
        return $this->post(route('orders.cancel', $c->order_id), ['desde' => 'tarjetas']);
    }

    private function seccion(string $s = 'gift-cards')
    {
        return $this->get(route('home', ['section' => $s]))->assertOk();
    }

    #[Test]
    public function sin_comprobante_se_cancela_y_deja_de_verse()
    {
        $c = $this->comprar();
        $otra = $this->comprar();
        $this->seccion()->assertSee('Cancelar compra')->assertSee($c->codigoOculto());

        $this->cancelar($c)->assertRedirect(route('home', ['section' => 'gift-cards']))->assertSessionHas('success');
        $this->assertSame(GiftCard::CANCELADA, $c->fresh()->status);
        $this->seccion()->assertDontSee($c->codigoOculto())->assertSee($otra->codigoOculto())->assertSee('se canceló');
        $this->seccion('orders')->assertDontSee($c->fresh()->order_id . '/cancel');
        $this->get(route('home', ['ver' => 'historial']))->assertSee(\Vanilo\Order\Models\OrderProxy::find($c->order_id)->number);
        $this->assertSame(GiftCard::PENDIENTE_PAGO, $otra->fresh()->status);
    }

    #[Test]
    public function con_comprobante_en_revision_no_se_puede_cancelar()
    {
        $c = $this->comprar();
        $this->subir($c)->assertSessionHas('success');

        $this->seccion()->assertDontSee('Cancelar compra');
        $this->seccion('orders')->assertDontSee('Cancelar pedido');
        $this->cancelar($c)->assertSessionHas('error');
        $this->post(route('orders.cancel', $c->order_id))->assertRedirect(route('home', ['section' => 'orders']))->assertSessionHas('error');
        $this->assertSame(GiftCard::PENDIENTE_PAGO, $c->fresh()->status);
    }

    #[Test]
    public function si_el_comprobante_se_rechaza_si_se_puede_cancelar()
    {
        $c = $this->comprar();
        $this->subir($c);
        PaymentReceipt::firstOrFail()->update(['status' => PaymentReceipt::RECHAZADO, 'review_note' => 'No se lee']);
        $this->seccion()->assertSee('Cancelar compra');
        $this->cancelar($c)->assertSessionHas('success');
    }

    #[Test]
    public function con_un_pago_registrado_no_se_puede_cancelar()
    {
        $c = $this->comprar();
        Payment::firstOrFail()->update(['status' => 'paid', 'amount_paid' => 250]);
        $this->cancelar($c)->assertSessionHas('error');
        $this->assertSame(GiftCard::PENDIENTE_PAGO, $c->fresh()->status);
    }

    #[Test]
    public function una_tarjeta_activa_no_se_puede_cancelar()
    {
        $c = $this->comprar();
        $this->subir($c);
        $this->actingAs($this->usuario('super@example.com', Superusuario::ROL))->post(route('tienda.admin.receipt.accept', PaymentReceipt::firstOrFail()));
        $this->actingAs($this->cliente);
        $this->assertTrue($c->fresh()->sePuedeUsar());
        $this->seccion()->assertDontSee('Cancelar compra')->assertSee($c->code);
        $this->cancelar($c)->assertSessionHas('error');
        $this->assertTrue($c->fresh()->sePuedeUsar());
    }

    #[Test]
    public function no_se_sube_comprobante_a_un_pedido_cancelado_ni_se_cancela_uno_ajeno()
    {
        $c = $this->comprar();
        $this->cancelar($c);
        $this->subir($c)->assertSessionHas('error');
        $this->assertSame(0, PaymentReceipt::count());

        $d = $this->comprar();
        $this->actingAs($this->usuario('otro@example.com'));
        $this->cancelar($d)->assertNotFound();
        $this->assertSame(GiftCard::PENDIENTE_PAGO, $d->fresh()->status);
    }

    #[Test]
    public function una_tarjeta_activa_anulada_por_el_admin_si_se_sigue_viendo()
    {
        $c = $this->comprar();
        $c->activar();
        $c->update(['status' => GiftCard::CANCELADA, 'balance' => 0]);
        $this->seccion()->assertSee($c->codigoOculto())->assertSee('Cancelada');
    }

    #[Test]
    public function si_se_compro_con_otros_articulos_se_cancela_desde_el_pedido()
    {
        $c = $this->comprar();
        \Vanilo\Order\Models\OrderProxy::find($c->order_id)->items()->create(['product_type' => 'product', 'product_id' => 999, 'name' => 'Reloj', 'quantity' => 1, 'price' => 10]);
        $this->seccion()->assertDontSee('Cancelar compra')->assertSee('incluye otros artículos');
    }

    #[Test]
    public function al_subir_el_comprobante_cambia_el_estado()
    {
        $c = $this->comprar();
        $super = $this->usuario('super@example.com', Superusuario::ROL);
        $ve = function (string $estado, array $no) use ($c, $super) {
            $this->actingAs($this->cliente);
            foreach ([$this->seccion(), $this->seccion('orders'), $this->get(route('gift-cards.index'))] as $r) {
                $r->assertSee($estado);
                foreach ($no as $n) {
                    $r->assertDontSee($n);
                }
            }
            $this->actingAs($super);
            foreach ([route('tienda.admin.gift-card.show', $c), route('tienda.admin.gift-card.index', ['buscar' => substr($c->code, -4)])] as $url) {
                $this->assertStringContainsString('>' . $estado . '</span>', $this->get($url)->assertOk()->getContent());
            }
            $this->actingAs($this->cliente);
        };

        $ve('Pendiente de pago', ['Pago en revisión']);
        $this->subir($c);
        $ve('Pago en revisión', ['Pendiente de pago']);
        PaymentReceipt::firstOrFail()->update(['status' => PaymentReceipt::RECHAZADO, 'review_note' => 'No se lee']);
        $ve('Comprobante rechazado', ['Pendiente de pago', 'Pago en revisión']);
        $this->subir($c); // sube otro
        $ve('Pago en revisión', ['Comprobante rechazado']);

        $this->actingAs($super)->post(route('tienda.admin.receipt.accept', PaymentReceipt::latest('id')->first()));
        $this->actingAs($this->cliente);
        $this->seccion()->assertSee('Activa')->assertDontSee('Pago en revisión');
        $this->seccion('orders')->assertSee('Completado')->assertDontSee('Pago en revisión');
    }
}
