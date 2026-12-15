<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

// Página de inicio después del login (ruta /dashboard)
class DashboardController extends Controller
{
    // Página de inicio después del login
    public function __invoke(Request $cf3j_peticion): Response
    {
        return Inertia::render('Dashboard', [
            // Aquí se enviarán luego los totales y saldos del sistema
        ]);
    }
}
