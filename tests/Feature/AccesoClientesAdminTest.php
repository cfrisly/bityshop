<?php

namespace Tests\Feature;

use App\Support\Superusuario;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Konekt\Acl\Models\Permission;
use Konekt\Acl\Models\Role;
use Konekt\Customer\Models\Customer;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Admin → Clientes: solo el superusuario y quien tenga el permiso; estar logueado no basta */
class AccesoClientesAdminTest extends TestCase
{
    use RefreshDatabase;

    private Customer $c;

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = Customer::create(['type' => 'individual', 'email' => 'x@example.com', 'firstname' => 'X', 'lastname' => 'Y']);
    }

    private function usuario(string $correo, ?string $tipo = null): User
    {
        $u = User::create(array_filter(['name' => 'U', 'email' => $correo, 'password' => bcrypt('x12345678'), 'type' => $tipo]));
        $u->forceFill(['email_verified_at' => now()])->save();

        return $u;
    }

    #[Test]
    public function sin_sesion_pide_iniciar_sesion(): void
    {
        $this->get(route('appshell.customer.index'))->assertRedirect(route('login'));
    }

    #[Test]
    public function un_cliente_logueado_no_entra(): void
    {
        $u = $this->usuario('cli@example.com');
        $this->actingAs($u)->get(route('appshell.customer.index'))->assertForbidden();
        $this->actingAs($u)->get(route('appshell.customer.show', $this->c))->assertForbidden();
    }

    #[Test]
    public function un_empleado_sin_permiso_no_entra(): void
    {
        $u = $this->usuario('emp@example.com', 'admin');
        $this->actingAs($u)->get(route('appshell.customer.index'))->assertForbidden();
        $this->actingAs($u)->get(route('appshell.customer.show', $this->c))->assertForbidden();
    }

    #[Test]
    public function con_permiso_de_ver_entra_pero_no_edita(): void
    {
        $rol = Role::create(['name' => 'lector']);
        $rol->givePermissionTo(Permission::firstOrCreate(['name' => 'list customers']), Permission::firstOrCreate(['name' => 'view customers']));
        $u = $this->usuario('lec@example.com', 'admin');
        $u->assignRole($rol);

        $this->actingAs($u)->get(route('appshell.customer.index'))->assertOk();
        $this->actingAs($u)->get(route('appshell.customer.show', $this->c))->assertOk();
        $this->actingAs($u)->get(route('appshell.customer.edit', $this->c))->assertForbidden();
    }

    #[Test]
    public function el_superusuario_entra(): void
    {
        $u = $this->usuario('super@example.com', 'admin');
        $u->assignRole(Superusuario::sincronizar());

        $this->actingAs($u)->get(route('appshell.customer.index'))->assertOk();
        $this->actingAs($u)->get(route('appshell.customer.show', $this->c))->assertOk();
        $this->actingAs($u)->get(route('appshell.customer.edit', $this->c))->assertOk();
    }
}
