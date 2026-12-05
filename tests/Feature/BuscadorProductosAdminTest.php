<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Konekt\Acl\Models\RoleProxy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Product\Models\ProductProxy;

/** Admin → Productos: buscador por nombre o código (SKU) */
class BuscadorProductosAdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $u = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => bcrypt('secreta123'), 'type' => 'admin']);
        $u->assignRole(RoleProxy::firstOrCreate(['name' => 'admin']));

        return $u;
    }

    private function producto(string $nombre, string $sku, string $estado = 'active')
    {
        return ProductProxy::create(['name' => $nombre, 'sku' => $sku, 'price' => 100, 'state' => $estado]);
    }

    private function nombres(string $html): array
    {
        return array_values(array_filter(['Audífonos JBL Live', 'Bocina JBL Flip', 'MacBook Air 2020', 'Laptop Dell 5400'], fn ($n) => str_contains($html, $n)));
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->producto('Audífonos JBL Live', 'AUD-JBL-01');
        $this->producto('Bocina JBL Flip', 'BOC-77');
        $this->producto('MacBook Air 2020', 'MAC-AIR-13');
        $this->producto('Laptop Dell 5400', 'LAP-DELL', 'inactive');
    }

    #[Test]
    public function se_ve_el_buscador_y_sin_buscar_salen_todos()
    {
        $html = $this->actingAs($this->admin())->get(route('vanilo.admin.product.index'))->assertOk()
            ->assertSee('id="buscar-producto"', false)->getContent();

        $this->assertCount(4, $this->nombres($html));
    }

    #[Test]
    public function busca_por_nombre_o_por_codigo()
    {
        $admin = $this->admin();

        $porNombre = $this->actingAs($admin)->get(route('vanilo.admin.product.index', ['buscar' => 'macbook']))->assertOk()->getContent();
        $this->assertSame(['MacBook Air 2020'], $this->nombres($porNombre));
        $this->assertStringContainsString('1 producto', $porNombre);

        $porCodigo = $this->actingAs($admin)->get(route('vanilo.admin.product.index', ['buscar' => 'boc-77']))->getContent();
        $this->assertSame(['Bocina JBL Flip'], $this->nombres($porCodigo));

        // Varias palabras: todas tienen que aparecer (en el nombre o en el código)
        $html = $this->actingAs($admin)->get(route('vanilo.admin.product.index', ['buscar' => '  jbl   aud ']))->getContent();
        $this->assertSame(['Audífonos JBL Live'], $this->nombres($html));

        $html = $this->actingAs($admin)->get(route('vanilo.admin.product.index', ['buscar' => 'JBL']))->getContent();
        $this->assertSame(['Audífonos JBL Live', 'Bocina JBL Flip'], $this->nombres($html));
    }

    #[Test]
    public function se_combina_con_el_filtro_de_estado_y_avisa_si_no_hay_resultados()
    {
        $admin = $this->admin();

        $html = $this->actingAs($admin)->get(route('vanilo.admin.product.index', ['buscar' => 'la', 'state' => 'inactive']))->getContent();
        $this->assertSame(['Laptop Dell 5400'], $this->nombres($html));
        // El formulario conserva el estado elegido
        $this->assertStringContainsString('name="state" value="inactive"', $html);

        $this->actingAs($admin)->get(route('vanilo.admin.product.index', ['buscar' => 'zzz%_']))->assertOk()
            ->assertSee('No hay productos con «zzz%_»', false);
    }

    #[Test]
    public function un_cliente_no_puede_ver_la_lista_de_productos_del_admin()
    {
        $cliente = User::create(['name' => 'Cliente', 'email' => 'cliente@example.com', 'password' => bcrypt('secreta123'), 'type' => 'client']);

        $this->actingAs($cliente)->get(route('vanilo.admin.product.index', ['buscar' => 'jbl']))->assertForbidden();
    }
}
