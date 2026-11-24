<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Vanilo\Promotion\Models\Promotion;

/** La tienda trabaja con la hora de Guatemala (UTC-6) */
class TimezoneTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function una_promocion_termina_a_la_hora_de_guatemala_que_se_escribio()
    {
        $this->assertSame('America/Guatemala', config('app.timezone'));
        $promo = Promotion::create(['name' => 'Navidad', 'ends_at' => '2026-12-24 14:43:00']);

        // 14:42 en Guatemala son las 20:42 UTC
        $this->travelTo(Carbon::parse('2026-12-24 20:42:00', 'UTC'));
        $this->assertTrue($promo->fresh()->isValid());

        $this->travelTo(Carbon::parse('2026-12-24 20:44:00', 'UTC'));
        $this->assertFalse($promo->fresh()->isValid());
    }

    #[Test]
    public function las_fechas_se_guardan_con_la_hora_de_guatemala()
    {
        $this->travelTo(Carbon::parse('2026-11-24 05:17:00', 'UTC'));
        $this->assertSame('2026-11-23 23:17', Promotion::create(['name' => 'X'])->fresh()->created_at->format('Y-m-d H:i'));
    }
}
