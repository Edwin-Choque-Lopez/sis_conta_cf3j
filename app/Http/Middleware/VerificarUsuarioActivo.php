<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

// Cierra la sesión si el usuario o su personal fueron desactivados mientras estaban conectados
class VerificarUsuarioActivo
{
    public function handle(Request $cf3j_peticion, Closure $cf3j_siguiente): Response
    {
        $cf3j_usuarioActual = $cf3j_peticion->user();

        if ($cf3j_usuarioActual && ! $cf3j_usuarioActual->puedeIniciarSesion()) {
            Auth::guard('web')->logout();
            $cf3j_peticion->session()->invalidate();
            $cf3j_peticion->session()->regenerateToken();
            Inertia::clearHistory();

            Inertia::flash('error', 'Su cuenta fue desactivada. Comuníquese con el administrador.');

            return to_route('login');
        }

        return $cf3j_siguiente($cf3j_peticion);
    }
}
