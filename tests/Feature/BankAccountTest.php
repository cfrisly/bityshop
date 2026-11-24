<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Notifications\CuentaBancariaModificada;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Konekt\Acl\Models\RoleProxy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Payment\Models\PaymentMethod;

class BankAccountTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $email, array $roles = [], string $tipo = 'admin'): User
    {
        $u = User::create(['name' => 'Usuario ' . $email, 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => $roles ? $tipo : 'client']);
        $u->email_verified_at = now();
        $u->save();
        foreach ($roles as $rol) {
            $u->assignRole(RoleProxy::firstOrCreate(['name' => $rol]));
        }

        return $u;
    }

    private function datos(array $cambios = []): array
    {
        return $cambios + ['bank_name' => 'Banco Industrial', 'account_type' => 'monetaria', 'currency' => 'GTQ', 'number' => '123-456789-0', 'holder' => 'BityShop, S.A.', 'is_active' => 1];
    }

    #[Test]
    public function la_migracion_deja_ejemplos_ocultos_en_quetzales_y_dolares()
    {
        $this->assertSame(3, BankAccount::count());
        $this->assertSame(0, BankAccount::where('is_active', true)->count());
        $this->assertEqualsCanonicalizing(['GTQ', 'USD'], BankAccount::pluck('currency')->unique()->values()->all());
    }

    #[Test]
    public function solo_gerente_admin_y_superusuario_pueden_ver_y_cambiar_las_cuentas()
    {
        Notification::fake();
        $admin = $this->usuario('admin@example.com', ['admin']);
        $sinRol = $this->usuario('vendedor@example.com', ['vendedor']);
        $cliente = $this->usuario('cliente@example.com');
        $gerente = $this->usuario('gerente@example.com', ['gerente']);
        $otroGerente = $this->usuario('gerente2@example.com', ['gerente']);
        $cuenta = BankAccount::first();

        foreach ([$sinRol, $cliente] as $u) {
            $this->actingAs($u)->get(route('tienda.admin.bank-account.index'))->assertForbidden();
            $this->actingAs($u)->post(route('tienda.admin.bank-account.store'), $this->datos())->assertForbidden();
            $this->actingAs($u)->put(route('tienda.admin.bank-account.update', $cuenta), $this->datos(['number' => '999']))->assertForbidden();
            $this->actingAs($u)->delete(route('tienda.admin.bank-account.destroy', $cuenta))->assertForbidden();
        }
        $this->assertSame(3, BankAccount::count());
        $this->assertNotSame('999', $cuenta->fresh()->number);

        $this->actingAs($admin)->get(route('tienda.admin.bank-account.index'))->assertOk();
        $this->actingAs($gerente)->get(route('tienda.admin.bank-account.index'))->assertOk()->assertSee('Cuentas en Quetzales (Q)');
        $this->actingAs($gerente)->post(route('tienda.admin.bank-account.store'), $this->datos(['currency' => 'USD', 'number' => '555-000111-2']))->assertRedirect();
        $nueva = BankAccount::where('number', '555-000111-2')->firstOrFail();
        $this->assertSame($gerente->id, (int) $nueva->created_by);
        Notification::assertSentTo($otroGerente, CuentaBancariaModificada::class);
        Notification::assertNotSentTo($gerente, CuentaBancariaModificada::class);
    }

    #[Test]
    public function el_numero_de_cuenta_solo_acepta_numeros_guiones_y_espacios()
    {
        $gerente = $this->usuario('gerente@example.com', ['gerente']);
        $this->actingAs($gerente)->post(route('tienda.admin.bank-account.store'), $this->datos(['number' => '<script>1</script>']))
            ->assertSessionHasErrors('number');
    }

    #[Test]
    public function el_cliente_ve_las_cuentas_activas_en_quetzales_y_dolares_al_pagar_por_transferencia()
    {
        Notification::fake();
        BankAccount::query()->delete();
        BankAccount::create($this->datos(['number' => '111-111111-1']));
        BankAccount::create($this->datos(['currency' => 'USD', 'bank_name' => 'BAM', 'number' => '222-222222-2']));
        BankAccount::create($this->datos(['number' => '333-333333-3', 'is_active' => false]));

        $cliente = $this->usuario('cliente@example.com');
        $pago = PaymentMethod::create(['name' => 'Transferencia Bancaria', 'gateway' => 'null', 'is_enabled' => true]);
        $this->actingAs($cliente)->followingRedirects()->post(route('gift-cards.buy'), ['confirmado' => 1, 'monto' => 250, 'paymentMethod' => $pago->id])
            ->assertOk()->assertSee('111-111111-1')->assertSee('222-222222-2')->assertDontSee('333-333333-3');

        $this->actingAs($cliente)->get(route('home', ['section' => 'orders']))
            ->assertOk()
            ->assertSee('Cuentas en quetzales (Q)')
            ->assertSee('Cuentas en dólares (US$)')
            ->assertSee('222-222222-2')
            ->assertDontSee('333-333333-3');
    }

    #[Test]
    public function contra_entrega_no_muestra_cuentas()
    {
        Notification::fake();
        BankAccount::query()->update(['is_active' => true]);
        $cliente = $this->usuario('cliente@example.com');
        $pago = PaymentMethod::create(['name' => 'Pago contra entrega', 'gateway' => 'null', 'is_enabled' => true]);
        $order = \Vanilo\Order\Models\OrderProxy::create(['number' => 'CE-1', 'status' => 'pending', 'user_id' => $cliente->id, 'ordered_at' => now()]);
        $order->items()->create(['product_type' => 'product', 'product_id' => 1, 'name' => 'Reloj', 'quantity' => 1, 'price' => 200]);
        $html = view('checkout._instrucciones_pago', ['order' => $order, 'paymentMethod' => $pago])->render();
        $this->assertStringContainsString('Pago contra entrega', $html);
        $this->assertStringNotContainsString('000-000000-0', $html);
    }

    #[Test]
    public function el_superusuario_tiene_todos_los_permisos_y_ve_la_opcion_en_el_menu()
    {
        Notification::fake();
        $super = $this->usuario('super@example.com', [\App\Support\Superusuario::ROL]);

        $this->actingAs($super)->get(route('tienda.admin.bank-account.index'))->assertOk();
        $this->actingAs($super)->get(route('vanilo.admin.order.index'))->assertOk()->assertSee(route('tienda.admin.bank-account.index'));
        $this->actingAs($super)->post(route('tienda.admin.bank-account.store'), $this->datos(['number' => '777-777777-7']))->assertRedirect();
        $this->assertTrue(BankAccount::where('number', '777-777777-7')->exists());

        // Un permiso nuevo que se cree después también lo tiene
        \Konekt\Acl\Models\PermissionProxy::create(['name' => 'permiso de prueba futuro']);
        app(\Konekt\Acl\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertTrue($super->fresh()->can('permiso de prueba futuro'));
        $this->assertTrue($super->fresh()->can('approve gift cards'));
    }

    #[Test]
    public function sin_cuentas_visibles_se_muestra_xxxx_en_todos_los_lugares()
    {
        Notification::fake();
        $cliente = $this->usuario('cliente@example.com');
        $pago = PaymentMethod::create(['name' => 'Transferencia Bancaria', 'gateway' => 'null', 'is_enabled' => true]);
        $this->actingAs($cliente);
        $datos = ['monto' => 250, 'paymentMethod' => $pago->id];
        $ve = fn ($r) => $r->assertOk()->assertSee('XXXX-XXXXXX-X')->assertSee('Todavía no transfieras')
            ->assertSee('Cuentas en quetzales (Q)')->assertSee('Cuentas en dólares (US$)')->assertDontSee('000-000000-0');

        $ve($this->get(route('gift-cards.index')));                                    // al elegir transferencia
        $ve($this->post(route('gift-cards.review'), $datos));                           // confirmar
        $ve($this->followingRedirects()->post(route('gift-cards.buy'), $datos + ['confirmado' => 1]));        // gracias
        $ve($this->get(route('home', ['section' => 'orders'])));                        // Mis pedidos
        $this->get(route('home', ['section' => 'gift-cards']))->assertSee('Cuentas para pagar tu tarjeta de regalo')->assertSee('XXXX-XXXXXX-X');

        $order = \Vanilo\Order\Models\OrderProxy::firstOrFail();
        $correo = (string) (new \App\Notifications\PedidoRecibido($order, $pago))->toMail($cliente)->render();
        $this->assertStringContainsString('XXXX-XXXXXX-X', $correo);
        $this->assertStringContainsString('Todavía no transfieras', $correo);

        $gerente = $this->usuario('gerente@example.com', ['gerente']);
        $this->actingAs($gerente)->get(route('tienda.admin.bank-account.index'))->assertOk()->assertSee('No hay ninguna cuenta visible');

        // En cuanto hay una cuenta visible, desaparece el XXXX
        BankAccount::create($this->datos(['number' => '111-111111-1']));
        $this->actingAs($cliente);
        foreach ([route('gift-cards.index'), route('home', ['section' => 'orders']), route('home', ['section' => 'gift-cards'])] as $url) {
            $this->get($url)->assertOk()->assertSee('111-111111-1')->assertDontSee('XXXX-XXXXXX-X')->assertDontSee('Todavía no transfieras');
        }
        $this->actingAs($gerente)->get(route('tienda.admin.bank-account.index'))->assertDontSee('No hay ninguna cuenta visible');
    }
}
