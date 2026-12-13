<?php

namespace Tests\Feature;

use App\Models\TableroPreferencia;
use App\Support\Tablero;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Konekt\Acl\Models\RoleProxy;
use Konekt\Menu\Facades\Menu;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Order\Models\OrderProxy;

/** Admin → Tablero: permisos, cálculo de ventas, datos en vivo y preferencias por usuario */
class TableroTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $email, array $roles = []): User
    {
        $u = User::create(['name' => 'Usuario ' . $email, 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => $roles ? 'admin' : 'client']);
        foreach ($roles as $rol) {
            $u->assignRole(RoleProxy::firstOrCreate(['name' => $rol]));
        }

        return $u;
    }

    private function admin(): User
    {
        // La migración ya le da «view dashboard» al rol admin
        return $this->usuario('admin@tablero.test', ['admin']);
    }

    private function pedido(string $estado, array $items, ?string $fecha = null)
    {
        $o = OrderProxy::create(['number' => 'T' . uniqid(), 'status' => $estado, 'currency' => 'GTQ']);
        foreach ($items as [$nombre, $precio, $cantidad]) {
            $o->items()->create(['product_type' => 'product', 'product_id' => 900 + crc32($nombre) % 90, 'name' => $nombre, 'price' => $precio, 'quantity' => $cantidad]);
        }
        if ($fecha) {
            $o->created_at = $fecha;
            $o->save();
        }

        return $o;
    }

    #[Test]
    public function solo_entra_quien_tiene_el_permiso_y_sale_primero_en_el_menu()
    {
        $this->get('/admin/tablero')->assertRedirect();
        $sinPermiso = $this->usuario('cajero@tablero.test', ['cajero']);
        $this->actingAs($sinPermiso)->get('/admin/tablero')->assertForbidden();
        $this->actingAs($sinPermiso)->getJson('/admin/tablero/datos')->assertForbidden();

        $this->actingAs($this->admin())->get('/admin/tablero')->assertOk()->assertSee('Personalizar')->assertSee('tb-g-ventas', false);
        $this->assertSame('tablero', Menu::get('appshell')->items->roots()->first()->name);
    }

    #[Test]
    public function las_ventas_no_cuentan_pedidos_cancelados_y_se_comparan_con_el_periodo_anterior()
    {
        $this->pedido('completed', [['Camisa', 100, 2]]);              // 200
        $this->pedido('pending', [['Gorra', 50, 1]]);                  // 50
        $this->pedido('cancelled', [['Reloj', 999, 1]]);               // no cuenta
        $this->pedido('completed', [['Viejo', 100, 1]], now()->subDays(40)->toDateTimeString()); // periodo anterior

        $d = $this->actingAs($this->admin())->getJson('/admin/tablero/datos?periodo=30d')->assertOk()->json();

        $this->assertEquals(250, $d['indicadores']['ventas']['valor']);
        $this->assertEquals(2, $d['indicadores']['pedidos']['valor']);
        $this->assertEquals(125, $d['indicadores']['ticket']['valor']);
        $this->assertEquals(100, $d['indicadores']['ventas']['anterior']);
        $this->assertEquals(150, $d['indicadores']['ventas']['cambio']);
        $this->assertEquals(250, array_sum($d['ventas']['ventas']));
        $this->assertCount(30, $d['ventas']['etiquetas']);
        $this->assertSame('Camisa', $d['top'][0]['nombre']);
        $this->assertEqualsCanonicalizing(['completed', 'pending', 'cancelled'], array_column($d['estados'], 'clave'));
    }

    #[Test]
    public function el_total_es_el_mismo_que_calcula_la_tienda()
    {
        $o = $this->pedido('completed', [['A', 80.5, 3], ['B', 19.99, 1]]);
        \Illuminate\Support\Facades\DB::table('adjustments')->insert([
            'type' => 'promotion', 'adjustable_type' => $o->getMorphClass(), 'adjustable_id' => $o->id, 'adjuster' => 'x',
            'title' => 'Descuento', 'amount' => -20, 'is_locked' => true, 'is_included' => false, 'data' => '[]',
        ]);

        $d = Tablero::datos($this->admin(), 'hoy', ['indicadores', 'recientes']);

        $this->assertEquals(round($o->fresh()->total(), 2), $d['indicadores']['ventas']['valor']);
        $this->assertEquals(round($o->fresh()->total(), 2), $d['recientes'][0]['total']);
    }

    #[Test]
    public function cada_usuario_elige_sus_secciones_periodo_y_frecuencia()
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/tablero/preferencias', [
            'secciones' => ['indicadores', 'top'], 'periodo' => '7d', 'intervalo' => 60,
        ])->assertRedirect('/admin/tablero');

        $this->assertSame(['secciones' => ['indicadores', 'top'], 'periodo' => '7d', 'intervalo' => 60], TableroPreferencia::de($admin));
        $d = $this->getJson('/admin/tablero/datos')->json();
        $this->assertSame('7d', $d['periodo']);
        $this->assertArrayHasKey('top', $d);
        $this->assertArrayNotHasKey('ventas', $d);

        // Valores que no existen no se guardan
        $this->post('/admin/tablero/preferencias', ['secciones' => ['hackeo'], 'periodo' => 'siglo', 'intervalo' => 1])->assertSessionHasErrors(['secciones.0', 'periodo', 'intervalo']);
        // Las preferencias de otro usuario no cambian
        $this->assertSame(Tablero::PERIODO_DEFECTO, TableroPreferencia::de($this->usuario('otro@tablero.test'))['periodo']);
    }

    #[Test]
    public function los_pendientes_solo_muestran_lo_que_el_usuario_puede_atender()
    {
        $soloTablero = $this->usuario('vista@tablero.test', ['observador']);
        RoleProxy::where('name', 'observador')->first()->givePermissionTo('view dashboard');

        $d = $this->actingAs($soloTablero->fresh())->getJson('/admin/tablero/datos')->assertOk()->json();
        $this->assertSame([], $d['pendientes']);
        $this->assertArrayNotHasKey('recientes', $d);
        $this->assertArrayNotHasKey('inventario', $d);
        $this->assertArrayHasKey('indicadores', $d);
    }
}
