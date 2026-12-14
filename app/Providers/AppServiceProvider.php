<?php

namespace App\Providers;

use App\Models\Usuario;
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
        Gate::before(fn (Usuario $usuario) => $usuario->esSuperAdministrador() ? true : null);
    }
}
