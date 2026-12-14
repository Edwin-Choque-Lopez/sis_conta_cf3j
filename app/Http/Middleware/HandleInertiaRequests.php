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
        $user = $request->user();

        return [
            ...parent::share($request),

            // Usuario autenticado con sus roles y permisos (Spatie), disponible en todas las páginas Vue
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'roles' => $user->getRoleNames(),
                    'permissions' => $user->getAllPermissions()->pluck('name'),
                ] : null,
            ],
        ];
    }
}
