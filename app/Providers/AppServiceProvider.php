<?php

namespace App\Providers;

use App\Models\Usuario;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        Gate::before(fn (Usuario $cf3j_usuarioActual) => $cf3j_usuarioActual->esSuperAdministrador() ? true : null);

        // Inicio de sesión: 5 intentos por minuto por correo y equipo, y 20 por equipo (frena ataques a varias cuentas)
        RateLimiter::for('login', fn (Request $cf3j_peticion) => [
            Limit::perMinute(5)->by(mb_strtolower(trim((string) $cf3j_peticion->input('email'))).'|'.$cf3j_peticion->ip()),
            Limit::perMinute(20)->by($cf3j_peticion->ip()),
        ]);
    }
}
