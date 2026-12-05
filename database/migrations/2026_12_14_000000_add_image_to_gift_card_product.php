<?php

use App\Support\TarjetasRegalo;
use Illuminate\Database\Migrations\Migration;

/**
 * Imagen para el producto interno «Tarjeta de regalo» (no tenía miniatura en Admin → Productos).
 * Solo se pone si el producto todavía no tiene foto.
 */
return new class extends Migration
{
    public function up(): void
    {
        // En las pruebas no se copian archivos (allí se prueba TarjetasRegalo::ponerImagen)
        if (app()->runningUnitTests()) {
            return;
        }

        TarjetasRegalo::ponerImagen();
    }

    public function down(): void
    {
        // La imagen se deja: se puede quitar o cambiar desde Admin → Productos
    }
};
