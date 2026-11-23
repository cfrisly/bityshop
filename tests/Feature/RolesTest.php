<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Konekt\Acl\Models\RoleProxy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $rol): User
    {
        $u = User::create(['name' => ucfirst($rol), 'email' => "$rol@example.com", 'password' => bcrypt('secreta123'), 'type' => 'admin']);
        $u->email_verified_at = now();
        $u->save();
        $u->assignRole(RoleProxy::where('name', $rol)->firstOrFail());

        return $u;
    }

    #[Test]
    public function existen_los_roles_auxiliar_y_analista()
    {
        $this->assertTrue(RoleProxy::where('name', 'auxiliar')->exists());
        $this->assertTrue(RoleProxy::where('name', 'analista')->exists());
    }

    #[Test]
    public function el_auxiliar_atiende_pedidos_pero_no_ve_configuracion_delicada()
    {
        $u = $this->usuario('auxiliar');
        $this->assertTrue($u->can('edit orders'));
        $this->assertTrue($u->can('edit products'));
        $this->assertFalse($u->can('delete orders'));
        $this->assertFalse($u->can('approve gift cards'));

        $this->actingAs($u)->get(route('vanilo.admin.order.index'))->assertOk();
        $this->actingAs($u)->get(route('tienda.admin.bank-account.index'))->assertForbidden();
        $this->actingAs($u)->get(route('appshell.user.index'))->assertForbidden();
    }

    #[Test]
    public function el_analista_solo_consulta()
    {
        $u = $this->usuario('analista');
        $this->assertTrue($u->can('view orders'));
        $this->assertFalse($u->can('edit orders'));
        $this->assertFalse($u->can('edit products'));

        $this->actingAs($u)->get(route('vanilo.admin.order.index'))->assertOk();
        $this->actingAs($u)->get(route('vanilo.admin.product.create'))->assertForbidden();
        $this->actingAs($u)->get(route('tienda.admin.bank-account.index'))->assertForbidden();
        $this->actingAs($u)->get(route('appshell.role.index'))->assertForbidden();
    }
}
