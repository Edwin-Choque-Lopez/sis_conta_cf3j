<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Gestion;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

// Autenticación manual: login y logout (sin registro público, los usuarios los crea el administrador)
class LoginController extends Controller
{
    // Muestra el formulario de inicio de sesión
    public function create(): Response
    {
        return Inertia::render('auth/Login');
    }

    // Valida las credenciales e inicia la sesión
    public function store(Request $cf3j_peticion): RedirectResponse
    {
        // El correo se guarda sin espacios y en minúsculas: se compara igual
        if (is_string($cf3j_peticion->input('email'))) {
            $cf3j_peticion->merge(['email' => mb_strtolower(trim($cf3j_peticion->input('email')))]);
        }

        $cf3j_credenciales = $cf3j_peticion->validate([
            'email' => ['required', 'email', 'max:60'],
            'password' => ['required', 'string'],
        ]);

        // Solo entra si la contraseña es correcta y el usuario y su personal están activos
        if (! Auth::attemptWhen($cf3j_credenciales, fn (Usuario $cf3j_usuario) => $cf3j_usuario->puedeIniciarSesion())) {
            // Mensaje genérico: no revela si falló el correo, la contraseña o el estado
            throw ValidationException::withMessages([
                'email' => 'Las credenciales no coinciden con nuestros registros.',
            ]);
        }

        $cf3j_peticion->session()->regenerate(); // evita fijación de sesión

        // Cierre automático de la gestión anterior: desde el 1 de julio (o un mes después de reabrirla), aunque falten escaneados
        if ($cf3j_cerradas = Gestion::cerrarVencidas()) {
            Inertia::flash('success', count($cf3j_cerradas) === 1
                ? "La gestión {$cf3j_cerradas[0]} se cerró automáticamente: sus comprobantes solo se consultan."
                : 'Las gestiones '.implode(', ', $cf3j_cerradas).' se cerraron automáticamente: sus comprobantes solo se consultan.');
        }

        return redirect()->intended(route('dashboard'));
    }

    // Cierra la sesión
    public function destroy(Request $cf3j_peticion): RedirectResponse
    {
        Auth::guard('web')->logout();

        $cf3j_peticion->session()->invalidate();
        $cf3j_peticion->session()->regenerateToken();
        Inertia::clearHistory(); // las páginas del historial del navegador ya no se pueden leer

        return redirect()->route('login');
    }
}
