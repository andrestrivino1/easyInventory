<?php

namespace App\Providers;

use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Buzón del módulo Correo (spec 010). Una conexión por petición.
        $this->app->scoped(\App\Services\Mail\Mailbox::class, fn () => new \App\Services\Mail\ImapMailbox(config('mailbox')));
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        // Paginación en español con el estilo del sistema (resources/views/vendor/pagination).
        Paginator::defaultView('vendor.pagination.ei');
        Paginator::defaultSimpleView('vendor.pagination.ei-simple');

        Gate::define('liquidaciones.access', function ($user) {
            return in_array($user->rol, ['admin', 'placas'], true);
        });

        // Gastos mensuales: exclusivo de administradores (el rol "placas" no accede).
        Gate::define('liquidaciones.gastos.access', function ($user) {
            return $user->rol === 'admin';
        });

        // Informes/Analítica de liquidaciones: exclusivo de administradores
        // (dato sensible: sueldos y utilidad). El rol "placas" no accede.
        Gate::define('liquidaciones.reportes.access', function ($user) {
            return $user->rol === 'admin';
        });
    }
}
