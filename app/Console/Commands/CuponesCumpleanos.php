<?php

namespace App\Console\Commands;

use App\Support\CuponesPersonales;
use App\User;
use Illuminate\Console\Command;

/** Crea los cupones de cumpleaños del día y los envía por correo (se programa a diario) */
class CuponesCumpleanos extends Command
{
    protected $signature = 'tienda:cupones-cumpleanos';

    protected $description = 'Crea y envía los cupones de cumpleaños de los clientes';

    public function handle(): int
    {
        $creados = 0;
        User::whereNotNull('birth_date')->where('is_active', true)->chunkById(200, function ($usuarios) use (&$creados) {
            foreach ($usuarios as $u) {
                $creados += CuponesPersonales::cumpleanos($u) ? 1 : 0;
            }
        });
        $this->info("Cupones de cumpleaños creados: $creados");

        return self::SUCCESS;
    }
}
