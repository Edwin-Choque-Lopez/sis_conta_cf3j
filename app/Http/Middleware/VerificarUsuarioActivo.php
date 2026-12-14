<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

// Cierra la sesión si el usuario o su empleado fueron desactivados mientras estaban conectados
class VerificarUsuarioActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario && ! $usuario->puedeIniciarSesion()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            Inertia::flash('error', 'Su cuenta fue desactivada. Comuníquese con el administrador.');

            return to_route('login');
        }

        return $next($request);
    }
}
