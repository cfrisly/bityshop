<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function al_registrarse_se_envia_el_correo_y_la_cuenta_queda_sin_verificar()
    {
        Notification::fake();

        $this->post(route('register'), [
            'name' => 'Ana Prueba',
            'email' => 'ana@example.com',
            'password' => 'secreta123',
            'password_confirmation' => 'secreta123',
        ])->assertRedirect('/home');

        $user = User::where('email', 'ana@example.com')->firstOrFail();
        $this->assertFalse($user->hasVerifiedEmail());
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    #[Test]
    public function sin_verificar_no_puede_usar_mi_cuenta_ni_comprar_con_su_cuenta()
    {
        $user = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => bcrypt('secreta123')]);

        $this->actingAs($user)->get('/home')->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->get(route('checkout.show'))->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->get(route('verification.notice'))->assertOk()->assertSee('ana@example.com');
    }

    #[Test]
    public function el_enlace_del_correo_verifica_la_cuenta()
    {
        $user = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => bcrypt('secreta123')]);
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);

        $this->actingAs($user)->get($url)->assertRedirect('/home');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->actingAs($user->fresh())->get('/home')->assertOk();
    }

    #[Test]
    public function un_enlace_alterado_no_verifica_la_cuenta()
    {
        $user = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => bcrypt('secreta123')]);
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);

        $this->actingAs($user)->get($url . 'x')->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    #[Test]
    public function los_invitados_siguen_pudiendo_entrar_al_checkout()
    {
        $this->get(route('checkout.show'))->assertOk();
    }

    private function enlace(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);
    }

    #[Test]
    public function el_enlace_verifica_aunque_se_abra_sin_sesion_y_manda_a_iniciar_sesion()
    {
        $user = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => bcrypt('secreta123')]);

        $this->get($this->enlace($user))
            ->assertRedirect(route('login'))
            ->assertSessionHas('aviso', fn ($a) => $a[0] === 'success' && str_contains($a[1], 'verificado'));

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertGuest(); // no inicia sesión solo
    }

    #[Test]
    public function el_enlace_abierto_con_la_sesion_de_otra_persona_verifica_esa_cuenta_sin_cambiar_de_sesion()
    {
        $ana = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => bcrypt('secreta123')]);
        $beto = User::create(['name' => 'Beto', 'email' => 'beto@example.com', 'password' => bcrypt('secreta123')]);

        $this->actingAs($beto)->get($this->enlace($ana))->assertRedirect(route('verification.notice'));

        $this->assertTrue($ana->fresh()->hasVerifiedEmail());
        $this->assertFalse($beto->fresh()->hasVerifiedEmail());
        $this->assertAuthenticatedAs($beto);
    }

    #[Test]
    public function un_enlace_de_un_correo_anterior_no_verifica()
    {
        $user = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => bcrypt('secreta123')]);
        $url = $this->enlace($user);
        $user->email = 'ana.nueva@example.com';
        $user->save();

        $this->get($url)->assertRedirect(route('login'))->assertSessionHas('aviso', fn ($a) => $a[0] === 'warning');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    #[Test]
    public function la_pagina_de_aviso_sabe_si_ya_se_verifico()
    {
        $user = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => bcrypt('secreta123')]);

        $this->actingAs($user)->get(route('verification.notice'))
            ->assertOk()
            ->assertSee('Aún no has verificado tu correo')
            ->assertSee('Para continuar debes verificarlo.')
            ->assertSee('Enviar correo de verificación')
            ->assertSee('email\\/verify\\/estado', false);

        $this->actingAs($user)->getJson(route('verification.status'))->assertExactJson(['verificado' => false, 'ir' => null]);

        // Se verificó desde otro dispositivo
        $user->markEmailAsVerified();
        $this->actingAs($user)->getJson(route('verification.status'))->assertExactJson(['verificado' => true, 'ir' => '/home']);
        $this->actingAs($user->fresh())->get(route('verification.notice'))->assertRedirect('/home');
    }

    #[Test]
    public function el_estado_pide_sesion()
    {
        $this->getJson(route('verification.status'))->assertUnauthorized();
    }
}
