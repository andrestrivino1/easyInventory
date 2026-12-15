<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Marca del desarrollador (ATRIO): aparece solo como crédito (pie, pantallas de acceso, "Acerca del
 * sistema", favicon); el sistema conserva el nombre y el logo del cliente.
 */
class BrandingTest extends TestCase
{
    use RefreshDatabase;

    /** @test */
    public function the_app_credits_the_developer_and_offers_the_about_dialog(): void
    {
        $admin = User::create([
            'nombre_completo' => 'Admin', 'name' => 'admin@test.com', 'email' => 'admin@test.com',
            'rol' => 'admin', 'password' => bcrypt('secret123'),
        ]);

        $this->actingAs($admin)->get(route('liquidaciones.index'))->assertOk()
            ->assertSee('data-developer-credit', false)
            ->assertSee('data-atrio-brand', false)
            ->assertSee('data-about-link', false)
            ->assertSee('data-about-modal', false)
            ->assertSee(__('common.version', ['version' => config('app.version')]))
            ->assertSee(__('common.derechos_reservados', ['year' => now()->year]))
            ->assertSee('href="'.asset('favicon.svg').'"', false)
            ->assertSee('VIDRIOS J&amp;P S.A.S.', false);
    }

    /** @test */
    public function the_login_and_the_footer_link_to_the_sister_company(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('data-group-company', false)
            ->assertSee('href="https://redjyplogistics.com"', false)
            ->assertSee(asset('images/red-jyp.png'), false);

        $admin = User::create([
            'nombre_completo' => 'Admin', 'name' => 'admin@test.com', 'email' => 'admin@test.com',
            'rol' => 'admin', 'password' => bcrypt('secret123'),
        ]);
        $this->actingAs($admin)->get(route('liquidaciones.index'))->assertOk()
            ->assertSee('data-group-company', false)
            ->assertSee('href="https://redjyplogistics.com"', false);
    }

    /** @test */
    public function the_access_pages_credit_the_developer(): void
    {
        foreach ([route('login'), route('password.request')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('data-developer-credit', false)
                ->assertSee('href="'.asset('favicon.svg').'"', false);
        }
    }
}
