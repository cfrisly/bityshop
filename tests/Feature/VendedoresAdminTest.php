<?php

namespace Tests\Feature;

use App\Models\Seller;
use App\Notifications\SolicitudVendedor;
use App\Support\Superusuario;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /** DPI válido (CUI con dígito verificador correcto, depto 01, municipio 01) */
    public const DPI = '1234 56789 0101';

    private function solicitud(array $cambios = []): array
    {
        return $cambios + ['business_name' => 'Artesanías Doña Marta', 'phone' => '5555-1234', 'tax_nr' => '1234567-8',
            'description' => 'Tejidos y bolsas hechas a mano', 'acepto' => 1,
            'legal_name' => 'Marta Elena López García', 'id_type' => 'dpi', 'id_number' => self::DPI,
            'id_front' => UploadedFile::fake()->image('frente.jpg', 600, 400), 'id_back' => UploadedFile::fake()->image('reverso.png', 600, 400),
            'declaro' => 1];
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
            ->assertSessionHasErrors(['business_name', 'phone', 'description', 'acepto', 'legal_name', 'id_type', 'id_number', 'id_front', 'id_back', 'declaro']);

        $admin = $this->usuario('admin@example.com', ['admin']);
        $this->actingAs($admin)->post(route('seller.request'), $this->solicitud())->assertSessionHas('error');
        $this->assertSame(0, Seller::count());
    }

    #[Test]
    public function el_dpi_tiene_que_ser_valido_y_el_pasaporte_pide_el_pais()
    {
        Notification::fake();
        $cliente = $this->usuario('marta@example.com');

        // Dígito verificador incorrecto, departamento inexistente y municipio fuera de rango
        foreach (['2345678900101', '1234567892301', '1234567890118'] as $malo) {
            $this->actingAs($cliente)->post(route('seller.request'), $this->solicitud(['id_number' => $malo]))->assertSessionHasErrors('id_number');
        }
        $this->actingAs($cliente)->post(route('seller.request'), $this->solicitud(['id_type' => 'pasaporte', 'id_number' => 'X1']))
            ->assertSessionHasErrors(['id_number', 'id_country']);
        $this->assertSame(0, Seller::count());

        $vendedor = $this->pedir($cliente, ['id_type' => 'pasaporte', 'id_number' => 'g-123 456 78', 'id_country' => 'México']);
        $this->assertSame('pasaporte', $vendedor->id_type);
        $this->assertSame('G12345678', $vendedor->id_number);
        $this->assertSame('México', $vendedor->id_country);
    }

    #[Test]
    public function el_documento_y_las_fotos_se_guardan_cifrados_y_solo_los_ve_quien_tiene_permiso()
    {
        Notification::fake();
        $cliente = $this->usuario('marta@example.com');
        $vendedor = $this->pedir($cliente);

        $this->assertSame('1234567890101', $vendedor->id_number);
        $this->assertTrue($vendedor->identidadCompleta());
        $this->assertNotNull($vendedor->declaration_at);
        $this->assertStringContainsString('procedencia lícita', $vendedor->declaration);
        $this->assertStringNotContainsString('empleado', $vendedor->declaration, 'lo de empleados se revisa del lado del administrador');
        $crudo = \Illuminate\Support\Facades\DB::table('sellers')->where('id', $vendedor->id)->value('id_number');
        $this->assertStringNotContainsString('1234567890101', $crudo, 'el número no se guarda a la vista');
        $this->assertArrayNotHasKey('id_number', $vendedor->toArray());
        $this->assertStringNotContainsString("\xFF\xD8", Storage::disk('local')->get($vendedor->id_front_path), 'la foto no se guarda tal cual');

        $admin = $this->usuario('admin@example.com', ['admin']);
        $this->actingAs($admin)->get(route('tienda.admin.seller.index'))->assertOk()->assertSee('DPI •••• 0101')->assertDontSee('1234567890101');
        $this->actingAs($admin)->get(route('tienda.admin.seller.show', $vendedor))->assertOk()
            ->assertSee('1234 56789 0101')->assertSee('Marta Elena López García')->assertSee('Declaración jurada');
        $foto = $this->actingAs($admin)->get(route('tienda.admin.seller.document', [$vendedor, 'frente']))->assertOk();
        $this->assertSame('image/jpeg', $foto->headers->get('Content-Type'));
        $this->assertStringStartsWith("\xFF\xD8", $foto->getContent());

        $gerente = $this->usuario('gerente@example.com', ['gerente']);
        $this->actingAs($gerente)->get(route('tienda.admin.seller.show', $vendedor))->assertForbidden();
        $this->actingAs($gerente)->get(route('tienda.admin.seller.document', [$vendedor, 'frente']))->assertForbidden();
        $this->actingAs($cliente)->get(route('tienda.admin.seller.document', [$vendedor, 'frente']))->assertForbidden();
    }

    #[Test]
    public function el_mismo_documento_no_se_puede_usar_en_otra_cuenta()
    {
        Notification::fake();
        $marta = $this->usuario('marta@example.com');
        $vendedor = $this->pedir($marta);
        $admin = $this->usuario('admin@example.com', ['admin']);
        $this->actingAs($admin)->post(route('tienda.admin.seller.reject', $vendedor), ['rejection_reason' => 'Productos sospechosos']);

        $otraCuenta = $this->usuario('marta.nueva@example.com');
        $this->actingAs($otraCuenta)->post(route('seller.request'), $this->solicitud(['id_number' => '1234-56789-0101']))
            ->assertSessionHasErrors('id_number');
        $this->assertSame(1, Seller::count());
    }

    #[Test]
    public function un_empleado_no_puede_ser_vendedor_ni_con_otra_cuenta()
    {
        Notification::fake();
        $admin = $this->usuario('admin@example.com', ['admin']);
        $empleado = $this->usuario('pedro@example.com', ['auxiliar']);
        $empleado->update(['name' => 'Pedro Pérez']);

        // Con su cuenta de empleado: no puede enviar la solicitud
        $this->actingAs($empleado)->get(route('home', ['section' => 'vender']))->assertOk()->assertSee('conflicto de interés');
        $this->actingAs($empleado)->post(route('seller.request'), $this->solicitud())->assertSessionHas('error');

        // Con otra cuenta personal: el admin ve la alerta de posible empleado
        $personal = $this->usuario('pedro.personal@example.com');
        $vendedor = $this->pedir($personal, ['legal_name' => 'Pedro Perez']);
        $this->actingAs($admin)->get(route('tienda.admin.seller.show', $vendedor))->assertOk()
            ->assertSee('Posible empleado:')->assertSee('pedro@example.com');

        // Si un vendedor aprobado pasa a ser empleado, su opción de vendedor se pausa
        $this->actingAs($admin)->post(route('tienda.admin.seller.approve', $vendedor));
        $this->assertTrue($vendedor->fresh()->puedeVender());
        $personal->update(['type' => 'admin']);
        $this->assertFalse($vendedor->fresh()->puedeVender());
        $this->assertStringContainsString('conflicto de interés', $vendedor->fresh()->notes);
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
            ->assertSee('Artesanías Doña Marta')->assertSee('Tejidos y bolsas hechas a mano')->assertSee('Revisar →');
        $this->actingAs($admin)->get(route('tienda.admin.seller.show', $vendedor))->assertOk()->assertSee('Aprobar');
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

        // Al reenviar no tiene que subir otra vez las fotos
        $datos = $this->solicitud(['tax_nr' => '7654321-0']);
        unset($datos['id_front'], $datos['id_back']);
        $this->actingAs($cliente)->post(route('seller.request'), $datos)->assertSessionHasNoErrors();
        $vendedor->refresh();
        $this->assertTrue($vendedor->pendiente());
        $this->assertNull($vendedor->rejection_reason);
        $this->assertSame('7654321-0', $vendedor->tax_nr);
        $this->assertSame(1, Seller::count());
    }

    #[Test]
    public function el_admin_puede_dar_de_baja_y_reactivar_a_un_vendedor()
    {
        Notification::fake();
        $cliente = $this->usuario('marta@example.com');
        $vendedor = $this->pedir($cliente);
        $admin = $this->usuario('admin@example.com', ['admin']);
        $this->actingAs($admin)->post(route('tienda.admin.seller.approve', $vendedor));
        $this->actingAs($admin)->get(route('tienda.admin.seller.show', $vendedor))->assertOk()->assertSee('Dar de baja');

        $this->actingAs($admin)->post(route('tienda.admin.seller.deactivate', $vendedor), [])->assertSessionHasErrors('deactivation_reason');
        $this->actingAs($admin)->post(route('tienda.admin.seller.deactivate', $vendedor), ['deactivation_reason' => 'Vendió productos sin garantía'])->assertRedirect();

        $vendedor->refresh();
        $this->assertTrue($vendedor->deBaja());
        $this->assertFalse($vendedor->puedeVender());
        $this->assertSame($admin->id, $vendedor->deactivated_by);
        $this->assertFalse($cliente->fresh()->hasRole(Seller::ROL));
        $this->assertNotNull($vendedor->id_number, 'la identidad se conserva como respaldo');
        Notification::assertSentTo($cliente, SolicitudVendedor::class, fn ($n) => $n->tipo === 'baja');

        $this->actingAs($cliente)->get(route('home', ['section' => 'vender']))->assertOk()
            ->assertSee('Tu cuenta de vendedor fue dada de baja.')->assertSee('Vendió productos sin garantía')->assertDontSee('Enviar solicitud');
        $this->actingAs($cliente)->post(route('seller.request'), $this->solicitud())->assertSessionHas('error');
        $this->actingAs($admin)->get(route('tienda.admin.seller.index', ['estado' => 'baja']))->assertOk()->assertSee('Artesanías Doña Marta');

        $this->actingAs($admin)->post(route('tienda.admin.seller.reactivate', $vendedor))->assertRedirect();
        $this->assertTrue($vendedor->fresh()->puedeVender());
        $this->assertTrue($cliente->fresh()->hasRole(Seller::ROL));
    }

    #[Test]
    public function los_permisos_de_vendedores_se_asignan_por_rol()
    {
        Notification::fake();
        $vendedor = $this->pedir($this->usuario('marta@example.com'));

        // Los permisos existen para asignarlos en Configuración → Permisos; el alta directa ya no existe
        foreach (['list sellers', 'view sellers', 'edit sellers', 'approve sellers', 'deactivate sellers', 'view seller identity'] as $permiso) {
            $this->assertTrue(\Konekt\Acl\Models\PermissionProxy::where('name', $permiso)->exists(), $permiso);
            $this->assertTrue(RoleProxy::where('name', 'admin')->first()->hasPermissionTo($permiso), "admin: $permiso");
        }
        $this->assertFalse(\Konekt\Acl\Models\PermissionProxy::whereIn('name', ['create sellers', 'delete sellers'])->exists());

        // Un gerente con permiso para ver y aprobar, pero no para dar de baja ni ver la identidad
        $gerente = $this->usuario('gerente@example.com', ['gerente']);
        $gerente->roles->first()->givePermissionTo('list sellers', 'view sellers', 'approve sellers');
        app(\Konekt\Acl\PermissionRegistrar::class)->forgetCachedPermissions();
        $gerente = $gerente->fresh();

        $this->actingAs($gerente)->get(route('tienda.admin.seller.show', $vendedor))->assertOk()
            ->assertSee('DPI •••• 0101')->assertDontSee('1234 56789 0101')->assertDontSee('Marta Elena López García');
        $this->actingAs($gerente)->get(route('tienda.admin.seller.document', [$vendedor, 'frente']))->assertForbidden();
        $this->actingAs($gerente)->post(route('tienda.admin.seller.approve', $vendedor))->assertRedirect();
        $this->assertTrue($vendedor->fresh()->aprobado());
        $this->actingAs($gerente)->post(route('tienda.admin.seller.deactivate', $vendedor), ['deactivation_reason' => 'Prueba de permiso'])->assertForbidden();
        $this->assertTrue($vendedor->fresh()->aprobado());
    }
}
