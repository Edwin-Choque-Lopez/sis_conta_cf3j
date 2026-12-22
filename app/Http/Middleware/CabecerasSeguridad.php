<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Cabeceras que le piden al navegador proteger las páginas (otras webs no las incrustan, no adivina tipos de archivo, no guarda copias)
class CabecerasSeguridad
{
    public function handle(Request $cf3j_peticion, Closure $cf3j_siguiente): Response
    {
        $cf3j_respuesta = $cf3j_siguiente($cf3j_peticion);
        $cf3j_cabeceras = $cf3j_respuesta->headers;

        $cf3j_cabeceras->set('X-Frame-Options', 'SAMEORIGIN');
        $cf3j_cabeceras->set('X-Content-Type-Options', 'nosniff');
        $cf3j_cabeceras->set('Referrer-Policy', 'same-origin');
        $cf3j_cabeceras->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        // Solo en las páginas: en un PDF, object-src puede impedir que el visor del navegador lo muestre
        if (str_starts_with((string) $cf3j_cabeceras->get('Content-Type'), 'text/html')) {
            $cf3j_cabeceras->set('Content-Security-Policy', "frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
        }

        // Con HTTPS, el navegador no vuelve a usar HTTP durante un año
        if ($cf3j_peticion->isSecure()) {
            $cf3j_cabeceras->set('Strict-Transport-Security', 'max-age=31536000');
        }

        // Con sesión, el navegador no guarda copias: al salir, el botón Atrás no muestra datos
        if ($cf3j_peticion->hasSession() && $cf3j_peticion->user()) {
            $cf3j_cabeceras->set('Cache-Control', 'no-store, private');
        }

        return $cf3j_respuesta;
    }
}
