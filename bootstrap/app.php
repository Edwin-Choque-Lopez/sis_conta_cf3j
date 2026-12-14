<?php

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
    ->withMiddleware(function (Middleware $middleware): void {
        // Inertia: se ejecuta en cada petición web y comparte datos con Vue
        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        // Spatie: alias para proteger rutas con ->middleware('permission:...')
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'activo' => VerificarUsuarioActivo::class, // cierra la sesión de cuentas desactivadas
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Página expirada (419, sesión vencida): vuelve atrás con un aviso en lugar de mostrar el error
        $exceptions->respond(function (Response $response) {
            if ($response->getStatusCode() !== 419) {
                return $response;
            }

            Inertia::flash('error', 'La página estuvo inactiva demasiado tiempo. Vuelva a intentarlo.');

            return back(303); // 303: el navegador repite con GET aunque fuera PUT, PATCH o DELETE
        });
    })->create();
