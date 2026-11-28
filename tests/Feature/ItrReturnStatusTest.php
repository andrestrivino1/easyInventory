<?php

namespace Tests\Feature;

use App\Models\Itr;
use Tests\TestCase;

/** ITR: un contenedor devuelto a tiempo deja de verse vencido (queda en verde). */
class ItrReturnStatusTest extends TestCase
{
    private function itr(string $vence, ?string $devuelto): Itr
    {
        return new Itr([
            'fecha_llegada' => '2026-10-19',
            'fecha_vencimiento' => $vence,
            'fecha_devolucion_contenedor' => $devuelto,
        ]);
    }

    /** @test */
    public function returned_on_or_before_the_due_date_is_on_time(): void
    {
        $itr = $this->itr('2026-11-12', '2026-11-06');
        $this->assertTrue($itr->isReturnedOnTime());
        $this->assertFalse($itr->isOverdue());
        $this->assertFalse($itr->isApproachingDueDate());

        $this->assertTrue($this->itr('2026-11-12', '2026-11-12')->isReturnedOnTime(), 'El mismo día cuenta a tiempo');
    }

    /** @test */
    public function returned_late_stays_overdue_with_the_days_of_delay(): void
    {
        $itr = $this->itr('2026-11-12', '2026-11-15');
        $this->assertFalse($itr->isReturnedOnTime());
        $this->assertTrue($itr->isOverdue());
        $this->assertSame(3, $itr->daysReturnedLate());
    }

    /** @test */
    public function not_returned_and_past_due_is_overdue(): void
    {
        $this->assertTrue($this->itr(now()->subDay()->toDateString(), null)->isOverdue());
        $this->assertFalse($this->itr(now()->addDays(10)->toDateString(), null)->isOverdue());
    }
}
