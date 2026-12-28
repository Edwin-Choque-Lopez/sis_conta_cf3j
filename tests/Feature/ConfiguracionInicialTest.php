<?php

// Pruebas de la configuración base: login, Inertia, Spatie y acceso al plan de cuentas

use App\Models\Cuenta;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('un invitado es redirigido al login', function () {
    $this->get('/')->assertRedirect('/dashboard');
    $this->get('/dashboard')->assertRedirect('/login');
});

test('la página de login se renderiza con Inertia', function () {
    $this->get('/login')
        ->assertOk()
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('auth/Login'));
});

test('el administrador inicia sesión y ve el dashboard con sus permisos', function () {
    $this->post('/login', ['email' => 'admin@campoferial3dejulio.com', 'password' => 'admin123'])
        ->assertRedirect('/dashboard');

    $this->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->component('Dashboard')
            ->where('auth.user.email', 'admin@campoferial3dejulio.com')
            ->where('auth.user.roles', [Usuario::ROL_SUPER_ADMINISTRADOR])
            ->has('auth.user.permissions'));
});

test('credenciales incorrectas muestran error de validación', function () {
    $this->from('/login')
        ->post('/login', ['email' => 'admin@campoferial3dejulio.com', 'password' => 'incorrecta'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('un usuario sin permiso recibe 403 en el plan de cuentas', function () {
    $cf3j_usuario = Usuario::factory()->create();

    $this->actingAs($cf3j_usuario)->get('/plan-cuentas')->assertForbidden();
});

test('un usuario que solo puede ver el plan no puede crear cuentas', function () {
    $cf3j_usuario = Usuario::factory()->create()->givePermissionTo('plan_cuentas.ver');
    $cf3j_cuentaActivo = Cuenta::where('codigo_cuenta', '1')->first();

    $this->actingAs($cf3j_usuario)->get('/plan-cuentas')->assertOk();
    $this->actingAs($cf3j_usuario)->get("/plan-cuentas/create?padre={$cf3j_cuentaActivo->id}")->assertForbidden();
});

test('el contador crea una subcuenta y recibe un mensaje flash', function () {
    $cf3j_contador = Usuario::factory()->create()->assignRole(Usuario::ROL_CONTADOR);
    $cf3j_cuentaActivo = Cuenta::where('codigo_cuenta', '1')->first();

    $this->actingAs($cf3j_contador)
        ->post('/plan-cuentas', ['cuenta_padre_id' => $cf3j_cuentaActivo->id, 'nombre_cuenta' => 'OTROS ACTIVOS', 'flujo_efectivo' => 'INVERSION'])
        ->assertRedirect('/plan-cuentas');

    expect(Cuenta::where('codigo_cuenta', '103')->value('nombre_cuenta'))->toBe('OTROS ACTIVOS');

    $this->actingAs($cf3j_contador)
        ->get('/plan-cuentas')
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->component('cuentas/Index')
            ->has('cuentas', 460)
            ->hasFlash('success', 'Cuenta 103 creada correctamente.'));
});

test('si la página expiró (419) vuelve atrás con un aviso en lugar de mostrar el error', function () {
    Route::middleware('web')->post('/prueba-pagina-expirada', fn () => abort(419));

    $this->from('/login')->post('/prueba-pagina-expirada')
        ->assertStatus(303)
        ->assertRedirect('/login')
        ->assertSessionHas('inertia.flash_data.error');
});
