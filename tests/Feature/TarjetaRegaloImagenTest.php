<?php

namespace Tests\Feature;

use App\Support\TarjetasRegalo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** El producto interno «Tarjeta de regalo» tiene imagen para reconocerlo en el admin */
class TarjetaRegaloImagenTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function el_producto_tarjeta_de_regalo_recibe_su_imagen_sin_reemplazar_una_que_ya_tenga()
    {
        Storage::fake('public');
        $this->assertFileExists(base_path(TarjetasRegalo::IMAGEN));

        $producto = TarjetasRegalo::productoInterno();
        $this->assertNotNull($producto, 'la migración crea el producto interno');
        $this->assertFalse($producto->hasImage());

        $this->assertTrue(TarjetasRegalo::ponerImagen());
        $producto = $producto->fresh();
        $this->assertTrue($producto->hasImage());
        $this->assertStringContainsString('tarjeta-regalo', $producto->getThumbnailUrl());
        // El original del proyecto se copia, no se mueve
        $this->assertFileExists(base_path(TarjetasRegalo::IMAGEN));

        // Si ya tiene imagen (por ejemplo, una subida desde el admin), no se toca
        $this->assertFalse(TarjetasRegalo::ponerImagen());
        $this->assertCount(1, $producto->fresh()->getMedia());
    }

    #[Test]
    public function respeta_una_imagen_subida_desde_el_admin()
    {
        Storage::fake('public');
        $producto = TarjetasRegalo::productoInterno();
        $producto->addMedia(UploadedFile::fake()->image('mia.jpg', 400, 300))->toMediaCollection();

        $this->assertFalse(TarjetasRegalo::ponerImagen());
        $this->assertStringContainsString('mia', $producto->fresh()->getThumbnailUrl());
    }
}
