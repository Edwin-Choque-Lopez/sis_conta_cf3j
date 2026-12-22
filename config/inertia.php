<?php

// Ajustes propios de Inertia (el resto usa los valores del paquete)
return [
    // Cifra las páginas guardadas en el historial del navegador; al cerrar sesión se descarta la llave (Inertia::clearHistory).
    // El navegador solo cifra con HTTPS o en localhost: con HTTP en la red local funciona igual que antes, sin cifrar
    'history' => [
        'encrypt' => (bool) env('INERTIA_ENCRYPT_HISTORY', true),
    ],
];
