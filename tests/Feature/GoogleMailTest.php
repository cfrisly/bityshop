<?php

namespace Tests\Feature;

use App\Mail\GmailApiTransport;
use App\Support\GoogleCorreo;
use App\Support\Superusuario;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class GoogleMailTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google_mail.client_id' => 'cliente-prueba', 'services.google_mail.client_secret' => 'secreto-prueba']);
        Cache::flush();
        Superusuario::sincronizar();
        $this->super = $this->usuario('super@example.com', Superusuario::ROL);
    }

    private function usuario(string $email, ?string $rol = null): User
    {
        $u = User::create(['name' => 'Usuario ' . $email, 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => 'admin']);
        if ($rol) {
            $u->assignRole($rol);
        }

        return $u->fresh();
    }

    private function idToken(string $correo, bool $verificado = true): string
    {
        $parte = fn ($d) => rtrim(strtr(base64_encode(json_encode($d)), '+/', '-_'), '=');

        return $parte(['alg' => 'RS256']) . '.' . $parte(['email' => $correo, 'email_verified' => $verificado]) . '.firma';
    }

    private function conectar(array $respuesta = []): \Illuminate\Testing\TestResponse
    {
        Http::fake([
            GoogleCorreo::URL_TOKEN => Http::response($respuesta + [
                'access_token' => 'acceso-1', 'expires_in' => 3599, 'refresh_token' => 'renovar-1',
                'scope' => 'openid https://www.googleapis.com/auth/gmail.send https://www.googleapis.com/auth/userinfo.email',
                'id_token' => $this->idToken('Tienda@Gmail.com'),
            ]),
            GoogleCorreo::URL_ENVIAR => Http::response(['id' => 'msg-1']),
            GoogleCorreo::URL_REVOCAR => Http::response([]),
        ]);

        $this->actingAs($this->super)->post(route('tienda.admin.google-mail.connect'));

        return $this->get(route('tienda.admin.google-mail.callback', ['state' => session('google_mail.estado'), 'code' => 'codigo-1']));
    }

    #[Test]
    public function solo_el_superusuario_entra(): void
    {
        $this->actingAs($this->usuario('admin@example.com', 'admin'))->get(route('tienda.admin.google-mail.index'))->assertForbidden();
        $this->actingAs($this->super)->get(route('tienda.admin.google-mail.index'))
            ->assertOk()
            ->assertSee('Conectar con Google')
            ->assertSee(route('tienda.admin.google-mail.callback'));
    }

    #[Test]
    public function conectar_manda_a_google_solo_con_permiso_de_enviar(): void
    {
        $r = $this->actingAs($this->super)->post(route('tienda.admin.google-mail.connect'));
        $url = $r->headers->get('Location');

        $this->assertStringStartsWith(GoogleCorreo::URL_AUTORIZAR, $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->assertSame('cliente-prueba', $q['client_id']);
        $this->assertSame('offline', $q['access_type']);
        $this->assertSame('openid email https://www.googleapis.com/auth/gmail.send', $q['scope']);
        $this->assertSame(session('google_mail.estado'), $q['state']);
    }

    #[Test]
    public function guarda_el_token_cifrado_y_la_cuenta(): void
    {
        $this->conectar()->assertRedirect(route('tienda.admin.google-mail.index'));

        $this->assertTrue(GoogleCorreo::conectado());
        $this->assertSame('tienda@gmail.com', GoogleCorreo::cuenta());
        $guardado = DB::table('settings')->where('id', GoogleCorreo::TOKEN)->value('value');
        $this->assertStringNotContainsString('renovar-1', $guardado);
        Http::assertSent(fn (Request $r) => $r->url() === GoogleCorreo::URL_TOKEN && $r['code'] === 'codigo-1' && $r['grant_type'] === 'authorization_code');
    }

    #[Test]
    public function rechaza_un_regreso_con_estado_falso_o_sin_permiso_de_gmail(): void
    {
        Http::fake();
        $this->actingAs($this->super)->post(route('tienda.admin.google-mail.connect'));
        $this->get(route('tienda.admin.google-mail.callback', ['state' => 'otro', 'code' => 'x']));
        $this->assertFalse(GoogleCorreo::conectado());
        Http::assertNothingSent();

        $this->conectar(['scope' => 'openid email']);
        $this->assertFalse(GoogleCorreo::conectado());

        $this->conectar(['id_token' => $this->idToken('tienda@gmail.com', false)]);
        $this->assertFalse(GoogleCorreo::conectado());
    }

    #[Test]
    public function envia_por_la_api_de_gmail_con_el_token_y_las_copias_ocultas(): void
    {
        $this->conectar();

        Mail::mailer('gmail')->raw('Hola', fn ($m) => $m->to('cliente@example.com')->bcc('oculto@example.com')->subject('Prueba'));

        Http::assertSent(function (Request $r) {
            if ($r->url() !== GoogleCorreo::URL_ENVIAR) {
                return false;
            }
            $crudo = base64_decode(strtr($r['raw'], '-_', '+/'));

            return $r->hasHeader('Authorization', 'Bearer acceso-1')
                && str_contains($crudo, 'To: cliente@example.com')
                && str_starts_with($crudo, 'Bcc: oculto@example.com')
                && str_contains($crudo, 'Subject: Prueba');
        });
    }

    #[Test]
    public function renueva_el_token_cuando_vence(): void
    {
        $this->conectar();
        Cache::flush();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            GoogleCorreo::URL_TOKEN => Http::response(['access_token' => 'acceso-2', 'expires_in' => 3599]),
            GoogleCorreo::URL_ENVIAR => Http::response(['id' => 'msg-2']),
        ]);

        Mail::mailer('gmail')->raw('Hola', fn ($m) => $m->to('cliente@example.com')->subject('Prueba'));

        Http::assertSent(fn (Request $r) => $r->url() === GoogleCorreo::URL_TOKEN && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'renovar-1');
        Http::assertSent(fn (Request $r) => $r->url() === GoogleCorreo::URL_ENVIAR && $r->hasHeader('Authorization', 'Bearer acceso-2'));
    }

    #[Test]
    public function si_google_quita_el_permiso_avisa_y_falla_para_usar_el_respaldo(): void
    {
        $this->conectar();
        Cache::flush();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([GoogleCorreo::URL_TOKEN => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400)]);

        try {
            Mail::mailer('gmail')->raw('Hola', fn ($m) => $m->to('cliente@example.com')->subject('Prueba'));
            $this->fail('Debía fallar');
        } catch (TransportException $e) {
            $this->assertStringContainsString('Gmail', $e->getMessage());
        }
        $this->assertStringContainsString('Vuelve a conectar', GoogleCorreo::error());
        $this->actingAs($this->super)->get(route('tienda.admin.google-mail.index'))->assertSee('Vuelve a conectar');
    }

    #[Test]
    public function sin_conectar_el_transporte_falla_y_el_failover_usa_el_smtp(): void
    {
        $this->expectException(TransportException::class);
        (new GmailApiTransport())->send((new \Symfony\Component\Mime\Email())->from('a@example.com')->to('b@example.com')->text('Hola'));
    }

    #[Test]
    public function el_mailer_google_es_gmail_y_luego_smtp(): void
    {
        $this->assertSame(['gmail', 'smtp'], config('mail.mailers.google.mailers'));
        $this->assertSame('failover', config('mail.mailers.google.transport'));
    }

    #[Test]
    public function desconectar_revoca_y_borra_los_tokens(): void
    {
        $this->conectar();
        $this->post(route('tienda.admin.google-mail.disconnect'))->assertRedirect();

        $this->assertFalse(GoogleCorreo::conectado());
        $this->assertNull(GoogleCorreo::cuenta());
        Http::assertSent(fn (Request $r) => $r->url() === GoogleCorreo::URL_REVOCAR && $r['token'] === 'renovar-1');
    }

    #[Test]
    public function el_correo_de_prueba_sale_por_gmail(): void
    {
        $this->conectar();
        $this->post(route('tienda.admin.google-mail.test'))->assertSessionHasNoErrors();

        Http::assertSent(fn (Request $r) => $r->url() === GoogleCorreo::URL_ENVIAR
            && str_contains(base64_decode(strtr($r['raw'], '-_', '+/')), 'To: super@example.com'));
    }
}
