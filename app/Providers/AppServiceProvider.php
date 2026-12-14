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
        Gate::before(fn (Usuario $usuario) => $usuario->esSuperAdministrador() ? true : null);

        // Inicio de sesión: 5 intentos por minuto por correo y equipo, y 20 por equipo (frena ataques a varias cuentas)
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(mb_strtolower(trim((string) $request->input('email'))).'|'.$request->ip()),
            Limit::perMinute(20)->by($request->ip()),
        ]);
    }
}
