<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

// Anota en storage/logs/seguridad-AAAA-MM-DD.log quién entra, quién falla y quién sale; nunca la contraseña.
// Laravel detecta solo los métodos handle* de app/Listeners (no hace falta registrarlos)
class RegistrarAccesos
{
    // Canal de config/logging.php
    public const CANAL = 'seguridad';

    // Entró al sistema
    public function handleLogin(Login $cf3j_evento): void
    {
        self::anotar('info', 'Inicio de sesión', $cf3j_evento->user->email, $cf3j_evento->user->getAuthIdentifier());
    }

    // Correo, contraseña o estado incorrectos
    public function handleFailed(Failed $cf3j_evento): void
    {
        self::anotar('warning', 'Inicio de sesión fallido', $cf3j_evento->credentials['email'] ?? null, $cf3j_evento->user?->getAuthIdentifier());
    }

    // Salió del sistema (o se cerró su sesión al desactivarlo)
    public function handleLogout(Logout $cf3j_evento): void
    {
        if ($cf3j_evento->user) {
            self::anotar('info', 'Cierre de sesión', $cf3j_evento->user->email, $cf3j_evento->user->getAuthIdentifier());
        }
    }

    // Superó los intentos permitidos (lo llama el limitador «login» de AppServiceProvider)
    public static function bloqueo(Request $cf3j_peticion): void
    {
        $cf3j_correo = $cf3j_peticion->input('email');

        self::anotar('warning', 'Inicio de sesión bloqueado por demasiados intentos', is_string($cf3j_correo) ? $cf3j_correo : null);
    }

    // Una línea del registro: el correo se recorta porque lo escribe cualquiera, sin haber entrado
    private static function anotar(string $cf3j_nivel, string $cf3j_mensaje, mixed $cf3j_correo, mixed $cf3j_usuarioId = null): void
    {
        Log::channel(self::CANAL)->log($cf3j_nivel, $cf3j_mensaje, [
            'correo' => is_string($cf3j_correo) ? mb_substr($cf3j_correo, 0, 60) : null,
            'usuario_id' => $cf3j_usuarioId,
            'ip' => request()->ip(),
        ]);
    }
}
