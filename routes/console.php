<?php

use App\Models\Gestion;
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
