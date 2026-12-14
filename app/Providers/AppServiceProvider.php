<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

// Configuración general de la aplicación al arrancar
class AppServiceProvider extends ServiceProvider
{
    // Registro de servicios (por ahora ninguno)
    public function register(): void
    {
        //
    }

    // Se ejecuta al iniciar cada petición
    public function boot(): void
    {
        // El SUPER ADMINISTRADOR pasa cualquier verificación de permisos
        Gate::before(fn (User $user) => $user->hasRole(User::ROL_SUPER_ADMINISTRADOR) ? true : null);
    }
}
