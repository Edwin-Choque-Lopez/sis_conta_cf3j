<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CuentaController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// [CONFIG] La raíz redirige al dashboard (si no hay sesión, el middleware auth manda a /login)
Route::redirect('/', '/dashboard');

// [CONFIG] Rutas solo para invitados (no autenticados)
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1');
});

// [CONFIG] Rutas protegidas: requieren sesión iniciada
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Módulo de ejemplo (los permisos se validan dentro del controlador)
    Route::resource('cuentas', CuentaController::class)->except('show');
});
