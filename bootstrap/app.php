<?php

use App\Http\Middleware\CabecerasSeguridad;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\VerificarUsuarioActivo;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $cf3j_middleware): void {
        // Cabeceras de seguridad en todas las respuestas (también en las de error)
        $cf3j_middleware->append(CabecerasSeguridad::class);

        // Inertia: se ejecuta en cada petición web y comparte datos con Vue
        $cf3j_middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        // Spatie: alias para proteger rutas con ->middleware('permission:...')
        $cf3j_middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'activo' => VerificarUsuarioActivo::class, // cierra la sesión de cuentas desactivadas
        ]);
    })
    ->withExceptions(function (Exceptions $cf3j_excepciones): void {
        $cf3j_excepciones->shouldRenderJsonWhen(
            fn (Request $cf3j_peticion) => $cf3j_peticion->is('api/*') || $cf3j_peticion->expectsJson(),
        );

        // Página expirada (419) o archivo más grande de lo que acepta el servidor (413, post_max_size de PHP):
        // vuelve atrás con un aviso en lugar de mostrar el error
        $cf3j_excepciones->respond(function (Response $cf3j_respuesta) {
            $cf3j_mensaje = match ($cf3j_respuesta->getStatusCode()) {
                419 => 'La página estuvo inactiva demasiado tiempo. Vuelva a intentarlo.',
                413 => 'El archivo es más grande de lo que acepta el servidor. Elija uno más liviano.',
                default => null,
            };

            if ($cf3j_mensaje === null) {
                return $cf3j_respuesta;
            }

            Inertia::flash('error', $cf3j_mensaje);

            return back(303); // 303: el navegador repite con GET aunque fuera POST, PUT, PATCH o DELETE
        });
    })->create();
