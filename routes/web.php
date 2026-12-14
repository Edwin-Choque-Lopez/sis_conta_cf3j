<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CuentaController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// La raíz redirige al dashboard (si no hay sesión, el middleware auth manda a /login)
Route::redirect('/', '/dashboard');

// Rutas solo para invitados (no autenticados)
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1');
});

// Rutas protegidas: requieren sesión iniciada
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Plan de cuentas (los permisos se validan dentro del controlador)
    Route::resource('plan-cuentas', CuentaController::class)
        ->except('show')
        ->names('plan_cuentas')
        ->parameters(['plan-cuentas' => 'cuenta']);
    Route::patch('/plan-cuentas/{cuenta}/estado', [CuentaController::class, 'cambiarEstado'])
        ->name('plan_cuentas.estado');
    Route::get('/plan-cuentas/exportar/{formato}', [CuentaController::class, 'exportar'])
        ->whereIn('formato', ['csv', 'xlsx', 'pdf'])
        ->name('plan_cuentas.exportar');
});
