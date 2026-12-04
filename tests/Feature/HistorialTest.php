<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\GoogleLoginController;
use App\Support\Historial;
use App\Support\Superusuario;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Konekt\Acl\Models\Role;
use Konekt\Customer\Models\Customer;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class HistorialTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Historial::olvidar();
        \App\Support\RolDeCliente::olvidar(); // su memoria dura toda la petición; en pruebas, entre pruebas
    }

    private function admin(): User
    {
        $a = User::create(['name' => 'Jefa', 'email' => 'jefa@example.com', 'password' => bcrypt('x12345678'), 'type' => 'admin']);
        $a->assignRole(Superusuario::sincronizar());

        return $a;
    }

    private function cliente(): User
    {
        $ana = User::create(['name' => 'Ana López', 'email' => 'ana@example.com', 'password' => bcrypt('x12345678')]);
        Historial::olvidar(); // lo que sigue pasa en otra petición

        return $ana->fresh();
    }

    #[Test]
    public function anota_quien_cambio_que_sin_guardar_la_contrasena(): void
    {
        $ana = $this->cliente();
        $admin = $this->admin();
        $this->actingAs($admin);

        $ana->update(['name' => 'Ana María López', 'password' => bcrypt('otra-clave-123'), 'is_active' => false]);

        $fila = DB::table('historial')->where('sujeto_tipo', 'usuario')->where('sujeto_id', $ana->id)->where('accion', 'actualizado')->first();
        $this->assertSame($admin->id, (int) $fila->autor_id);
        $cambios = json_decode($fila->cambios, true);
        $this->assertSame(['Ana López', 'Ana María López'], $cambios['name']);
        $this->assertSame(['sí', 'cambiada'], $cambios['password']);
        $this->assertSame(['sí', 'no'], $cambios['is_active']);
        $this->assertStringNotContainsString('$2y$', $fila->cambios);
    }

    #[Test]
    public function anota_cambios_del_cliente_y_de_roles(): void
    {
        $ana = $this->cliente();
        $this->actingAs($admin = $this->admin());

        \Konekt\Customer\Models\CustomerProxy::find($ana->customer_id)->update(['phone' => '55551234', 'tax_nr' => 'CF']);
        $rol = Role::where('name', 'auxiliar')->first() ?? Role::create(['name' => 'auxiliar']);
        $ana->syncRoles($rol);

        $tel = DB::table('historial')->where('sujeto_tipo', 'cliente')->where('accion', 'actualizado')->first();
        $this->assertSame([null, '55551234'], json_decode($tel->cambios, true)['phone']);
        $roles = DB::table('historial')->where('accion', 'roles')->first();
        $this->assertSame(['—', 'auxiliar'], json_decode($roles->cambios, true)['roles']);
    }

    #[Test]
    public function anota_inicios_de_sesion_y_contrasenas_incorrectas(): void
    {
        $ana = $this->cliente();
        $ana->forceFill(['email_verified_at' => now()])->save();

        $this->post(route('login'), ['email' => 'ana@example.com', 'password' => 'mala-clave']);
        $this->post(route('login'), ['email' => 'ana@example.com', 'password' => 'x12345678']);

        $this->assertSame(1, DB::table('historial')->where('accion', 'inicio_fallido')->count());
        $inicio = DB::table('historial')->where('accion', 'inicio_sesion')->first();
        $this->assertSame('Correo y contraseña', $inicio->detalle);
        $this->assertSame($ana->id, (int) $inicio->autor_id);
    }

    #[Test]
    public function registro_con_google_queda_en_una_sola_fila_de_creado(): void
    {
        config(['services.google_login.client_id' => 'cli', 'services.google_login.client_secret' => 'sec']);
        $parte = fn ($d) => rtrim(strtr(base64_encode(json_encode($d)), '+/', '-_'), '=');
        $token = $parte(['alg' => 'RS256']) . '.' . $parte(['iss' => 'https://accounts.google.com', 'aud' => 'cli', 'exp' => time() + 3600, 'sub' => '77', 'email' => 'beto@gmail.com', 'email_verified' => true, 'name' => 'Beto Ruiz']) . '.f';
        Http::fake([GoogleLoginController::URL_TOKEN => Http::response(['id_token' => $token])]);

        $this->get(route('login.google'));
        $this->get(route('login.google.callback', ['state' => session('google_login.estado'), 'code' => 'c']));

        $beto = User::where('email', 'beto@gmail.com')->first();
        $filas = DB::table('historial')->where('sujeto_tipo', 'usuario')->where('sujeto_id', $beto->id)->get();
        $this->assertSame(['creado', 'inicio_sesion'], $filas->pluck('accion')->all());
        $this->assertSame('Registro con Google', $filas[0]->detalle);
        $this->assertSame(['no', 'enlazado'], json_decode($filas[0]->cambios, true)['google_id']);
        $this->assertSame('Google', $filas[1]->detalle);
    }

    #[Test]
    public function el_admin_ve_el_historial_en_el_detalle_del_usuario_y_del_cliente(): void
    {
        $ana = $this->cliente();
        $this->actingAs($admin = $this->admin());
        $ana->update(['name' => 'Ana Editada']);

        $this->get(route('appshell.user.show', $ana))->assertOk()
            ->assertSee('Historial')->assertSee('Datos actualizados')->assertSee('Ana Editada')->assertSee('Jefa')
            ->assertSee('Corregir datos')->assertSee(route('appshell.customer.show', $ana->customer_id));
        $this->get(route('appshell.customer.show', $ana->customer_id))->assertOk()
            ->assertSee('Historial')->assertSee('Ana Editada');
    }

    #[Test]
    public function un_cliente_no_ve_el_historial(): void
    {
        $ana = $this->cliente();
        $ana->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($ana)->get(route('appshell.user.show', $ana))->assertForbidden();
    }
}
