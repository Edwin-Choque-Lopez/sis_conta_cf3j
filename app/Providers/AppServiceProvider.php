<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // [CONFIG] Spatie: el rol Administrador tiene acceso a todo
        Gate::before(fn ($user, $ability) => $user->hasRole('Administrador') ? true : null);
    }
}
