<?php

// Módulo de empleados: registro, validaciones de texto y CI, y desactivación

use App\Models\Empleado;
use App\Models\Usuario;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class]);
    $this->admin = Usuario::where('email', 'admin@campoferial3dejulio.com')->first();
});

// Datos válidos de un empleado nuevo
function datosEmpleado(array $cambios = []): array
{
    return [...['ci' => '7345678', 'nombres' => 'María José', 'apellidos' => 'Quispe Mamani', 'cargo' => 'Auxiliar Contable'], ...$cambios];
}

test('el administrador registra un empleado y se limpian los espacios', function () {
    $this->actingAs($this->admin)
        ->post(route('empleados.store'), datosEmpleado(['nombres' => '  María   José ', 'ci' => ' 7345678-1b ']))
        ->assertRedirect(route('empleados.index'));

    $empleado = Empleado::where('ci', '7345678-1B')->first();
    expect($empleado)->not->toBeNull()
        ->and($empleado->nombres)->toBe('María José')
        ->and($empleado->estado)->toBeTrue();
});

test('nombres, apellidos y cargo solo aceptan letras y espacios', function (string $campo, string $valor) {
    $this->actingAs($this->admin)
        ->post(route('empleados.store'), datosEmpleado([$campo => $valor]))
        ->assertSessionHasErrors($campo);
})->with([
    ['nombres', 'Juan2'],
    ['nombres', 'Juan_Pérez'],
    ['apellidos', 'López-Ríos'],
    ['cargo', 'Cajero #1'],
]);

test('nombres y apellidos admiten como máximo 35 caracteres', function () {
    $this->actingAs($this->admin)
        ->post(route('empleados.store'), datosEmpleado(['nombres' => str_repeat('a', 36), 'apellidos' => str_repeat('b', 35)]))
        ->assertSessionHasErrors('nombres')
        ->assertSessionDoesntHaveErrors('apellidos');
});

test('todos los campos son obligatorios', function () {
    $this->actingAs($this->admin)
        ->post(route('empleados.store'), [])
        ->assertSessionHasErrors(['ci', 'nombres', 'apellidos', 'cargo']);
});

test('el CI debe tener formato válido y ser único', function () {
    $this->actingAs($this->admin)->post(route('empleados.store'), datosEmpleado(['ci' => '12AB']))->assertSessionHasErrors('ci');
    $this->actingAs($this->admin)->post(route('empleados.store'), datosEmpleado(['ci' => '1000002']))->assertSessionHasErrors('ci');
});

test('al editar se conserva su propio CI', function () {
    $empleado = Empleado::factory()->create(['ci' => '5555555']);

    $this->actingAs($this->admin)
        ->put(route('empleados.update', $empleado), datosEmpleado(['ci' => '5555555', 'cargo' => 'Cajero']))
        ->assertSessionHasNoErrors();

    expect($empleado->refresh()->cargo)->toBe('Cajero');
});

test('el listado indica si el empleado ya tiene usuario y filtra por estado', function () {
    Empleado::factory()->inactivo()->create();

    $this->actingAs($this->admin)
        ->get(route('empleados.index', ['estado' => 'inactivos']))
        ->assertInertia(fn (Assert $page) => $page->component('empleados/Index')->has('empleados.data', 1));

    $this->actingAs($this->admin)
        ->get(route('empleados.index', ['buscar' => '1000002']))
        ->assertInertia(fn (Assert $page) => $page->where('empleados.data.0.tiene_usuario', true));
});

test('desactivar un empleado impide el acceso de su usuario; no puede desactivarse a sí mismo', function () {
    $contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($this->admin)->patch(route('empleados.estado', $contador->empleado));
    expect($contador->refresh()->puedeIniciarSesion())->toBeFalse();

    $this->actingAs($this->admin)->patch(route('empleados.estado', $this->admin->empleado));
    expect($this->admin->empleado->refresh()->estado)->toBeTrue();
});

test('el contador no tiene acceso al módulo de empleados', function () {
    $contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($contador)->get(route('empleados.index'))->assertForbidden();
    $this->actingAs($contador)->post(route('empleados.store'), datosEmpleado())->assertForbidden();
});

test('quien no es súper administrador no desactiva al empleado de un usuario con más permisos', function () {
    $rol = Role::create(['name' => 'PERSONAL']);
    $rol->syncPermissions(['empleados.ver', 'empleados.desactivar']);
    $encargado = Usuario::factory()->create()->assignRole($rol);
    $contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    $sinUsuario = Empleado::factory()->create();

    $this->actingAs($encargado)->patch(route('empleados.estado', $contador->empleado_id))
        ->assertSessionHas('inertia.flash_data.error');
    $this->actingAs($encargado)->patch(route('empleados.estado', $sinUsuario));

    expect($contador->empleado->refresh()->estado)->toBeTrue()
        ->and($sinUsuario->refresh()->estado)->toBeFalse();
});
