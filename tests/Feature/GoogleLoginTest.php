<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\GoogleLoginController;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GoogleLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google_login.client_id' => 'cliente-tienda', 'services.google_login.client_secret' => 'secreto']);
    }

    private function idToken(array $datos): string
    {
        $parte = fn ($d) => rtrim(strtr(base64_encode(json_encode($d)), '+/', '-_'), '=');

        return $parte(['alg' => 'RS256']) . '.' . $parte($datos + [
            'iss' => 'https://accounts.google.com', 'aud' => 'cliente-tienda', 'exp' => time() + 3600,
            'sub' => '1122334455', 'email' => 'Ana@Gmail.com', 'email_verified' => true, 'name' => 'Ana López',
        ]) . '.firma';
    }

    private function entrar(array $datos = [], int $estado = 200)
    {
        Http::fake([GoogleLoginController::URL_TOKEN => Http::response(['access_token' => 'a', 'id_token' => $this->idToken($datos)], $estado)]);
        $this->get(route('login.google'));

        return $this->get(route('login.google.callback', ['state' => session('google_login.estado'), 'code' => 'codigo']));
    }

    private function usuario(string $email, array $mas = []): User
    {
        $u = User::create(['name' => 'Usuario', 'email' => $email, 'password' => bcrypt('secreta123')] + $mas);

        return $u->fresh();
    }

    #[Test]
    public function el_boton_aparece_solo_si_esta_configurado(): void
    {
        $this->get(route('login'))->assertSee('Iniciar sesión con Google')->assertSee(route('login.google'));
        $this->get(route('register'))->assertSee('Registrarse con Google');

        config(['services.google_login.client_id' => null]);
        $this->get(route('login'))->assertDontSee('Iniciar sesión con Google');
    }

    #[Test]
    public function manda_a_google_pidiendo_solo_nombre_y_correo(): void
    {
        $url = $this->get(route('login.google'))->headers->get('Location');
        parse_str(parse_url($url, PHP_URL_QUERY), $q);

        $this->assertStringStartsWith(GoogleLoginController::URL_AUTORIZAR, $url);
        $this->assertSame('openid email profile', $q['scope']);
        $this->assertSame('cliente-tienda', $q['client_id']);
        $this->assertSame(session('google_login.estado'), $q['state']);
    }

    #[Test]
    public function un_cliente_nuevo_queda_registrado_y_verificado(): void
    {
        $this->entrar()->assertRedirect('/home');

        $user = User::where('email', 'ana@gmail.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('Ana López', $user->name);
        $this->assertSame('1122334455', $user->google_id);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertFalse($user->type->isAdmin());
        $this->assertAuthenticatedAs($user);
        Http::assertSent(fn (Request $r) => $r['code'] === 'codigo' && $r['redirect_uri'] === route('login.google.callback'));
    }

    #[Test]
    public function un_cliente_que_ya_existe_entra_y_se_enlaza(): void
    {
        $ana = $this->usuario('ana@gmail.com');
        $this->assertFalse($ana->hasVerifiedEmail());

        $this->entrar()->assertRedirect('/home');

        $ana->refresh();
        $this->assertAuthenticatedAs($ana);
        $this->assertSame('1122334455', $ana->google_id);
        $this->assertTrue($ana->hasVerifiedEmail()); // Google confirmó el correo
        $this->assertSame(1, User::count());
    }

    #[Test]
    public function entra_por_la_cuenta_de_google_aunque_cambie_su_correo(): void
    {
        $ana = $this->usuario('ana@gmail.com');
        $ana->forceFill(['google_id' => '1122334455'])->save();

        $this->entrar(['email' => 'ana.nueva@gmail.com']);

        $this->assertAuthenticatedAs($ana->fresh());
        $this->assertSame('ana@gmail.com', $ana->fresh()->email);
    }

    #[Test]
    public function el_personal_y_las_cuentas_desactivadas_no_entran_con_google(): void
    {
        $this->usuario('ana@gmail.com', ['type' => 'admin']);
        $this->entrar()->assertRedirect(route('login'))->assertSessionHas('aviso', fn ($a) => str_contains($a[1], 'personal'));
        $this->assertGuest();

        User::withTrashed()->forceDelete();
        $this->usuario('ana@gmail.com', ['is_active' => false]);
        $this->entrar()->assertSessionHas('aviso', fn ($a) => str_contains($a[1], 'desactivada'));
        $this->assertGuest();
    }

    #[Test]
    public function rechaza_correos_sin_verificar_tokens_de_otra_app_y_estados_falsos(): void
    {
        $this->entrar(['email_verified' => false])->assertSessionHas('aviso');
        $this->entrar(['aud' => 'otra-app'])->assertSessionHas('aviso');
        $this->entrar(['exp' => time() - 10])->assertSessionHas('aviso');
        $this->entrar([], 400)->assertSessionHas('aviso');
        $this->assertGuest();
        $this->assertSame(0, User::count());

        Http::fake();
        $this->get(route('login.google'));
        $this->get(route('login.google.callback', ['state' => 'falso', 'code' => 'x']))->assertRedirect(route('login'));
        Http::assertNothingSent();
    }

    #[Test]
    public function otra_cuenta_de_google_no_puede_tomar_un_correo_ya_enlazado(): void
    {
        $ana = $this->usuario('ana@gmail.com');
        $ana->forceFill(['google_id' => 'otro-id'])->save();

        $this->entrar()->assertSessionHas('aviso', fn ($a) => str_contains($a[1], 'otra cuenta de Google'));
        $this->assertGuest();
    }

    #[Test]
    public function si_cancela_en_google_vuelve_al_login(): void
    {
        $this->get(route('login.google'));
        $this->get(route('login.google.callback', ['state' => session('google_login.estado'), 'error' => 'access_denied']))
            ->assertRedirect(route('login'))
            ->assertSessionHas('aviso', fn ($a) => $a[0] === 'info');
    }
}
