<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    // Plantilla raíz que se carga en la primera visita
    protected $rootView = 'app'; // Plantilla raíz: resources/views/app.blade.php

    // Versión de los archivos compilados
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    // Props compartidas con todas las páginas Vue
    public function share(Request $request): array
    {
        $usuario = $request->user()?->loadMissing('empleado');

        return [
            ...parent::share($request),

            // Usuario autenticado con sus roles y permisos (Spatie), disponible en todas las páginas Vue
            'auth' => [
                'user' => $usuario ? [
                    'id' => $usuario->id,
                    'email' => $usuario->email,
                    'nombre' => $usuario->empleado?->nombre_completo,
                    'cargo' => $usuario->empleado?->cargo,
                    'roles' => $usuario->getRoleNames(),
                    'permissions' => $usuario->getAllPermissions()->pluck('name'),
                ] : null,
            ],
        ];
    }
}
