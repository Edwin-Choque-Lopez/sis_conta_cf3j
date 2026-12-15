<?php

// Módulo de entidades: registro de personas o empresas, NIT/CI único, ficha y desactivación (sin borrado)

use App\Models\Entidad;
use App\Models\Usuario;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class]);
    $this->contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
});

// Datos válidos de una empresa nueva
function datosEntidad(array $cf3j_cambios = []): array
{
    return [...['tipo_persona' => 'JURIDICA', 'tipo_entidad' => 'PROVEEDOR', 'nit_ci' => '1023456029', 'razon_social' => 'Distribuidora Oruro S.R.L.'], ...$cf3j_cambios];
}

test('el contador registra una empresa; la razón social se guarda en mayúsculas y limpia', function () {
    $this->actingAs($this->contador)
        ->post(route('entidades.store'), datosEntidad(['razon_social' => '  distribuidora   oruro s.r.l. ', 'nit_ci' => ' 1023456029 ']))
        ->assertSessionHasNoErrors();

    $cf3j_entidad = Entidad::where('nit_ci', '1023456029')->first();
    expect($cf3j_entidad->razon_social)->toBe('DISTRIBUIDORA ORURO S.R.L.')
        ->and($cf3j_entidad->estado)->toBeTrue();
});

test('una persona natural puede registrarse con CI y complemento', function () {
    $this->actingAs($this->contador)
        ->post(route('entidades.store'), datosEntidad(['tipo_persona' => 'NATURAL', 'tipo_entidad' => 'CLIENTE', 'nit_ci' => '7345678-1b', 'razon_social' => 'Juan Pérez Mamani']))
        ->assertSessionHasNoErrors();

    expect(Entidad::where('nit_ci', '7345678-1B')->exists())->toBeTrue();
});

test('el NIT de una empresa no admite complemento ni letras', function () {
    $this->actingAs($this->contador)
        ->post(route('entidades.store'), datosEntidad(['nit_ci' => '7345678-1B']))
        ->assertSessionHasErrors('nit_ci');
});

test('el NIT/CI es obligatorio y único', function () {
    Entidad::factory()->create(['nit_ci' => '1023456029']);

    $this->actingAs($this->contador)->post(route('entidades.store'), datosEntidad(['nit_ci' => '']))->assertSessionHasErrors('nit_ci');
    $this->actingAs($this->contador)->post(route('entidades.store'), datosEntidad())->assertSessionHasErrors('nit_ci');
});

test('los tipos deben ser de la lista y la razón social no admite símbolos raros', function () {
    $this->actingAs($this->contador)
        ->post(route('entidades.store'), datosEntidad(['tipo_persona' => 'OTRA', 'tipo_entidad' => 'SOCIO', 'razon_social' => 'EMPRESA <b>']))
        ->assertSessionHasErrors(['tipo_persona', 'tipo_entidad', 'razon_social']);
});

test('al editar se conserva su propio NIT/CI', function () {
    $cf3j_entidad = Entidad::factory()->create(['nit_ci' => '555555555']);

    $this->actingAs($this->contador)
        ->put(route('entidades.update', $cf3j_entidad), datosEntidad(['nit_ci' => '555555555', 'tipo_entidad' => 'CLIENTE']))
        ->assertRedirect(route('entidades.show', $cf3j_entidad));

    expect($cf3j_entidad->refresh()->tipo_entidad)->toBe('CLIENTE');
});

test('una entidad desactivada sigue apareciendo en la lista', function () {
    $cf3j_entidad = Entidad::factory()->create();

    $this->actingAs($this->contador)->patch(route('entidades.estado', $cf3j_entidad));
    expect($cf3j_entidad->refresh()->estado)->toBeFalse();

    $this->actingAs($this->contador)
        ->get(route('entidades.index'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->component('entidades/Index')
            ->has('entidades.data', 1)
            ->where('entidades.data.0.estado', false));

    $this->actingAs($this->contador)->patch(route('entidades.estado', $cf3j_entidad));
    expect($cf3j_entidad->refresh()->estado)->toBeTrue();
});

test('la lista filtra por tipo y busca por NIT o nombre', function () {
    Entidad::factory()->create(['tipo_entidad' => 'CLIENTE', 'razon_social' => 'CLIENTE UNO']);
    Entidad::factory()->create(['tipo_entidad' => 'PROVEEDOR', 'nit_ci' => '987654321']);

    $this->actingAs($this->contador)
        ->get(route('entidades.index', ['tipo_entidad' => 'CLIENTE']))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->has('entidades.data', 1)->where('entidades.data.0.razon_social', 'CLIENTE UNO'));

    $this->actingAs($this->contador)
        ->get(route('entidades.index', ['buscar' => '98765']))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->has('entidades.data', 1)->where('entidades.data.0.nit_ci', '987654321'));
});

test('la ficha muestra la entidad y no existe la ruta para borrarla', function () {
    $cf3j_entidad = Entidad::factory()->persona()->create();

    $this->actingAs($this->contador)
        ->get(route('entidades.show', $cf3j_entidad))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('entidades/Show')->where('entidad.id', $cf3j_entidad->id));

    expect(Route::has('entidades.destroy'))->toBeFalse();
    $this->actingAs($this->contador)->delete("/entidades/{$cf3j_entidad->id}")->assertMethodNotAllowed();
});

test('sin el permiso entidades.ver no se accede', function () {
    $this->actingAs(Usuario::factory()->create())->get(route('entidades.index'))->assertForbidden();
});
