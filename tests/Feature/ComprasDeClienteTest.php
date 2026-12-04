<?php

namespace Tests\Feature;

use App\Support\ComprasDeCliente;
use App\Support\Superusuario;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Konekt\Customer\Models\CustomerProxy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Order\Models\OrderProxy;

class ComprasDeClienteTest extends TestCase
{
    use RefreshDatabase;

    private User $ana;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Support\RolDeCliente::olvidar();
        $this->ana = User::create(['name' => 'Ana López', 'email' => 'ana@example.com', 'password' => bcrypt('x12345678')])->fresh();
    }

    private function pedido(string $numero, string $estado, float $precio, string $fecha = '2026-11-10 10:00:00', array $extra = [])
    {
        $o = OrderProxy::create(['number' => $numero, 'status' => 'pending', 'user_id' => $this->ana->id, 'currency' => 'GTQ', 'ordered_at' => $fecha] + $extra);
        $o->items()->create(['product_type' => 'product', 'product_id' => 1, 'name' => 'Reloj', 'quantity' => 1, 'price' => $precio]);
        if ($estado !== 'pending') {
            $o->update(['status' => $estado]);
        }

        return $o->fresh();
    }

    #[Test]
    public function un_pedido_completado_cuenta_como_compra_y_al_cancelarlo_se_quita(): void
    {
        $this->pedido('P-1', 'pending', 100);
        $completo = $this->pedido('C-1', 'completed', 250);
        $cliente = CustomerProxy::find($this->ana->customer_id);

        $this->assertSame(1, $cliente->purchases()->count());
        $this->assertEquals(250, $cliente->fresh()->ltv);
        $this->assertSame('2026-11-10', $cliente->fresh()->last_purchase_at->toDateString());

        $completo->update(['status' => 'cancelled']);
        $this->assertSame(0, $cliente->purchases()->count());
        $this->assertEquals(0, $cliente->fresh()->ltv);
        $this->assertNull($cliente->fresh()->last_purchase_at);
    }

    #[Test]
    public function la_migracion_pasa_los_pedidos_que_ya_existian(): void
    {
        $this->pedido('C-1', 'completed', 80);
        $this->pedido('C-2', 'completed', 20, '2026-10-01 09:00:00', ['customer_id' => $this->ana->customer_id]);
        DB::table('customer_purchases')->delete();

        (require database_path('migrations/2026_12_09_000000_fill_customer_purchases_from_orders.php'))->up();

        $cliente = CustomerProxy::find($this->ana->customer_id);
        $this->assertSame(2, $cliente->purchases()->count());
        $this->assertEquals(100, $cliente->fresh()->ltv);
    }

    #[Test]
    public function el_detalle_muestra_compras_desde_la_primera_y_todos_los_pedidos(): void
    {
        $this->pedido('C-1', 'completed', 250, '2026-08-15 10:00:00');
        $this->pedido('X-1', 'cancelled', 99);
        $this->pedido('P-1', 'pending', 40);
        $admin = User::create(['name' => 'Jefa', 'email' => 'jefa@example.com', 'password' => bcrypt('x12345678'), 'type' => 'admin']);
        $admin->assignRole(Superusuario::sincronizar());

        $r = $this->actingAs($admin)->get(route('appshell.customer.show', $this->ana->customer_id))->assertOk();
        $this->assertSame(1, $r->viewData('purchasesCount'));
        $this->assertSame(3, $r->viewData('pedidos')->count());
        $r->assertSee('C-1')->assertSee('X-1')->assertSee('P-1')->assertSee('Pedidos');
        // La gráfica de compras sí llega a la página (AppShell la ponía en una sección que el diseño no imprime)
        $r->assertSee('echarts.min.js', false)->assertSee("getElementById('purchasesChart')", false);
        $this->assertSame('2026-08-01', $r->viewData('period')->start->toDateString());
    }

    #[Test]
    public function los_pedidos_son_los_de_su_cuenta_o_con_su_cliente(): void
    {
        $this->pedido('MIO', 'pending', 10);
        $otro = User::create(['name' => 'Beto', 'email' => 'beto@example.com', 'password' => bcrypt('x12345678')]);
        OrderProxy::create(['number' => 'AJENO', 'status' => 'pending', 'user_id' => $otro->id]);

        $this->assertSame(['MIO'], ComprasDeCliente::pedidos(CustomerProxy::find($this->ana->customer_id))->pluck('number')->all());
    }
}
