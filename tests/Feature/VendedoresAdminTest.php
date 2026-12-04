<?php

namespace Tests\Feature;

use App\Models\Seller;
use App\Notifications\BienvenidaVendedor;
use App\Support\Superusuario;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Konekt\Acl\Models\RoleProxy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class VendedoresAdminTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $email, array $roles = [], string $tipo = 'admin'): User
    {
        $u = User::create(['name' => 'Usuario ' . $email, 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => $roles ? $tipo : 'client']);
        foreach ($roles as $rol) {
            $u->assignRole(RoleProxy::firstOrCreate(['name' => $rol]));
        }

        return $u;
    }

    private function datos(array $cambios = []): array
    {
        return $cambios + ['name' => 'Marta López', 'email' => 'marta@example.com', 'business_name' => 'Artesanías Doña Marta', 'phone' => '5555-1234', 'tax_nr' => '1234567-8', 'is_active' => 1];
    }

    #[Test]
    public function solo_superusuario_y_admin_pueden_ver_y_dar_de_alta_vendedores()
    {
        Notification::fake();
        $gerente = $this->usuario('gerente@example.com', ['gerente']);
        $cliente = $this->usuario('cliente@example.com');

        foreach ([$gerente, $cliente] as $u) {
            $this->actingAs($u)->get(route('tienda.admin.seller.index'))->assertForbidden();
            $this->actingAs($u)->get(route('tienda.admin.seller.create'))->assertForbidden();
            $this->actingAs($u)->post(route('tienda.admin.seller.store'), $this->datos())->assertForbidden();
        }
        $this->assertSame(0, Seller::count());

        auth()->logout();
        $this->get(route('tienda.admin.seller.index'))->assertRedirect(route('login'));

        $admin = $this->usuario('admin@example.com', ['admin']);
        $this->actingAs($admin)->get(route('tienda.admin.seller.index'))->assertOk()->assertSee('Todavía no hay vendedores.');
        $this->actingAs($admin)->get(route('tienda.admin.seller.create'))->assertOk();

        $super = $this->usuario('super@example.com', [Superusuario::ROL]);
        $this->actingAs($super)->get(route('tienda.admin.seller.index'))->assertOk();
    }

    #[Test]
    public function el_menu_muestra_vendedores_debajo_de_clientes_solo_a_quien_tiene_permiso()
    {
        $admin = $this->usuario('admin@example.com', ['admin']);
        $html = $this->actingAs($admin)->get(route('appshell.customer.index'))->assertOk()->getContent();
        $this->assertStringContainsString(route('tienda.admin.seller.index'), $html);
        $this->assertGreaterThan(strpos($html, route('appshell.customer.index') . '?is_active=1'), strpos($html, route('tienda.admin.seller.index')));

        $gerente = $this->usuario('gerente@example.com', ['gerente']);
        $gerente->roles->first()->givePermissionTo('list customers');
        $this->actingAs($gerente)->get(route('appshell.customer.index'))->assertOk()->assertDontSee(route('tienda.admin.seller.index'));
    }

    #[Test]
    public function con_correo_nuevo_se_crea_su_cuenta_y_le_llega_el_enlace_para_crear_su_contrasena()
    {
        Notification::fake();
        $admin = $this->usuario('admin@example.com', ['admin']);

        $this->actingAs($admin)->post(route('tienda.admin.seller.store'), $this->datos(['email' => 'Marta@Example.com']))
            ->assertRedirect(route('tienda.admin.seller.index'));

        $vendedor = Seller::firstOrFail();
        $usuario = $vendedor->user;
        $this->assertSame('marta@example.com', $usuario->email);
        $this->assertSame('Marta López', $usuario->name);
        $this->assertFalse($usuario->type->isAdmin(), 'el vendedor no entra al panel del administrador');
        $this->assertTrue($usuario->hasRole(Seller::ROL));
        $this->assertNotNull($usuario->email_verified_at);
        $this->assertSame('Artesanías Doña Marta', $vendedor->business_name);
        $this->assertTrue($vendedor->is_active);
        $this->assertSame($admin->id, $vendedor->created_by);

        Notification::assertSentTo($usuario, BienvenidaVendedor::class, function ($n) use ($usuario) {
            $correo = $n->toMail($usuario);

            return $n->cuentaNueva && str_contains($correo->actionUrl, '/password/reset/');
        });

        $this->actingAs($admin)->get(route('tienda.admin.seller.index'))->assertOk()
            ->assertSee('Artesanías Doña Marta')->assertSee('marta@example.com');
    }

    #[Test]
    public function un_cliente_que_ya_existe_pasa_a_ser_tambien_vendedor_sin_crear_otra_cuenta()
    {
        Notification::fake();
        $admin = $this->usuario('admin@example.com', ['admin']);
        $cliente = $this->usuario('marta@example.com');
        $usuarios = User::count();

        $this->actingAs($admin)->post(route('tienda.admin.seller.store'), $this->datos())->assertRedirect();

        $this->assertSame($usuarios, User::count());
        $this->assertSame($cliente->id, Seller::firstOrFail()->user_id);
        $this->assertTrue($cliente->fresh()->hasRole(Seller::ROL));
        Notification::assertSentTo($cliente, BienvenidaVendedor::class, fn ($n) => !$n->cuentaNueva);

        // Otra vez el mismo correo: ya es vendedor
        $this->actingAs($admin)->post(route('tienda.admin.seller.store'), $this->datos())->assertSessionHasErrors('email');
        $this->assertSame(1, Seller::count());
    }

    #[Test]
    public function no_se_puede_dar_de_alta_con_el_correo_de_un_empleado_ni_sin_datos()
    {
        Notification::fake();
        $admin = $this->usuario('admin@example.com', ['admin']);

        $this->actingAs($admin)->post(route('tienda.admin.seller.store'), $this->datos(['email' => 'admin@example.com']))->assertSessionHasErrors('email');
        $this->actingAs($admin)->post(route('tienda.admin.seller.store'), ['email' => 'x@example.com'])->assertSessionHasErrors(['name', 'business_name']);
        $this->actingAs($admin)->post(route('tienda.admin.seller.store'), $this->datos(['phone' => '<script>']))->assertSessionHasErrors('phone');
        $this->assertSame(0, Seller::count());
    }

    #[Test]
    public function el_admin_puede_editar_y_desactivar_un_vendedor()
    {
        Notification::fake();
        $admin = $this->usuario('admin@example.com', ['admin']);
        $this->actingAs($admin)->post(route('tienda.admin.seller.store'), $this->datos());
        $vendedor = Seller::firstOrFail();

        $this->actingAs($admin)->get(route('tienda.admin.seller.edit', $vendedor))->assertOk()->assertSee('marta@example.com');
        $this->actingAs($admin)->put(route('tienda.admin.seller.update', $vendedor), ['business_name' => 'Doña Marta Artesanías', 'is_active' => 0])
            ->assertRedirect(route('tienda.admin.seller.index'));

        $vendedor->refresh();
        $this->assertSame('Doña Marta Artesanías', $vendedor->business_name);
        $this->assertFalse($vendedor->is_active);

        $gerente = $this->usuario('gerente@example.com', ['gerente']);
        $this->actingAs($gerente)->put(route('tienda.admin.seller.update', $vendedor), ['business_name' => 'X'])->assertForbidden();
    }
}
