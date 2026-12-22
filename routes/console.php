<?php

use App\Models\Entidad;
use App\Models\Gestion;
use App\Models\Personal;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cierra las gestiones pasadas cuyo plazo llegó (lo mismo que se hace al iniciar sesión); ver ../CierreAutomaticoGestion.md
Artisan::command('gestiones:cerrar-vencidas', function () {
    $cf3j_cerradas = Gestion::cerrarVencidas();

    $this->info($cf3j_cerradas === [] ? 'No hay gestiones por cerrar.' : 'Gestiones cerradas automáticamente: '.implode(', ', $cf3j_cerradas).'.');
})->purpose('Cierra automáticamente las gestiones pasadas cuyo plazo de cierre ya llegó');

// Lista a las personas registradas a la vez en Personal y en Entidades (mismo CI); solo consulta, no cambia nada
Artisan::command('personas:repetidas', function () {
    $cf3j_personal = Personal::query()->whereIn('ci', Entidad::query()->where('tipo_documento', 'CI')->select('nit_ci'))->orderBy('ci')->get();

    if ($cf3j_personal->isEmpty()) {
        $this->info('Ninguna persona está repetida entre Personal y Entidades.');

        return;
    }

    $cf3j_entidades = Entidad::query()->where('tipo_documento', 'CI')->whereIn('nit_ci', $cf3j_personal->pluck('ci'))->get()->keyBy('nit_ci');
    $cf3j_estado = fn (bool $cf3j_activo) => $cf3j_activo ? 'Activo' : 'Inactivo';

    $this->table(['CI', 'En Personal', 'Estado', 'En Entidades', 'Estado'], $cf3j_personal->map(fn (Personal $cf3j_persona) => [
        $cf3j_persona->ci,
        $cf3j_persona->nombre_completo,
        $cf3j_estado($cf3j_persona->estado),
        $cf3j_entidades[$cf3j_persona->ci]->razon_social,
        $cf3j_estado($cf3j_entidades[$cf3j_persona->ci]->estado),
    ])->all());
})->purpose('Lista a las personas repetidas entre Personal y Entidades');
