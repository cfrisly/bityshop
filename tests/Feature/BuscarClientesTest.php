<?php

namespace Tests\Feature;

use App\Support\Superusuario;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Konekt\Customer\Models\CustomerProxy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BuscarClientesTest extends TestCase
{
    use RefreshDatabase;

    private function cliente(string $nombre, string $apellido, string $correo, string $creado, array $extra = [])
    {
        $c = CustomerProxy::create(['type' => 'individual', 'firstname' => $nombre, 'lastname' => $apellido, 'email' => $correo] + $extra);
        $c->forceFill(['created_at' => $creado])->saveQuietly();

        return $c;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::create(['name' => 'Jefa', 'email' => 'jefa@example.com', 'password' => bcrypt('x12345678'), 'type' => 'admin']);
        $admin->assignRole(Superusuario::sincronizar());
        $this->actingAs($admin);

        $this->cliente('Ana', 'López', 'ana@example.com', '2026-11-03 10:00:00', ['phone' => '55551234', 'tax_nr' => '1234567-8']);
        $this->cliente('Beto', 'Ruiz', 'beto@gmail.com', '2026-11-20 23:59:00');
        $this->cliente('Carla', 'López', 'carla@empresa.gt', '2026-12-01 00:00:00', ['is_active' => false]);
    }

    private function nombres(array $q): array
    {
        $r = $this->get(route('appshell.customer.index', $q))->assertOk();

        return $r->viewData('customers')->getCollection()->pluck('firstname')->all();
    }

    #[Test]
    public function busca_por_nombre_apellido_correo_telefono_y_nit(): void
    {
        $this->assertSame(['Carla', 'Ana'], $this->nombres(['buscar' => 'lópez']));
        $this->assertSame(['Ana'], $this->nombres(['buscar' => 'ana lópez']));
        $this->assertSame(['Beto'], $this->nombres(['buscar' => 'gmail']));
        $this->assertSame(['Ana'], $this->nombres(['buscar' => '5555']));
        $this->assertSame(['Ana'], $this->nombres(['buscar' => '1234567-8']));
        $this->assertSame([], $this->nombres(['buscar' => 'nadie']));
    }

    #[Test]
    public function busca_por_el_correo_de_su_cuenta(): void
    {
        $u = User::create(['name' => 'Dani', 'email' => 'dani@outlook.com', 'password' => bcrypt('x12345678')]);
        CustomerProxy::find($u->customer_id)->update(['email' => 'otro@example.com']);

        $this->assertSame(['Dani'], $this->nombres(['buscar' => 'outlook']));
    }

    #[Test]
    public function filtra_por_rango_de_fechas_incluyendo_ambos_dias(): void
    {
        $this->assertSame(['Beto', 'Ana'], $this->nombres(['desde' => '2026-11-01', 'hasta' => '2026-11-20']));
        $this->assertSame(['Ana'], $this->nombres(['desde' => '2026-11-03', 'hasta' => '2026-11-03']));
        $this->assertSame(['Carla'], $this->nombres(['desde' => '2026-11-21']));
        $this->assertSame(['Ana'], $this->nombres(['hasta' => '2026-11-19']));
        // Al revés se corrige solo; una fecha inválida se ignora
        $this->assertSame(['Beto', 'Ana'], $this->nombres(['desde' => '2026-11-20', 'hasta' => '2026-11-01']));
        $this->assertCount(3, $this->nombres(['desde' => 'ayer']));
    }

    #[Test]
    public function combina_texto_fechas_y_estado_y_muestra_el_resumen(): void
    {
        $this->assertSame(['Ana'], $this->nombres(['buscar' => 'lópez', 'is_active' => '1']));
        $this->assertSame(['Carla'], $this->nombres(['buscar' => 'lópez', 'is_active' => '0']));

        $this->get(route('appshell.customer.index', ['desde' => '2026-11-01', 'hasta' => '2026-11-30']))
            ->assertSee('2 clientes')->assertSee('creados del 01/11/2026 al 30/11/2026');
        $this->get(route('appshell.customer.index', ['buscar' => 'nadie']))->assertSee('No hay clientes que coincidan');
    }

    #[Test]
    public function un_empleado_sin_permiso_sigue_sin_entrar(): void
    {
        $emp = User::create(['name' => 'Emp', 'email' => 'emp@example.com', 'password' => bcrypt('x12345678'), 'type' => 'admin']);
        $this->actingAs($emp)->get(route('appshell.customer.index', ['buscar' => 'ana']))->assertForbidden();
    }
}
