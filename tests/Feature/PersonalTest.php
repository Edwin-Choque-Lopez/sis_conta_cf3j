<?php

// Módulo de personal: registro, validaciones de texto y CI, y desactivación

use App\Http\Requests\StorePersonalRequest;
use App\Models\Personal;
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

// Datos válidos de un personal nuevo
function datosPersonal(array $cf3j_cambios = []): array
{
    return [...['ci' => '7345678', 'nombres' => 'María José', 'apellidos' => 'Quispe Mamani', 'cargo' => 'Auxiliar Contable'], ...$cf3j_cambios];
}

test('el administrador registra un personal y se limpian los espacios', function () {
    $this->actingAs($this->admin)
        ->post(route('personal.store'), datosPersonal(['nombres' => '  María   José ', 'ci' => ' 7345678-1b ']))
        ->assertRedirect(route('personal.index'));

    $cf3j_personal = Personal::where('ci', '7345678-1B')->first();
    expect($cf3j_personal)->not->toBeNull()
        ->and($cf3j_personal->nombres)->toBe('María José')
        ->and($cf3j_personal->estado)->toBeTrue();
});

test('nombres, apellidos y cargo solo aceptan letras y espacios', function (string $cf3j_campo, string $cf3j_valor) {
    $this->actingAs($this->admin)
        ->post(route('personal.store'), datosPersonal([$cf3j_campo => $cf3j_valor]))
        ->assertSessionHasErrors($cf3j_campo);
})->with([
    ['nombres', 'Juan2'],
    ['nombres', 'Juan_Pérez'],
    ['apellidos', 'López-Ríos'],
    ['cargo', 'Cajero #1'],
]);

test('nombres y apellidos admiten como máximo 35 caracteres', function () {
    $this->actingAs($this->admin)
        ->post(route('personal.store'), datosPersonal(['nombres' => str_repeat('a', 36), 'apellidos' => str_repeat('b', 35)]))
        ->assertSessionHasErrors('nombres')
        ->assertSessionDoesntHaveErrors('apellidos');
});

test('todos los campos son obligatorios', function () {
    $this->actingAs($this->admin)
        ->post(route('personal.store'), [])
        ->assertSessionHasErrors(['ci', 'nombres', 'apellidos', 'cargo']);
});

test('el CI debe tener formato válido y ser único', function () {
    $this->actingAs($this->admin)->post(route('personal.store'), datosPersonal(['ci' => '12AB']))->assertSessionHasErrors('ci');
    $this->actingAs($this->admin)->post(route('personal.store'), datosPersonal(['ci' => '1000002']))->assertSessionHasErrors('ci');
});

test('al editar se conserva su propio CI', function () {
    $cf3j_personal = Personal::factory()->create(['ci' => '5555555']);

    $this->actingAs($this->admin)
        ->put(route('personal.update', $cf3j_personal), datosPersonal(['ci' => '5555555', 'cargo' => 'Cajero']))
        ->assertSessionHasNoErrors();

    expect($cf3j_personal->refresh()->cargo)->toBe('Cajero');
});

test('el listado indica si el personal ya tiene usuario y filtra por estado', function () {
    Personal::factory()->inactivo()->create();

    $this->actingAs($this->admin)
        ->get(route('personal.index', ['estado' => 'inactivos']))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('personal/Index')->has('personal.data', 1));

    $this->actingAs($this->admin)
        ->get(route('personal.index', ['buscar' => '1000002']))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('personal.data.0.tiene_usuario', true));
});

test('desactivar un personal impide el acceso de su usuario; no puede desactivarse a sí mismo', function () {
    $cf3j_contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($this->admin)->patch(route('personal.estado', $cf3j_contador->personal));
    expect($cf3j_contador->refresh()->puedeIniciarSesion())->toBeFalse();

    $this->actingAs($this->admin)->patch(route('personal.estado', $this->admin->personal));
    expect($this->admin->personal->refresh()->estado)->toBeTrue();
});

test('el contador no tiene acceso al módulo de personal', function () {
    $cf3j_contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($cf3j_contador)->get(route('personal.index'))->assertForbidden();
    $this->actingAs($cf3j_contador)->post(route('personal.store'), datosPersonal())->assertForbidden();
});

test('quien no es súper administrador no desactiva al personal de un usuario con más permisos', function () {
    $cf3j_rol = Role::create(['name' => 'PERSONAL']);
    $cf3j_rol->syncPermissions(['personal.ver', 'personal.desactivar']);
    $cf3j_encargado = Usuario::factory()->create()->assignRole($cf3j_rol);
    $cf3j_contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    $cf3j_sinUsuario = Personal::factory()->create();

    $this->actingAs($cf3j_encargado)->patch(route('personal.estado', $cf3j_contador->personal_id))
        ->assertSessionHas('inertia.flash_data.error');
    $this->actingAs($cf3j_encargado)->patch(route('personal.estado', $cf3j_sinUsuario));

    expect($cf3j_contador->personal->refresh()->estado)->toBeTrue()
        ->and($cf3j_sinUsuario->refresh()->estado)->toBeFalse();
});

test('quien no es súper administrador no edita al personal de un usuario con más permisos', function () {
    $cf3j_rol = Role::create(['name' => 'PERSONAL']);
    $cf3j_rol->syncPermissions(['personal.ver', 'personal.editar']);
    $cf3j_encargado = Usuario::factory()->create()->assignRole($cf3j_rol);
    $cf3j_personalAdmin = $this->admin->personal;
    $cf3j_sinUsuario = Personal::factory()->create();

    $this->actingAs($cf3j_encargado)->get(route('personal.edit', $cf3j_personalAdmin))
        ->assertRedirect(route('personal.index'))
        ->assertSessionHas('inertia.flash_data.error');
    $this->actingAs($cf3j_encargado)
        ->put(route('personal.update', $cf3j_personalAdmin), datosPersonal(['ci' => '9999999', 'nombres' => 'Otro', 'cargo' => 'Portero']))
        ->assertRedirect(route('personal.index'));
    $this->actingAs($cf3j_encargado)
        ->put(route('personal.update', $cf3j_sinUsuario), datosPersonal(['ci' => $cf3j_sinUsuario->ci, 'cargo' => 'Cajero']))
        ->assertSessionHasNoErrors();

    expect($cf3j_personalAdmin->refresh()->ci)->not->toBe('9999999')
        ->and($cf3j_personalAdmin->nombres)->not->toBe('Otro')
        ->and($cf3j_sinUsuario->refresh()->cargo)->toBe('Cajero');

    // El listado marca a quién puede modificar
    $this->actingAs($cf3j_encargado)->get(route('personal.index', ['buscar' => $cf3j_personalAdmin->ci]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('personal.data.0.administrable', false));
});

test('la ficha del personal muestra sus datos y los de su usuario', function () {
    $cf3j_contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    $cf3j_sinUsuario = Personal::factory()->create();

    $this->actingAs($this->admin)->get(route('personal.show', $cf3j_contador->personal))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->component('personal/Show')
            ->where('personal.ci', $cf3j_contador->personal->ci)
            ->where('usuario.email', 'contador@campoferial3dejulio.com')
            ->where('usuario.rol', Usuario::ROL_CONTADOR)
            ->where('administrable', true));

    $this->actingAs($this->admin)->get(route('personal.show', $cf3j_sinUsuario))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('usuario', null));
});

test('la ficha del personal se ve con personal.ver, aunque no pueda modificarlo', function () {
    $cf3j_rol = Role::create(['name' => 'CONSULTA']);
    $cf3j_rol->syncPermissions(['personal.ver']);
    $cf3j_consulta = Usuario::factory()->create()->assignRole($cf3j_rol);
    $cf3j_contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($cf3j_consulta)->get(route('personal.show', $this->admin->personal))
        ->assertOk()
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('administrable', false));

    $this->actingAs($cf3j_contador)->get(route('personal.show', $this->admin->personal))->assertForbidden();
});

test('el CI de un extranjero lleva E- al inicio y solo se cuentan los dígitos del número', function () {
    $this->actingAs($this->admin);

    foreach (['e-12345' => 'E-12345', 'E 12345678' => 'E-12345678', 'E1234567890' => 'E-1234567890', 'E-1234567890-1a' => 'E-1234567890-1A'] as $cf3j_escrito => $cf3j_guardado) {
        $this->post(route('personal.store'), datosPersonal(['ci' => $cf3j_escrito]))->assertSessionHasNoErrors();
        expect(Personal::where('ci', $cf3j_guardado)->exists())->toBeTrue();
    }

    foreach (['E-1234', 'E-12345678901', 'X-1234567', '1234567-E', 'E--1234567', 'EE-1234567', 'E-'] as $cf3j_ci) {
        $this->post(route('personal.store'), datosPersonal(['ci' => $cf3j_ci]))->assertSessionHasErrors(['ci' => StorePersonalRequest::ERROR_CI]);
    }

    $cf3j_personal = Personal::where('ci', 'E-12345678')->sole();
    $this->put(route('personal.update', $cf3j_personal), datosPersonal(['ci' => 'E12345679']))->assertSessionHasNoErrors();
    expect($cf3j_personal->refresh()->ci)->toBe('E-12345679');
});
