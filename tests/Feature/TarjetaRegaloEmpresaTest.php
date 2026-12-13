<?php

namespace Tests\Feature;

use App\Models\GiftCard;
use App\Notifications\TarjetaRegaloActivada;
use App\Support\Superusuario;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Konekt\Acl\Models\RoleProxy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Tarjetas de regalo emitidas a nombre de una empresa, con su logo (opcional) */
class TarjetaRegaloEmpresaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Notification::fake();
    }

    private function admin(string $email = 'admin@example.com'): User
    {
        $u = User::create(['name' => 'Admin ' . $email, 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => 'admin']);
        $u->assignRole(RoleProxy::firstOrCreate(['name' => Superusuario::ROL]));
        Superusuario::sincronizar();

        return $u->fresh();
    }

    private function emitir(User $quien, array $extra = [])
    {
        return $this->actingAs($quien)->post(route('tienda.admin.gift-card.store'), $extra + [
            'monto' => 150, 'recipient_name' => 'Ana', 'recipient_email' => 'ana@example.com', 'issue_reason' => 'Regalo corporativo de fin de año',
        ]);
    }

    #[Test]
    public function se_emite_a_nombre_de_una_empresa_con_su_logo()
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get(route('tienda.admin.gift-card.create'))->assertOk()->assertSee('A nombre de una empresa')->assertSee('enctype="multipart/form-data"', false);

        $this->emitir($admin, ['de_empresa' => 1, 'empresa_nombre' => ' Distribuidora El Sol ', 'empresa_logo' => UploadedFile::fake()->image('logo.png', 300, 120)])
            ->assertRedirect()->assertSessionHasNoErrors();

        $card = GiftCard::firstOrFail();
        $this->assertSame('Distribuidora El Sol', $card->empresa_nombre);
        $this->assertStringStartsWith(GiftCard::CARPETA_LOGOS . '/', $card->empresa_logo);
        Storage::disk('public')->assertExists($card->empresa_logo);

        $this->actingAs($admin)->get(route('tienda.admin.gift-card.show', $card))->assertOk()->assertSee('Distribuidora El Sol')->assertSee($card->urlLogoEmpresa(), false);
    }

    #[Test]
    public function sin_activar_la_opcion_no_se_guarda_empresa_ni_logo()
    {
        $this->emitir($this->admin(), ['empresa_nombre' => 'Ignorada', 'empresa_logo' => UploadedFile::fake()->image('logo.png', 100, 100)])->assertSessionHasNoErrors();

        $card = GiftCard::firstOrFail();
        $this->assertNull($card->empresa_nombre);
        $this->assertNull($card->empresa_logo);
        $this->assertFalse($card->esDeEmpresa());
        $this->assertSame([], Storage::disk('public')->allFiles(GiftCard::CARPETA_LOGOS));
    }

    #[Test]
    public function valida_nombre_y_que_el_logo_sea_una_imagen_permitida()
    {
        $admin = $this->admin();
        $this->emitir($admin, ['de_empresa' => 1, 'empresa_nombre' => ''])->assertSessionHasErrors('empresa_nombre');
        $this->emitir($admin, ['de_empresa' => 1, 'empresa_nombre' => 'X', 'empresa_logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')])->assertSessionHasErrors('empresa_logo');
        $this->emitir($admin, ['de_empresa' => 1, 'empresa_nombre' => 'X', 'empresa_logo' => UploadedFile::fake()->create('logo.pdf', 10, 'application/pdf')])->assertSessionHasErrors('empresa_logo');
        $this->emitir($admin, ['de_empresa' => 1, 'empresa_nombre' => 'X', 'empresa_logo' => UploadedFile::fake()->image('enorme.png', 300, 300)->size(3000)])->assertSessionHasErrors('empresa_logo');
        $this->assertSame(0, GiftCard::count());
    }

    #[Test]
    public function se_puede_reusar_una_empresa_anterior_sin_volver_a_subir_el_logo()
    {
        $admin = $this->admin();
        $this->emitir($admin, ['de_empresa' => 1, 'empresa_nombre' => 'Distribuidora El Sol', 'empresa_logo' => UploadedFile::fake()->image('logo.png', 300, 120)]);
        $primera = GiftCard::firstOrFail();

        $this->actingAs($admin)->get(route('tienda.admin.gift-card.create'))->assertSee('Usar una empresa anterior')->assertSee('data-nombre="Distribuidora El Sol"', false);

        $this->emitir($admin, ['recipient_email' => 'luis@example.com', 'de_empresa' => 1, 'empresa_anterior' => $primera->id, 'empresa_nombre' => 'Distribuidora El Sol'])->assertSessionHasNoErrors();
        $segunda = GiftCard::latest('id')->firstOrFail();
        $this->assertNotSame($primera->id, $segunda->id);
        $this->assertSame($primera->empresa_logo, $segunda->empresa_logo);
        $this->assertCount(1, Storage::disk('public')->allFiles(GiftCard::CARPETA_LOGOS));
    }

    #[Test]
    public function el_correo_y_la_tarjeta_del_cliente_muestran_la_empresa()
    {
        Storage::disk('public')->put(GiftCard::CARPETA_LOGOS . '/sol.png', UploadedFile::fake()->image('sol.png', 200, 80)->getContent());
        $card = GiftCard::create(['code' => GiftCard::generarCodigo(), 'initial_amount' => 150, 'balance' => 0, 'status' => GiftCard::PENDIENTE_AUTORIZACION, 'source' => GiftCard::ADMIN,
            'recipient_name' => 'Ana', 'recipient_email' => 'ana@example.com', 'empresa_nombre' => 'Distribuidora El Sol', 'empresa_logo' => GiftCard::CARPETA_LOGOS . '/sol.png']);
        $card->activar();

        $correo = (new TarjetaRegaloActivada($card->fresh()))->toMail(null);
        $this->assertStringContainsString('Distribuidora El Sol te envió', $correo->subject);
        $html = (string) $correo->render();
        $this->assertStringContainsString('cid:logo-empresa', $html);
        $this->assertStringContainsString('De parte de', $html);

        $ana = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => bcrypt('secreta123')]);
        $ana->email_verified_at = now();
        $ana->save();
        $this->actingAs($ana)->get(route('home', ['section' => 'gift-cards']))->assertOk()
            ->assertSee('De parte de')->assertSee('Distribuidora El Sol')->assertSee($card->urlLogoEmpresa(), false);
    }
}
