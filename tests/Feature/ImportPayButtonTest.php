<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsInventoryFixtures;
use Tests\TestCase;

class ImportPayButtonTest extends TestCase
{
    use RefreshDatabase;
    use BuildsInventoryFixtures;

    /** @test */
    public function pay_button_survives_admin_confirmation_until_paid(): void
    {
        $admin = $this->admin();
        $import = $this->import('VJP26-110', now()->addDays(30)->toDateString());
        $import->update(['credit_time' => '30', 'credit_paid' => false, 'admin_confirmed_at' => now()]);
        $payUrl = route('imports.mark-credit-paid', $import->id);

        $this->actingAs($admin)->get(route('imports.index'))->assertOk()->assertSee($payUrl, false);

        $this->actingAs($admin)->post($payUrl)->assertRedirect();

        $this->actingAs($admin)->get(route('imports.index'))->assertOk()->assertDontSee($payUrl, false);
    }
}
