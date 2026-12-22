<?php

namespace App\Providers;

use App\Listeners\RegistrarAccesos;
use App\Models\Usuario;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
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
        RateLimiter::for('login', function (Request $cf3j_peticion) {
            $cf3j_correo = $cf3j_peticion->input('email');
            $cf3j_clave = is_string($cf3j_correo) ? mb_strtolower(trim($cf3j_correo)) : ''; // un arreglo no es un correo

            // Al superar el límite se anota en el registro de seguridad y se responde 429, como siempre
            $cf3j_bloquear = function (Request $cf3j_peticionBloqueada, array $cf3j_cabeceras) {
                RegistrarAccesos::bloqueo($cf3j_peticionBloqueada);

                throw new ThrottleRequestsException('Too Many Attempts.', null, $cf3j_cabeceras);
            };

            return [
                Limit::perMinute(5)->by($cf3j_clave.'|'.$cf3j_peticion->ip())->response($cf3j_bloquear),
                Limit::perMinute(20)->by($cf3j_peticion->ip())->response($cf3j_bloquear),
            ];
        });
    }
}
