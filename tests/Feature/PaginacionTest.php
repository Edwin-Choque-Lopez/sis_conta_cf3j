<?php

// Paginación de los listados: 20 por defecto, 30 o 50 a elección (?por_pagina=), valores inválidos y orden de comprobantes

use App\Models\Comprobante;
use App\Models\Entidad;
use App\Models\Usuario;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class]);
    $this->admin = Usuario::where('email', 'admin@campoferial3dejulio.com')->first();
    $this->travelTo(Carbon::parse('2026-07-10 10:00:00'));
});

// Comprobante mínimo (sin líneas) con la fecha y el número indicados
function comprobantePaginado($cf3j_prueba, string $cf3j_fecha, ?int $cf3j_numero = null): Comprobante
{
    $cf3j_dia = Carbon::parse($cf3j_fecha);

    return Comprobante::create([
        'tipo_comprobante' => 'INGRESO',
        'fecha' => $cf3j_dia->toDateString(),
        'gestion' => $cf3j_dia->year,
        'mes' => $cf3j_dia->month,
        'numero_correlativo' => $cf3j_numero ?? Comprobante::siguienteNumero('INGRESO', $cf3j_dia->year, $cf3j_dia->month),
        'entidad_id' => $cf3j_prueba->entidad->id,
        'usuario_id' => $cf3j_prueba->admin->id,
        'moneda' => 'BOB',
        'glosa_general' => 'Comprobante para probar la paginación',
        'estado' => Comprobante::ESTADO_VIGENTE,
    ]);
}

test('los listados muestran 20 por defecto y aceptan 30 o 50', function (string $cf3j_ruta, string $cf3j_prop) {
    Entidad::factory()->count(55)->create();
    Usuario::factory()->count(55)->create();

    $this->actingAs($this->admin)->get(route($cf3j_ruta))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where("{$cf3j_prop}.per_page", 20)->has("{$cf3j_prop}.data", 20)->where('filtros.por_pagina', null));

    foreach ([30, 50] as $cf3j_cantidad) {
        $this->actingAs($this->admin)->get(route($cf3j_ruta, ['por_pagina' => $cf3j_cantidad]))
            ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where("{$cf3j_prop}.per_page", $cf3j_cantidad)
                ->has("{$cf3j_prop}.data", $cf3j_cantidad)
                ->where('filtros.por_pagina', $cf3j_cantidad));
    }
})->with([
    'entidades' => ['entidades.index', 'entidades'],
    'personal' => ['personal.index', 'personal'],
    'usuarios' => ['usuarios.index', 'usuarios'],
]);

test('un valor de por_pagina no permitido vuelve a 20', function (mixed $cf3j_valor) {
    Entidad::factory()->count(25)->create();

    $this->actingAs($this->admin)->get(route('entidades.index', ['por_pagina' => $cf3j_valor]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('entidades.per_page', 20)->where('filtros.por_pagina', null));
})->with([100000, 0, -5, 15, 'abc']);

test('el enlace de página conserva la cantidad elegida y los filtros', function () {
    Entidad::factory()->count(40)->create();

    $this->actingAs($this->admin)->get(route('entidades.index', ['por_pagina' => 30, 'estado' => 'activas']))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('entidades.next_page_url', fn ($cf3j_url) => str_contains($cf3j_url, 'por_pagina=30') && str_contains($cf3j_url, 'estado=activas')));
});

test('roles se listan paginados', function () {
    foreach (range(1, 25) as $cf3j_vuelta) {
        Role::create(['name' => "ROL DE PRUEBA {$cf3j_vuelta}"]);
    }

    $this->actingAs($this->admin)->get(route('roles.index'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('roles/Index')->where('roles.total', 27)->has('roles.data', 20));
    $this->actingAs($this->admin)->get(route('roles.index', ['page' => 2]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->has('roles.data', 7)->where('roles.from', 21));
});

test('los comprobantes salen del más reciente al más antiguo y en la misma fecha por número', function () {
    $this->entidad = Entidad::factory()->create();
    $cf3j_viejo = comprobantePaginado($this, '2026-07-01');
    $cf3j_mismoDia1 = comprobantePaginado($this, '2026-07-08');
    $cf3j_mismoDia2 = comprobantePaginado($this, '2026-07-08');
    $cf3j_reciente = comprobantePaginado($this, '2026-07-09');
    // Registrado al final pero con fecha antigua: no sale primero
    $cf3j_atrasado = comprobantePaginado($this, '2026-06-15');

    $this->actingAs($this->admin)->get(route('comprobantes.index'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('comprobantes.data', fn ($cf3j_filas) => collect($cf3j_filas)->pluck('id')->all() === [
            $cf3j_reciente->id, $cf3j_mismoDia2->id, $cf3j_mismoDia1->id, $cf3j_viejo->id, $cf3j_atrasado->id,
        ]));
});

test('la numeración de la segunda página empieza donde terminó la primera', function () {
    Entidad::factory()->count(45)->create();

    $this->actingAs($this->admin)->get(route('entidades.index', ['page' => 2]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('entidades.from', 21)->where('entidades.to', 40));
});
