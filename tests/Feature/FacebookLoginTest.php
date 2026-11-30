<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\FacebookLoginController;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FacebookLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.facebook_login.client_id' => 'app-tienda', 'services.facebook_login.client_secret' => 'secreto-fb']);
    }

    private function entrar(array $perfil = [], bool $conToken = true)
    {
        Http::fake([
            FacebookLoginController::URL_TOKEN . '*' => Http::response($conToken ? ['access_token' => 'token-fb', 'token_type' => 'bearer'] : ['error' => ['message' => 'Invalid code']], $conToken ? 200 : 400),
            FacebookLoginController::URL_PERFIL . '*' => Http::response($perfil + ['id' => '998877', 'name' => 'Luis Pérez', 'email' => 'Luis@Example.com']),
        ]);
        $this->get(route('login.facebook'));

        return $this->get(route('login.facebook.callback', ['state' => session('facebook_login.estado'), 'code' => 'codigo-fb']));
    }

    #[Test]
    public function el_boton_aparece_solo_si_esta_configurado(): void
    {
        $this->get(route('login'))->assertSee('Inicia sesión con Facebook');
        $this->get(route('register'))->assertSee('Regístrate con Facebook');

        config(['services.facebook_login.client_id' => null]);
        $this->get(route('login'))->assertDontSee('Inicia sesión con Facebook');
    }

    #[Test]
    public function manda_a_facebook_pidiendo_perfil_y_correo(): void
    {
        $url = $this->get(route('login.facebook'))->headers->get('Location');
        parse_str(parse_url($url, PHP_URL_QUERY), $q);

        $this->assertStringStartsWith(FacebookLoginController::URL_AUTORIZAR, $url);
        $this->assertSame('public_profile,email', $q['scope']);
        $this->assertSame('app-tienda', $q['client_id']);
        $this->assertSame(session('facebook_login.estado'), $q['state']);
    }

    #[Test]
    public function un_cliente_nuevo_queda_registrado(): void
    {
        $this->entrar()->assertRedirect('/home');

        $user = User::where('email', 'luis@example.com')->first();
        $this->assertSame('Luis Pérez', $user->name);
        $this->assertSame('998877', $user->facebook_id);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertAuthenticatedAs($user);

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), FacebookLoginController::URL_PERFIL)
            && $r['appsecret_proof'] === hash_hmac('sha256', 'token-fb', 'secreto-fb'));
    }

    #[Test]
    public function un_cliente_que_ya_existe_entra_y_se_enlaza_aunque_tenga_google(): void
    {
        $luis = User::create(['name' => 'Luis', 'email' => 'luis@example.com', 'password' => bcrypt('secreta123')]);
        $luis->forceFill(['google_id' => 'g-1'])->save();

        $this->entrar()->assertRedirect('/home');

        $luis->refresh();
        $this->assertAuthenticatedAs($luis);
        $this->assertSame('998877', $luis->facebook_id);
        $this->assertSame('g-1', $luis->google_id);
        $this->assertSame(1, User::count());
    }

    #[Test]
    public function sin_correo_o_con_codigo_invalido_no_entra(): void
    {
        $this->entrar(['email' => null])->assertSessionHas('aviso', fn ($a) => str_contains($a[1], 'no compartió un correo'));
        $this->entrar([], false)->assertSessionHas('aviso');
        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    #[Test]
    public function el_personal_no_entra_con_facebook(): void
    {
        User::create(['name' => 'Admin', 'email' => 'luis@example.com', 'password' => bcrypt('secreta123'), 'type' => 'admin']);

        $this->entrar()->assertSessionHas('aviso', fn ($a) => str_contains($a[1], 'personal'));
        $this->assertGuest();
    }

    #[Test]
    public function un_estado_falso_o_cancelar_vuelve_al_login(): void
    {
        Http::fake();
        $this->get(route('login.facebook'));
        $this->get(route('login.facebook.callback', ['state' => 'falso', 'code' => 'x']))->assertRedirect(route('login'));
        Http::assertNothingSent();

        $this->get(route('login.facebook'));
        $this->get(route('login.facebook.callback', ['state' => session('facebook_login.estado'), 'error' => 'access_denied']))
            ->assertSessionHas('aviso', fn ($a) => $a[0] === 'info');
    }
}
