<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Support\Superusuario;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Konekt\Acl\Models\RoleProxy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Category\Models\TaxonomyProxy;
use Vanilo\Category\Models\TaxonProxy;

/** Página de inicio: carrusel de banners (administrable) y carrusel de categorías */
class BannersInicioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    private function usuario(string $email, array $roles = []): User
    {
        $u = User::create(['name' => 'Usuario ' . $email, 'email' => $email, 'password' => bcrypt('secreta123'), 'type' => $roles ? 'admin' : 'client']);
        foreach ($roles as $rol) {
            $u->assignRole(RoleProxy::firstOrCreate(['name' => $rol]));
        }

        return $u;
    }

    private function banner(array $datos = []): Banner
    {
        return Banner::create($datos + [
            'titulo' => 'Banner ' . uniqid(), 'imagen' => UploadedFile::fake()->image('b.jpg', 1300, 630)->store('banners', 'public'),
            'posicion' => Banner::PRINCIPAL, 'orden' => 0, 'activo' => true,
        ]);
    }

    #[Test]
    public function solo_superusuario_y_admin_administran_los_banners()
    {
        $gerente = $this->usuario('gerente@example.com', ['gerente']);
        $cliente = $this->usuario('cliente@example.com');
        foreach ([$gerente, $cliente] as $u) {
            $this->actingAs($u)->get(route('tienda.admin.banner.index'))->assertForbidden();
            $this->actingAs($u)->post(route('tienda.admin.banner.store'), [])->assertForbidden();
        }

        $this->actingAs($this->usuario('admin@example.com', ['admin']))->get(route('tienda.admin.banner.index'))->assertOk()->assertSee('Carrusel principal');
        $this->actingAs($this->usuario('super@example.com', [Superusuario::ROL]))->get(route('tienda.admin.banner.create'))->assertOk();
    }

    #[Test]
    public function el_admin_sube_un_banner_y_el_enlace_tiene_que_ser_seguro()
    {
        $admin = $this->usuario('admin@example.com', ['admin']);
        $datos = fn (array $c = []) => $c + ['titulo' => 'Ofertas en televisores', 'posicion' => 'lateral', 'enlace' => '/shop/ofertas',
            'orden' => 1, 'activo' => 1, 'imagen' => UploadedFile::fake()->image('tv.jpg', 640, 300)];

        foreach (['javascript:alert(1)', '//otro-sitio.com', 'data:text/html,hola'] as $malo) {
            $this->actingAs($admin)->post(route('tienda.admin.banner.store'), $datos(['enlace' => $malo]))->assertSessionHasErrors('enlace');
        }
        $this->actingAs($admin)->post(route('tienda.admin.banner.store'), $datos(['imagen' => UploadedFile::fake()->create('x.svg', 10, 'image/svg+xml')]))
            ->assertSessionHasErrors('imagen');
        $this->assertSame(0, Banner::count());

        $this->actingAs($admin)->post(route('tienda.admin.banner.store'), $datos())->assertRedirect(route('tienda.admin.banner.index'));
        $banner = Banner::firstOrFail();
        $this->assertSame('lateral', $banner->posicion);
        Storage::disk('public')->assertExists($banner->imagen);

        // Cambiar la imagen borra la anterior
        $anterior = $banner->imagen;
        $this->actingAs($admin)->put(route('tienda.admin.banner.update', $banner), $datos(['imagen' => UploadedFile::fake()->image('nuevo.png', 640, 300)]))->assertRedirect();
        Storage::disk('public')->assertMissing($anterior);
        Storage::disk('public')->assertExists($banner->fresh()->imagen);

        $this->actingAs($admin)->delete(route('tienda.admin.banner.destroy', $banner))->assertRedirect();
        $this->assertSame(0, Banner::count());
    }

    #[Test]
    public function la_pagina_de_inicio_muestra_solo_los_banners_vigentes()
    {
        $visible = $this->banner(['titulo' => 'Viaja con estilo', 'enlace' => '/shop/ofertas']);
        $this->banner(['titulo' => 'Banner oculto', 'activo' => false]);
        $this->banner(['titulo' => 'Banner vencido', 'hasta' => now()->subDay()]);
        $this->banner(['titulo' => 'Banner futuro', 'desde' => now()->addDay()]);
        foreach (['Lateral uno', 'Lateral dos', 'Lateral tres'] as $i => $t) {
            $this->banner(['titulo' => $t, 'posicion' => Banner::LATERAL, 'orden' => $i]);
        }

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('id="portadaCarrusel"', $html);
        $this->assertStringContainsString('alt="Viaja con estilo"', $html);
        $this->assertStringContainsString($visible->url(), $html);
        $this->assertStringContainsString('href="/shop/ofertas"', $html);
        foreach (['Banner oculto', 'Banner vencido', 'Banner futuro', 'Lateral tres'] as $no) {
            $this->assertStringNotContainsString('alt="' . $no . '"', $html, $no);
        }
        $this->assertStringContainsString('alt="Lateral uno"', $html);
        // Va debajo del menú de categorías (donde empiezan los productos), no encima
        $this->assertGreaterThan(strpos($html, 'id="categoriesMenu"'), strpos($html, 'id="portadaCarrusel"'));
        $this->assertStringContainsString('alt="Lateral dos"', $html);
    }

    #[Test]
    public function el_carrusel_de_categorias_sale_en_el_inicio_y_no_en_una_categoria()
    {
        $taxonomia = TaxonomyProxy::create(['name' => 'Tecnología']);
        $tablets = TaxonProxy::create(['taxonomy_id' => $taxonomia->id, 'name' => 'Tablets', 'is_active' => true]);
        TaxonProxy::create(['taxonomy_id' => $taxonomia->id, 'name' => 'Oculta', 'is_active' => false]);
        TaxonProxy::create(['taxonomy_id' => $taxonomia->id, 'name' => 'iPad', 'parent_id' => $tablets->id, 'is_active' => true]);
        $this->banner(['titulo' => 'Viaja con estilo']);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('id="portada-categorias"', $html);
        $this->assertStringContainsString('Tablets', $html);
        $this->assertStringContainsString(route('product.category', [$taxonomia->slug, $tablets]), $html);
        $this->assertStringNotContainsString('>Oculta<', $html);
        $this->assertStringNotContainsString('portada-categoria-nombre">iPad', $html, 'solo categorías principales');

        $categoria = $this->get(route('product.category', [$taxonomia->slug, $tablets]))->assertOk()->getContent();
        $this->assertStringNotContainsString('id="portadaCarrusel"', $categoria);
        $this->assertStringNotContainsString('id="portada-categorias"', $categoria);
    }

    #[Test]
    public function si_la_cache_de_categorias_esta_danada_se_vuelve_a_armar()
    {
        $taxonomia = TaxonomyProxy::create(['name' => 'Tecnología']);
        TaxonProxy::create(['taxonomy_id' => $taxonomia->id, 'name' => 'Tablets', 'is_active' => true]);
        $this->banner(['titulo' => 'Viaja con estilo']);
        \Illuminate\Support\Facades\Cache::put('portada.categorias.' . app()->getLocale(), ['dañado'], 600);

        $this->get('/')->assertOk()->assertSee('id="portadaCarrusel"', false)->assertSee('id="portada-categorias"', false)->assertSee('Tablets');
    }

    #[Test]
    public function si_el_carrusel_falla_la_pagina_de_inicio_sigue_mostrando_los_productos()
    {
        \Illuminate\Support\Facades\Schema::drop('banners');

        $this->get('/')->assertOk()->assertSee('id="categoriesMenu"', false)->assertDontSee('id="portadaCarrusel"', false);
    }

    #[Test]
    public function las_fotos_de_las_categorias_salen_de_sus_productos_en_pocas_consultas()
    {
        $taxonomia = TaxonomyProxy::create(['name' => 'Tecnología']);
        $raices = collect(range(1, 6))->map(fn ($i) => TaxonProxy::create(['taxonomy_id' => $taxonomia->id, 'name' => "Categoría $i", 'is_active' => true]));
        $hija = TaxonProxy::create(['taxonomy_id' => $taxonomia->id, 'name' => 'Subcategoría', 'parent_id' => $raices[0]->id, 'is_active' => true]);
        $producto = \Vanilo\Product\Models\ProductProxy::create(['name' => 'Tablet', 'sku' => 'TAB-1', 'price' => 100, 'state' => 'active']);
        $producto->addMedia(UploadedFile::fake()->image('tablet.jpg', 400, 400))->toMediaCollection();
        $producto->addTaxon($hija);

        \Illuminate\Support\Facades\DB::enableQueryLog();
        $categorias = \App\Support\Portada::categorias();
        $consultas = count(\Illuminate\Support\Facades\DB::getQueryLog());

        $this->assertLessThanOrEqual(6, $consultas, 'no debe hacer consultas por cada categoría');
        $this->assertSame($producto->fresh()->getThumbnailUrl(), $categorias->firstWhere('nombre', 'Categoría 1')->imagen, 'usa la foto de un producto de la subcategoría');
        $this->assertNull($categorias->firstWhere('nombre', 'Categoría 2')->imagen);
    }

    #[Test]
    public function sin_banners_la_pagina_de_inicio_sigue_funcionando()
    {
        $this->get('/')->assertOk()->assertDontSee('id="portadaCarrusel"', false);
    }
}
