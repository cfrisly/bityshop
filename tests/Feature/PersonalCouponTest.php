<?php

namespace Tests\Feature;

use App\Models\CuponPersonal;
use App\Notifications\CuponPersonalParaAutorizar;
use App\Notifications\CuponPersonalParaCliente;
use App\Support\Ajustes;
use App\Support\CuponesPersonales;
use App\Support\Superusuario;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Konekt\Gears\Facades\Settings;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Cart\Facades\Cart;
use Vanilo\Foundation\Models\Product;

class PersonalCouponTest extends TestCase
{
    use RefreshDatabase;

    private User $cliente;
    private User $pide;
    private User $autoriza;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->cliente = $this->usuario('ana@example.com');
        $this->pide = $this->usuario('pide@example.com', 'admin');
        $this->autoriza = $this->usuario('autoriza@example.com', 'gerente');
    }

    private function usuario(string $email, ?string $rol = null): User
    {
        $u = User::create(['name' => 'Usuario ' . $email, 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => $rol ? 'admin' : 'client']);
        $u->email_verified_at = now();
        $u->save();
        if ($rol) {
            $u->assignRole($rol);
        }

        return $u->fresh();
    }

    private function pedir(array $mas = [])
    {
        return $this->actingAs($this->pide)->post(route('tienda.admin.personal-coupon.store'), $mas + [
            'cliente' => 'ana@example.com', 'tipo' => 'porcentaje', 'valor' => 10, 'dias' => 30, 'motivo' => 'Su pedido llegó tarde',
        ]);
    }

    private function descuento(): float
    {
        return round(Cart::fresh()->total() - Cart::getItems()->sum(fn ($i) => $i->price * $i->quantity), 2);
    }

    private function carritoDe(User $u, float $precio = 200)
    {
        $this->flushSession();
        $this->actingAs($u);
        $p = Product::firstOrCreate(['sku' => "P$precio"], ['name' => 'Reloj', 'stock' => 50, 'state' => 'active', 'price' => $precio]);
        $this->post(route('cart.add', $p));
    }

    #[Test]
    public function se_pide_se_autoriza_y_el_cliente_lo_usa_una_vez()
    {
        $this->pedir()->assertRedirect();
        $c = CuponPersonal::firstOrFail();
        $this->assertSame(CuponPersonal::PENDIENTE, $c->status);
        $this->assertNull($c->coupon_id);
        Notification::assertSentTo($this->autoriza, CuponPersonalParaAutorizar::class);
        Notification::assertNotSentTo($this->pide, CuponPersonalParaAutorizar::class);

        // Pendiente: el cliente no lo ve
        $this->actingAs($this->cliente)->get(route('home', ['section' => 'coupons']))->assertOk()->assertSee('Por ahora no tienes cupones');

        $this->actingAs($this->autoriza)->post(route('tienda.admin.personal-coupon.approve', $c))->assertRedirect();
        $c->refresh();
        $this->assertSame(CuponPersonal::ACTIVO, $c->status);
        $codigo = $c->coupon->code;
        $this->assertStringStartsWith('REGALO-', $codigo);
        Notification::assertSentTo($this->cliente, CuponPersonalParaCliente::class);
        $this->actingAs($this->cliente)->get(route('home', ['section' => 'coupons']))->assertSee($codigo)->assertSee('10% de descuento');

        $this->carritoDe($this->cliente);
        $this->post(route('cart.coupon.apply'), ['cupon' => $codigo])->assertSessionMissing('cupon_error');
        $this->assertEquals(-20, $this->descuento());
    }

    #[Test]
    public function solo_el_cliente_lo_puede_usar()
    {
        $this->pedir();
        $c = CuponPersonal::firstOrFail();
        $this->actingAs($this->autoriza)->post(route('tienda.admin.personal-coupon.approve', $c));
        $codigo = $c->fresh()->coupon->code;

        $this->carritoDe($this->usuario('otro@example.com'));
        $this->post(route('cart.coupon.apply'), ['cupon' => $codigo])->assertSessionHas('cupon_error');
        $this->assertEquals(0, $this->descuento());

        // Sin sesión tampoco
        $this->flushSession();
        \Auth::logout();
        $this->post(route('cart.add', Product::where('sku', 'P200')->first()));
        $this->post(route('cart.coupon.apply'), ['cupon' => $codigo])->assertSessionHas('cupon_error');
    }

    #[Test]
    public function quien_lo_pide_no_lo_autoriza_ni_se_lo_da_a_si_mismo()
    {
        $this->pedir();
        $c = CuponPersonal::firstOrFail();
        $this->actingAs($this->pide)->post(route('tienda.admin.personal-coupon.approve', $c))->assertForbidden();
        $this->actingAs($this->pide)->get(route('tienda.admin.personal-coupon.show', $c))->assertSee('tú mismo pediste');

        $this->pedir(['cliente' => 'pide@example.com'])->assertSessionHasErrors('cliente');
        $this->actingAs($this->usuario('a@example.com', 'analista'))->post(route('tienda.admin.personal-coupon.approve', $c))->assertForbidden();
        $this->actingAs($this->usuario('x@example.com', 'auxiliar'))->get(route('tienda.admin.personal-coupon.index'))->assertForbidden();
    }

    #[Test]
    public function se_puede_rechazar_o_cancelar()
    {
        $this->pedir();
        $c = CuponPersonal::firstOrFail();
        $this->actingAs($this->autoriza)->post(route('tienda.admin.personal-coupon.reject', $c), ['rejection_reason' => 'No corresponde']);
        $this->assertSame(CuponPersonal::RECHAZADO, $c->fresh()->status);

        $this->pedir();
        $d = CuponPersonal::latest('id')->first();
        $this->actingAs($this->autoriza)->post(route('tienda.admin.personal-coupon.approve', $d));
        $codigo = $d->fresh()->coupon->code;
        $this->actingAs($this->pide)->post(route('tienda.admin.personal-coupon.cancel', $d))->assertRedirect();
        $this->carritoDe($this->cliente);
        $this->post(route('cart.coupon.apply'), ['cupon' => $codigo])->assertSessionHas('cupon_error');
    }

    #[Test]
    public function con_monto_fijo_envio_gratis_y_compra_minima()
    {
        $this->pedir(['tipo' => 'monto', 'valor' => 50, 'minimo' => 300]);
        $c = CuponPersonal::firstOrFail();
        $this->assertSame('Q50.00 de descuento en compras desde Q300.00', $c->beneficioTexto());
        $this->actingAs($this->autoriza)->post(route('tienda.admin.personal-coupon.approve', $c));
        $this->carritoDe($this->cliente, 200);
        $this->post(route('cart.coupon.apply'), ['cupon' => $c->fresh()->coupon->code]);
        $this->assertEquals(0, $this->descuento());
        $this->post(route('cart.add', Product::where('sku', 'P200')->first()));
        $this->assertEquals(-50, $this->descuento());

        $this->pedir(['tipo' => 'envio_gratis', 'valor' => '']);
        $this->assertSame('Envío gratis', CuponPersonal::latest('id')->first()->beneficioTexto());
    }

    // ---------------------------------------------------------------- cumpleaños

    private function cumpleanero(string $nacio, string $registro = '-60 days'): User
    {
        $u = $this->cliente;
        $u->forceFill(['birth_date' => $nacio, 'birth_date_set_at' => now()->modify($registro)])->save();

        return $u->fresh();
    }

    #[Test]
    public function en_su_semana_de_cumpleanos_recibe_su_cupon_una_sola_vez()
    {
        $this->travelTo(Carbon::parse('2026-12-10 10:00', 'America/Guatemala'));
        $u = $this->cumpleanero('1990-12-12');

        $this->actingAs($u)->get(route('home', ['section' => 'coupons']))->assertOk()->assertDontSee('Tu regalo de cumpleaños');
        $this->travelTo(Carbon::parse('2026-12-11 10:00', 'America/Guatemala')); // el día anterior
        $this->actingAs($u)->get(route('home', ['section' => 'coupons']))->assertSee('Tu regalo de cumpleaños')->assertSee('10% de descuento');
        $c = CuponPersonal::where('origen', 'cumpleanos')->firstOrFail();
        $this->assertStringStartsWith('CUMPLE-', $c->coupon->code);
        $this->assertSame('2026-12-19', $c->expires_at->format('Y-m-d'));
        Notification::assertSentTo($u, CuponPersonalParaCliente::class);

        $this->get(route('home'));
        $this->artisan('tienda:cupones-cumpleanos');
        $this->assertSame(1, CuponPersonal::count());

        $this->travelTo(Carbon::parse('2026-12-20 10:00', 'America/Guatemala'));
        $this->carritoDe($u);
        $this->post(route('cart.coupon.apply'), ['cupon' => $c->coupon->code])->assertSessionHas('cupon_error');
    }

    #[Test]
    public function quien_acaba_de_registrar_la_fecha_no_recibe_cupon()
    {
        $this->travelTo(Carbon::parse('2026-12-12 10:00', 'America/Guatemala'));
        $this->actingAs($this->cliente)->put(route('profile.update'), ['firstname' => 'Ana', 'lastname' => 'P', 'email' => 'ana@example.com', 'type' => 'individual', 'birth_date' => '1990-12-12']);
        $this->assertSame('1990-12-12', Carbon::parse($this->cliente->fresh()->birth_date)->format('Y-m-d'));
        $this->get(route('home'));
        $this->assertSame(0, CuponPersonal::count());

        // Y no la puede cambiar después
        $this->put(route('profile.update'), ['firstname' => 'Ana', 'lastname' => 'P', 'email' => 'ana@example.com', 'type' => 'individual', 'birth_date' => '1990-01-01']);
        $this->assertSame('1990-12-12', Carbon::parse($this->cliente->fresh()->birth_date)->format('Y-m-d'));
    }

    #[Test]
    public function el_cupon_de_cumpleanos_se_configura_o_se_apaga()
    {
        $this->travelTo(Carbon::parse('2026-07-01 10:00', 'America/Guatemala'));
        $u = $this->cumpleanero('1990-07-01');

        Settings::set(Ajustes::CUMPLE_TIPO, 'ninguno');
        $this->artisan('tienda:cupones-cumpleanos');
        $this->assertSame(0, CuponPersonal::count());

        Settings::set(Ajustes::CUMPLE_TIPO, 'envio_gratis');
        Settings::set(Ajustes::CUMPLE_MINIMO, '150');
        $this->artisan('tienda:cupones-cumpleanos');
        $this->assertSame('Envío gratis en compras desde Q150.00', CuponPersonal::firstOrFail()->beneficioTexto());
    }

    #[Test]
    public function cumpleanos_en_cambio_de_ano_y_29_de_febrero()
    {
        $u = $this->cumpleanero('1990-12-31');
        $this->assertNotNull(CuponesPersonales::cumpleanosVigente($u, Carbon::parse('2027-01-05')));
        $this->assertNull(CuponesPersonales::cumpleanosVigente($u, Carbon::parse('2027-01-09')));

        $u = $this->cumpleanero('1992-02-29');
        $this->assertSame('2027-02-28', CuponesPersonales::cumpleanosVigente($u, Carbon::parse('2027-03-01'))->format('Y-m-d'));
    }

    #[Test]
    public function la_promocion_interna_del_cupon_no_se_ve_ni_se_toca_desde_promociones()
    {
        $navidad = \Vanilo\Promotion\Models\PromotionProxy::create(['name' => 'Navidad', 'priority' => 10]);
        $this->pedir();
        $c = CuponPersonal::firstOrFail();
        $c->activar($this->autoriza->id);
        $c->refresh();
        $promo = $c->promotion_id;
        $this->assertNotNull($promo);

        // La lista de Promociones muestra Navidad, no la promoción interna del cupón, y avisa
        $html = $this->actingAs($this->pide)->get(route('vanilo.admin.promotion.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Navidad', $html);
        $this->assertStringNotContainsString(route('vanilo.admin.promotion.show', $promo) . '"', $html);
        $this->assertStringContainsString('id="aviso-cupones-personales"', $html);

        // Abrirla, editarla, borrarla o tocar su código lleva al cupón personal y no cambia nada
        $alCupon = route('tienda.admin.personal-coupon.show', $c);
        $this->get(route('vanilo.admin.promotion.show', $promo))->assertRedirect($alCupon);
        $this->get(route('vanilo.admin.promotion.edit', $promo))->assertRedirect($alCupon);
        $this->delete(route('vanilo.admin.promotion.destroy', $promo))->assertRedirect($alCupon);
        $this->get(route('vanilo.admin.coupon.edit', [$promo, $c->coupon_id]))->assertRedirect($alCupon);
        $this->assertNotNull(\Vanilo\Promotion\Models\PromotionProxy::find($promo));
        $this->assertNotNull($c->fresh()->coupon);

        // Las demás promociones se siguen abriendo normal
        $this->get(route('vanilo.admin.promotion.show', $navidad))->assertOk();

        // Un cliente no llega a la promoción ni al cupón (lo frena la revisión normal de permisos)
        $this->actingAs($this->cliente)->get(route('vanilo.admin.promotion.show', $promo))->assertForbidden();
    }

    #[Test]
    public function pedir_el_cupon_varias_veces_crea_uno_solo_y_autorizar_dos_veces_no_falla()
    {
        $this->pedir()->assertRedirect();
        $c = CuponPersonal::firstOrFail();
        $this->pedir()->assertRedirect(route('tienda.admin.personal-coupon.show', $c));
        $this->pedir()->assertRedirect(route('tienda.admin.personal-coupon.show', $c));
        $this->assertSame(1, CuponPersonal::count());

        // Otro valor es otro cupón
        $this->pedir(['valor' => 15])->assertRedirect();
        $this->assertSame(2, CuponPersonal::count());

        $this->actingAs($this->autoriza)->post(route('tienda.admin.personal-coupon.approve', $c))->assertRedirect();
        $this->actingAs($this->autoriza)->post(route('tienda.admin.personal-coupon.approve', $c))->assertRedirect(route('tienda.admin.personal-coupon.show', $c));
        $this->assertSame(CuponPersonal::ACTIVO, $c->fresh()->status);
        Notification::assertSentToTimes($this->cliente, CuponPersonalParaCliente::class, 1);
    }
}
