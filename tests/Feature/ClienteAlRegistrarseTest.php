<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\GoogleLoginController;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Konekt\Customer\Models\Customer;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ClienteAlRegistrarseTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function al_registrarse_con_correo_aparece_en_clientes(): void
    {
        Notification::fake();
        $this->post(route('register'), ['name' => 'Ana María López', 'email' => 'ana@example.com', 'password' => 'secreta123', 'password_confirmation' => 'secreta123']);

        $user = User::where('email', 'ana@example.com')->first();
        $this->assertNotNull($user->customer_id);
        $cliente = Customer::find($user->customer_id);
        $this->assertSame('ana@example.com', $cliente->email);
        $this->assertSame('Ana', $cliente->firstname);
        $this->assertSame('María López', $cliente->lastname);
    }

    #[Test]
    public function al_entrar_con_google_por_primera_vez_aparece_en_clientes(): void
    {
        config(['services.google_login.client_id' => 'cli', 'services.google_login.client_secret' => 'sec']);
        $parte = fn ($d) => rtrim(strtr(base64_encode(json_encode($d)), '+/', '-_'), '=');
        $token = $parte(['alg' => 'RS256']) . '.' . $parte(['iss' => 'https://accounts.google.com', 'aud' => 'cli', 'exp' => time() + 3600, 'sub' => '77', 'email' => 'beto@gmail.com', 'email_verified' => true, 'name' => 'Beto Ruiz']) . '.f';
        Http::fake([GoogleLoginController::URL_TOKEN => Http::response(['id_token' => $token])]);

        $this->get(route('login.google'));
        $this->get(route('login.google.callback', ['state' => session('google_login.estado'), 'code' => 'c']));

        $user = User::where('email', 'beto@gmail.com')->first();
        $this->assertSame('Beto', Customer::find($user->customer_id)?->firstname);
    }

    #[Test]
    public function usa_el_cliente_que_ya_existia_con_ese_correo_y_no_crea_para_el_personal(): void
    {
        $existente = Customer::create(['type' => 'individual', 'email' => 'luis@example.com', 'firstname' => 'Luis', 'lastname' => 'P']);
        $luis = User::create(['name' => 'Luis', 'email' => 'luis@example.com', 'password' => bcrypt('x12345678')]);
        $this->assertSame($existente->id, $luis->fresh()->customer_id);
        $this->assertSame(1, Customer::count());

        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => bcrypt('x12345678'), 'type' => 'admin']);
        $this->assertNull($admin->fresh()->customer_id);
        $this->assertSame(1, Customer::count());
    }

    #[Test]
    public function en_admin_clientes_se_ve_el_correo_y_si_es_cliente_o_empleado(): void
    {
        \App\Support\Superusuario::sincronizar();
        $jefe = User::create(['name' => 'Jefa Tienda', 'email' => 'jefa@example.com', 'password' => bcrypt('x12345678'), 'type' => 'admin']);
        $jefe->assignRole(\App\Support\Superusuario::ROL);
        \App\Support\ClienteDeUsuario::asegurar($jefe);
        $ana = User::create(['name' => 'Ana Cliente', 'email' => 'ana.cliente@example.com', 'password' => bcrypt('x12345678')]);
        $ana->forceFill(['google_id' => 'g9'])->save();
        Customer::create(['type' => 'individual', 'email' => 'invitado@example.com', 'firstname' => 'Invi', 'lastname' => 'Tado']);
        \App\Support\RolDeCliente::olvidar();

        $this->actingAs($jefe->fresh())->get(route('appshell.customer.index'))
            ->assertOk()
            ->assertSee('ana.cliente@example.com')
            ->assertSee('jefa@example.com')
            ->assertSee('invitado@example.com')
            ->assertSee('Cliente')
            ->assertSee('Empleado')
            ->assertSee('Superusuario')
            ->assertSee('Sin cuenta')
            ->assertSee('Google');
    }

    #[Test]
    public function en_el_detalle_del_cliente_se_ve_su_correo_y_su_rol(): void
    {
        \App\Support\Superusuario::sincronizar();
        $jefe = User::create(['name' => 'Jefa', 'email' => 'jefa@example.com', 'password' => bcrypt('x12345678'), 'type' => 'admin']);
        $jefe->assignRole(\App\Support\Superusuario::ROL);
        $ana = User::create(['name' => 'Ana Cliente', 'email' => 'ana.cliente@example.com', 'password' => bcrypt('x12345678')]);
        $ana->forceFill(['facebook_id' => 'f1', 'email_verified_at' => now()])->save();
        \App\Support\RolDeCliente::olvidar();

        $this->actingAs($jefe->fresh())->get(route('appshell.customer.show', $ana->fresh()->customer_id))
            ->assertOk()
            ->assertSee('Contacto y cuenta')
            ->assertSee('mailto:ana.cliente@example.com', false)
            ->assertSee('Cliente')
            ->assertSee('Facebook')
            ->assertSee(route('appshell.user.show', $ana));
    }
}
