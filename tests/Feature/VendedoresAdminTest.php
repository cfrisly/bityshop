<?php

namespace Tests\Feature;

use App\Models\Seller;
use App\Notifications\SolicitudVendedor;
use App\Support\Superusuario;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Konekt\Acl\Models\RoleProxy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Vendedores: el cliente envía su solicitud desde Mi cuenta y la administración la aprueba o rechaza */
class VendedoresAdminTest extends TestCase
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

    private function solicitud(array $cambios = []): array
    {
        return $cambios + ['business_name' => 'Artesanías Doña Marta', 'phone' => '5555-1234', 'tax_nr' => '1234567-8',
            'description' => 'Tejidos y bolsas hechas a mano', 'acepto' => 1];
    }

    private function pedir(User $cliente, array $cambios = []): Seller
    {
        $this->actingAs($cliente)->post(route('seller.request'), $this->solicitud($cambios))
            ->assertRedirect(route('home', ['section' => 'vender']));

        return Seller::where('user_id', $cliente->id)->firstOrFail();
    }

    #[Test]
    public function el_cliente_envia_su_solicitud_desde_mi_cuenta_y_avisa_a_la_administracion()
    {
        Notification::fake();
        $admin = $this->usuario('admin@example.com', ['admin']);
        $gerente = $this->usuario('gerente@example.com', ['gerente']);
        $cliente = $this->usuario('marta@example.com');

        $this->actingAs($cliente)->get(route('home', ['section' => 'vender']))->assertOk()
            ->assertSee('Vender en la tienda')->assertSee('Enviar solicitud');

        $vendedor = $this->pedir($cliente);
        $this->assertTrue($vendedor->pendiente());
        $this->assertFalse($vendedor->is_active);
        $this->assertFalse($cliente->fresh()->hasRole(Seller::ROL), 'todavía no es vendedor');
        Notification::assertSentTo($admin, SolicitudVendedor::class, fn ($n) => $n->tipo === 'nueva');
        Notification::assertNotSentTo([$gerente, $cliente], SolicitudVendedor::class);

        $this->actingAs($cliente)->get(route('home', ['section' => 'vender']))->assertOk()
            ->assertSee('Tu solicitud está en revisión.')->assertDontSee('Enviar solicitud');

        // No puede enviar otra mientras está en revisión
        $this->actingAs($cliente)->post(route('seller.request'), $this->solicitud(['business_name' => 'Otro']))->assertSessionHas('error');
        $this->assertSame('Artesanías Doña Marta', $vendedor->fresh()->business_name);
        $this->assertSame(1, Seller::count());
    }

    #[Test]
    public function la_solicitud_necesita_sus_datos_y_un_invitado_o_empleado_no_puede_enviarla()
    {
        Notification::fake();
        $this->post(route('seller.request'), $this->solicitud())->assertRedirect(route('login'));

        $cliente = $this->usuario('marta@example.com');
        $this->actingAs($cliente)->post(route('seller.request'), ['acepto' => 0])
            ->assertSessionHasErrors(['business_name', 'phone', 'description', 'acepto']);

        $admin = $this->usuario('admin@example.com', ['admin']);
        $this->actingAs($admin)->post(route('seller.request'), $this->solicitud())->assertSessionHas('error');
        $this->assertSame(0, Seller::count());
    }

    #[Test]
    public function solo_superusuario_y_admin_pueden_ver_y_aprobar_solicitudes()
    {
        Notification::fake();
        $vendedor = $this->pedir($this->usuario('marta@example.com'));
        $gerente = $this->usuario('gerente@example.com', ['gerente']);
        $otro = $this->usuario('otro@example.com');

        foreach ([$gerente, $otro] as $u) {
            $this->actingAs($u)->get(route('tienda.admin.seller.index'))->assertForbidden();
            $this->actingAs($u)->post(route('tienda.admin.seller.approve', $vendedor))->assertForbidden();
            $this->actingAs($u)->post(route('tienda.admin.seller.reject', $vendedor), ['rejection_reason' => 'No aplica'])->assertForbidden();
        }
        $this->assertTrue($vendedor->fresh()->pendiente());

        $admin = $this->usuario('admin@example.com', ['admin']);
        $this->actingAs($admin)->get(route('tienda.admin.seller.index'))->assertOk()
            ->assertSee('Artesanías Doña Marta')->assertSee('Tejidos y bolsas hechas a mano')->assertSee('Aprobar');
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
    public function al_aprobar_se_le_habilita_mi_negocio_y_recibe_un_correo()
    {
        Notification::fake();
        $cliente = $this->usuario('marta@example.com');
        $vendedor = $this->pedir($cliente);
        $admin = $this->usuario('admin@example.com', ['admin']);

        $this->actingAs($admin)->post(route('tienda.admin.seller.approve', $vendedor))->assertRedirect();

        $vendedor->refresh();
        $this->assertTrue($vendedor->aprobado());
        $this->assertTrue($vendedor->puedeVender());
        $this->assertSame($admin->id, $vendedor->reviewed_by);
        $this->assertTrue($cliente->fresh()->hasRole(Seller::ROL));
        $this->assertFalse($cliente->fresh()->type->isAdmin(), 'sigue siendo cliente: no entra al panel del administrador');
        Notification::assertSentTo($cliente, SolicitudVendedor::class, fn ($n) => $n->tipo === 'aprobada');

        $this->actingAs($cliente)->get(route('home', ['section' => 'vender']))->assertOk()
            ->assertSee('Mi negocio')->assertSee('¡Ya eres vendedor!');

        // Ya revisada: no se aprueba ni rechaza otra vez
        $this->actingAs($admin)->post(route('tienda.admin.seller.reject', $vendedor), ['rejection_reason' => 'Cambio de opinión']);
        $this->assertTrue($vendedor->fresh()->aprobado());

        // Pausar desde el admin
        $this->actingAs($admin)->put(route('tienda.admin.seller.update', $vendedor), ['business_name' => 'Doña Marta', 'is_active' => 0])->assertRedirect();
        $this->assertFalse($vendedor->fresh()->puedeVender());
        $this->actingAs($cliente)->get(route('home', ['section' => 'vender']))->assertSee('Tu cuenta de vendedor está pausada.');
    }

    #[Test]
    public function al_rechazar_se_le_avisa_el_motivo_y_puede_enviarla_otra_vez()
    {
        Notification::fake();
        $cliente = $this->usuario('marta@example.com');
        $vendedor = $this->pedir($cliente);
        $admin = $this->usuario('admin@example.com', ['admin']);

        $this->actingAs($admin)->post(route('tienda.admin.seller.reject', $vendedor), [])->assertSessionHasErrors('rejection_reason');
        $this->actingAs($admin)->post(route('tienda.admin.seller.reject', $vendedor), ['rejection_reason' => 'Falta el NIT del negocio'])->assertRedirect();

        $vendedor->refresh();
        $this->assertTrue($vendedor->rechazado());
        $this->assertFalse($cliente->fresh()->hasRole(Seller::ROL));
        Notification::assertSentTo($cliente, SolicitudVendedor::class, fn ($n) => $n->tipo === 'rechazada');

        $this->actingAs($cliente)->get(route('home', ['section' => 'vender']))->assertOk()
            ->assertSee('Falta el NIT del negocio')->assertSee('Enviar otra vez');

        $this->pedir($cliente, ['tax_nr' => '7654321-0']);
        $vendedor->refresh();
        $this->assertTrue($vendedor->pendiente());
        $this->assertNull($vendedor->rejection_reason);
        $this->assertSame('7654321-0', $vendedor->tax_nr);
        $this->assertSame(1, Seller::count());
    }
}
