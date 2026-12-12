<?php

// [CONFIG] Pruebas de la configuración base: login, Inertia, Spatie y módulo de ejemplo (php artisan test)

use App\Models\Cuenta;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        ->assertInertia(fn (Assert $page) => $page->component('auth/Login'));
});

test('el administrador inicia sesión y ve el dashboard con sus permisos', function () {
    $this->post('/login', ['email' => 'admin@campoferial.test', 'password' => 'password'])
        ->assertRedirect('/dashboard');

    $this->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('auth.user.email', 'admin@campoferial.test')
            ->where('auth.user.roles', ['Administrador'])
            ->has('auth.user.permissions'));
});

test('credenciales incorrectas muestran error de validación', function () {
    $this->from('/login')
        ->post('/login', ['email' => 'admin@campoferial.test', 'password' => 'incorrecta'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('un usuario sin permiso recibe 403 en el plan de cuentas', function () {
    $usuario = User::factory()->create();

    $this->actingAs($usuario)->get('/cuentas')->assertForbidden();
});

test('el rol Consulta puede ver pero no crear cuentas', function () {
    $usuario = User::factory()->create()->assignRole('Consulta');

    $this->actingAs($usuario)->get('/cuentas')->assertOk();
    $this->actingAs($usuario)->get('/cuentas/create')->assertForbidden();
});

test('el contador crea una cuenta y recibe un mensaje flash', function () {
    $contador = User::factory()->create()->assignRole('Contador');

    $this->actingAs($contador)
        ->post('/cuentas', [
            'codigo' => '1',
            'nombre' => 'Activo',
            'tipo' => 'activo',
            'nivel' => 1,
            'cuenta_padre_id' => null,
            'es_de_movimiento' => false,
        ])
        ->assertRedirect('/cuentas');

    expect(Cuenta::where('codigo', '1')->exists())->toBeTrue();

    $this->actingAs($contador)
        ->get('/cuentas')
        ->assertInertia(fn (Assert $page) => $page
            ->component('cuentas/Index')
            ->has('cuentas.data', 1)
            ->hasFlash('success', 'Cuenta creada correctamente.'));
});
