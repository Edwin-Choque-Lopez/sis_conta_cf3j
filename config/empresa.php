<?php

// Datos de la empresa que aparecen en los reportes y exportaciones
return [
    // Razón social
    'nombre' => env('EMPRESA_NOMBRE', 'CAMPO FERIAL 3 DE JULIO'),

    // Número de identificación tributaria
    'nit' => env('EMPRESA_NIT', '281488020'),

    // Ciudad y país
    'ciudad' => env('EMPRESA_CIUDAD', 'ORURO - BOLIVIA'),

    // Logo usado en los PDF (ruta dentro de public/)
    'logo' => 'images/logo.png',
];
