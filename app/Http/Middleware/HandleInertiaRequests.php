<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    // Plantilla raíz que se carga en la primera visita
    protected $rootView = 'app'; // Plantilla raíz: resources/views/app.blade.php

    // Versión de los archivos compilados
    public function version(Request $cf3j_peticion): ?string
    {
        return parent::version($cf3j_peticion);
    }

    // Props compartidas con todas las páginas Vue
    public function share(Request $cf3j_peticion): array
    {
        $cf3j_usuarioActual = $cf3j_peticion->user()?->loadMissing('personal');

        return [
            ...parent::share($cf3j_peticion),

            // Usuario autenticado con sus roles y permisos (Spatie), disponible en todas las páginas Vue
            'auth' => [
                'user' => $cf3j_usuarioActual ? [
                    'id' => $cf3j_usuarioActual->id,
                    'email' => $cf3j_usuarioActual->email,
                    'nombre' => $cf3j_usuarioActual->personal?->nombre_completo,
                    'cargo' => $cf3j_usuarioActual->personal?->cargo,
                    'roles' => $cf3j_usuarioActual->getRoleNames(),
                    'permissions' => $cf3j_usuarioActual->getAllPermissions()->pluck('name'),
                ] : null,
            ],
        ];
    }
}
