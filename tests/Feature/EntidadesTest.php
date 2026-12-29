<?php

// Módulo de entidades: persona (CI), empresa (NIT) u otro (CI o NIT), NIT/CI único, ficha y desactivación (sin borrado)

use App\Http\Requests\StoreEntidadRequest;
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
    return [...['tipo_entidad' => 'EMPRESA', 'nit_ci' => '1023456029', 'razon_social' => 'Distribuidora Oruro S.R.L.'], ...$cf3j_cambios];
}

test('el contador registra una empresa; la razón social se guarda en mayúsculas y limpia', function () {
    $this->actingAs($this->contador)
        ->post(route('entidades.store'), datosEntidad(['razon_social' => '  distribuidora   oruro s.r.l. ', 'nit_ci' => ' 1023456029 ']))
        ->assertSessionHasNoErrors();

    $cf3j_entidad = Entidad::where('nit_ci', '1023456029')->first();
    expect($cf3j_entidad->razon_social)->toBe('DISTRIBUIDORA ORURO S.R.L.')
        ->and($cf3j_entidad->tipo_documento)->toBe('NIT')
        ->and($cf3j_entidad->estado)->toBeTrue();
});

test('una persona se registra siempre con CI (con complemento opcional), aunque se envíe NIT', function () {
    $this->actingAs($this->contador)
        ->post(route('entidades.store'), datosEntidad(['tipo_entidad' => 'PERSONA', 'tipo_documento' => 'NIT', 'nit_ci' => '7345678-1b', 'razon_social' => 'Juan Pérez Mamani']))
        ->assertSessionHasNoErrors();

    $cf3j_persona = Entidad::where('nit_ci', '7345678-1B')->first();
    expect($cf3j_persona->tipo_entidad)->toBe('PERSONA')
        ->and($cf3j_persona->tipo_documento)->toBe('CI')
        ->and($cf3j_persona->razon_social)->toBe('JUAN PÉREZ MAMANI');
});

test('el CI de una persona tiene de 5 a 10 dígitos y su nombre solo letras', function () {
    $this->actingAs($this->contador)
        ->post(route('entidades.store'), datosEntidad(['tipo_entidad' => 'PERSONA', 'nit_ci' => '123456789012', 'razon_social' => 'Juan Pérez']))
        ->assertSessionHasErrors(['nit_ci' => StoreEntidadRequest::ERROR_CI]);

    foreach (['Juan Pérez 2', 'Juan & Pérez', 'Juan Pérez S.R.L.'] as $cf3j_nombre) {
        $this->actingAs($this->contador)
            ->post(route('entidades.store'), datosEntidad(['tipo_entidad' => 'PERSONA', 'nit_ci' => '7345678', 'razon_social' => $cf3j_nombre]))
            ->assertSessionHasErrors(['razon_social' => 'El nombre de una persona solo admite letras y espacios.']);
    }

    expect(Entidad::count())->toBe(0);
});

test('el NIT de una empresa tiene de 8 a 15 dígitos, sin complemento ni letras', function () {
    foreach (['1234567', '7345678-1B', '12345A78', '1234567890123456'] as $cf3j_nit) {
        $this->actingAs($this->contador)
            ->post(route('entidades.store'), datosEntidad(['nit_ci' => $cf3j_nit]))
            ->assertSessionHasErrors(['nit_ci' => 'El NIT solo admite números, de 8 a 15 dígitos.']);
    }

    $this->actingAs($this->contador)
        ->post(route('entidades.store'), datosEntidad(['nit_ci' => '12345678', 'razon_social' => 'Imprenta "San José" & Cía. (Oruro)']))
        ->assertSessionHasNoErrors();

    expect(Entidad::sole()->tipo_documento)->toBe('NIT');
});

test('otro tipo de entidad elige CI o NIT y se valida según lo elegido', function () {
    $this->actingAs($this->contador)
        ->post(route('entidades.store'), datosEntidad(['tipo_entidad' => 'OTRO', 'nit_ci' => '7345678']))
        ->assertSessionHasErrors(['tipo_documento' => 'Elija si el documento es CI o NIT.']);

    $this->actingAs($this->contador)
        ->post(route('entidades.store'), datosEntidad(['tipo_entidad' => 'OTRO', 'tipo_documento' => 'NIT', 'nit_ci' => '123456']))
        ->assertSessionHasErrors(['nit_ci' => 'El NIT solo admite números, de 8 a 15 dígitos.']);

    $this->actingAs($this->contador)
        ->post(route('entidades.store'), datosEntidad(['tipo_entidad' => 'OTRO', 'tipo_documento' => 'CI', 'nit_ci' => '123456-2a', 'razon_social' => 'Junta Vecinal Villa Esperanza']))
        ->assertSessionHasNoErrors();

    $cf3j_otro = Entidad::sole();
    expect($cf3j_otro->tipo_entidad)->toBe('OTRO')
        ->and($cf3j_otro->tipo_documento)->toBe('CI')
        ->and($cf3j_otro->nit_ci)->toBe('123456-2A');
});

test('el NIT/CI es obligatorio y único', function () {
    Entidad::factory()->create(['nit_ci' => '1023456029']);

    $this->actingAs($this->contador)->post(route('entidades.store'), datosEntidad(['nit_ci' => '']))->assertSessionHasErrors('nit_ci');
    $this->actingAs($this->contador)->post(route('entidades.store'), datosEntidad())->assertSessionHasErrors('nit_ci');
});

test('el tipo debe ser persona, empresa u otro y la razón social no admite símbolos raros', function () {
    foreach (['', 'CLIENTE', 'NATURAL', 'JURIDICA'] as $cf3j_tipo) {
        $this->actingAs($this->contador)
            ->post(route('entidades.store'), datosEntidad(['tipo_entidad' => $cf3j_tipo, 'tipo_documento' => 'NIT']))
            ->assertSessionHasErrors(['tipo_entidad' => 'Elija si es persona, empresa u otro.']);
    }

    $this->actingAs($this->contador)
        ->post(route('entidades.store'), datosEntidad(['razon_social' => 'EMPRESA <b>']))
        ->assertSessionHasErrors('razon_social');
});

test('al editar se conserva su propio NIT/CI', function () {
    $cf3j_entidad = Entidad::factory()->create(['nit_ci' => '555555555']);

    $this->actingAs($this->contador)
        ->put(route('entidades.update', $cf3j_entidad), datosEntidad(['nit_ci' => '555555555', 'tipo_entidad' => 'OTRO', 'tipo_documento' => 'NIT']))
        ->assertRedirect(route('entidades.show', $cf3j_entidad));

    expect($cf3j_entidad->refresh()->tipo_entidad)->toBe('OTRO');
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
    Entidad::factory()->persona()->create(['razon_social' => 'JUAN PÉREZ MAMANI']);
    Entidad::factory()->create(['nit_ci' => '987654321']);
    Entidad::factory()->otro()->create();

    $this->actingAs($this->contador)
        ->get(route('entidades.index', ['tipo_entidad' => 'PERSONA']))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->has('entidades.data', 1)->where('entidades.data.0.razon_social', 'JUAN PÉREZ MAMANI')
            ->where('entidades.data.0.tipo_documento', 'CI'));

    $this->actingAs($this->contador)
        ->get(route('entidades.index', ['tipo_entidad' => 'OTRO']))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->has('entidades.data', 1)->where('entidades.data.0.tipo_entidad', 'OTRO'));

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

test('una persona extranjera se registra con E- en el CI, pero un NIT no lo admite', function () {
    $this->actingAs($this->contador);
    $cf3j_persona = ['tipo_entidad' => 'PERSONA', 'razon_social' => 'John Smith'];

    $this->post(route('entidades.store'), datosEntidad([...$cf3j_persona, 'nit_ci' => 'e 7345678']))->assertSessionHasNoErrors();
    $cf3j_extranjera = Entidad::where('nit_ci', 'E-7345678')->sole();

    // El mismo documento escrito de otra forma está repetido; sin E- es de otra persona
    $this->post(route('entidades.store'), datosEntidad([...$cf3j_persona, 'nit_ci' => 'E7345678']))->assertSessionHasErrors('nit_ci');
    $this->post(route('entidades.store'), datosEntidad([...$cf3j_persona, 'nit_ci' => '7345678']))->assertSessionHasNoErrors();
    $this->post(route('entidades.store'), datosEntidad(['tipo_entidad' => 'OTRO', 'tipo_documento' => 'CI', 'nit_ci' => 'E-1234567-1b']))->assertSessionHasNoErrors();
    expect(Entidad::where('nit_ci', 'E-1234567-1B')->exists())->toBeTrue();

    $this->put(route('entidades.update', $cf3j_extranjera), datosEntidad([...$cf3j_persona, 'nit_ci' => 'E-7345679']))->assertSessionHasNoErrors();
    expect($cf3j_extranjera->refresh()->nit_ci)->toBe('E-7345679');

    $this->post(route('entidades.store'), datosEntidad(['nit_ci' => 'E-1023456029']))
        ->assertSessionHasErrors(['nit_ci' => 'El NIT solo admite números, de 8 a 15 dígitos.']);
});
