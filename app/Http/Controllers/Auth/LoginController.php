<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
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
    public function store(Request $request): RedirectResponse
    {
        // El correo se guarda sin espacios y en minúsculas: se compara igual
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email')))]);
        }

        $credenciales = $request->validate([
            'email' => ['required', 'email', 'max:60'],
            'password' => ['required', 'string'],
        ]);

        // Solo entra si la contraseña es correcta y el usuario y su empleado están activos
        if (! Auth::attemptWhen($credenciales, fn (Usuario $usuario) => $usuario->puedeIniciarSesion())) {
            // Mensaje genérico: no revela si falló el correo, la contraseña o el estado
            throw ValidationException::withMessages([
                'email' => 'Las credenciales no coinciden con nuestros registros.',
            ]);
        }

        $request->session()->regenerate(); // evita fijación de sesión

        return redirect()->intended(route('dashboard'));
    }

    // Cierra la sesión
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
