<?php

// Módulo de roles: crear roles con permisos existentes, SUPER ADMINISTRADOR protegido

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

test('se crea un rol en mayúsculas con los permisos marcados', function () {
    $this->actingAs($this->admin)
        ->post(route('roles.store'), ['name' => ' auxiliar   contable ', 'permisos' => ['plan_cuentas.ver', 'comprobantes.ver']])
        ->assertRedirect(route('roles.index'));

    $rol = Role::findByName('AUXILIAR CONTABLE');
    expect($rol->permissions->pluck('name')->sort()->values()->all())->toBe(['comprobantes.ver', 'plan_cuentas.ver']);
});

test('el rol necesita un nombre válido, único y al menos un permiso existente', function () {
    $this->actingAs($this->admin)
        ->post(route('roles.store'), ['name' => 'Rol 2', 'permisos' => []])
        ->assertSessionHasErrors(['name', 'permisos']);

    $this->actingAs($this->admin)
        ->post(route('roles.store'), ['name' => 'contador', 'permisos' => ['no.existe']])
        ->assertSessionHasErrors(['name', 'permisos.0']);
});

test('el formulario agrupa los permisos por módulo', function () {
    $this->actingAs($this->admin)
        ->get(route('roles.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('roles/Create')
            ->where('modulos', fn ($modulos) => count(collect($modulos)->firstWhere('modulo', 'plan_cuentas')['permisos']) === 6));
});

test('editar un rol cambia sus permisos', function () {
    $contador = Role::findByName(Usuario::ROL_CONTADOR);

    $this->actingAs($this->admin)
        ->put(route('roles.update', $contador), ['name' => Usuario::ROL_CONTADOR, 'permisos' => ['plan_cuentas.ver']])
        ->assertRedirect(route('roles.index'));

    expect($contador->refresh()->permissions->pluck('name')->all())->toBe(['plan_cuentas.ver']);
});

test('el SUPER ADMINISTRADOR no se edita ni se elimina', function () {
    $super = Role::findByName(Usuario::ROL_SUPER_ADMINISTRADOR);

    $this->actingAs($this->admin)->put(route('roles.update', $super), ['name' => 'OTRO', 'permisos' => ['plan_cuentas.ver']]);
    $this->actingAs($this->admin)->delete(route('roles.destroy', $super));

    expect(Role::where('name', Usuario::ROL_SUPER_ADMINISTRADOR)->exists())->toBeTrue()
        ->and($super->refresh()->permissions()->count())->toBe(64);
});

test('un rol con usuarios no se elimina; uno sin usuarios sí', function () {
    $this->actingAs($this->admin)->delete(route('roles.destroy', Role::findByName(Usuario::ROL_CONTADOR)));
    expect(Role::where('name', Usuario::ROL_CONTADOR)->exists())->toBeTrue();

    $vacio = Role::create(['name' => 'TEMPORAL']);
    $this->actingAs($this->admin)->delete(route('roles.destroy', $vacio))->assertRedirect(route('roles.index'));
    expect(Role::where('name', 'TEMPORAL')->exists())->toBeFalse();
});

test('el contador no tiene acceso al módulo de roles', function () {
    $contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($contador)->get(route('roles.index'))
        ->assertForbidden()
        ->assertSee('No tiene permiso para realizar esta acción.');
});

test('quien no es súper administrador no otorga permisos que no tiene', function () {
    $rol = Role::create(['name' => 'JEFE DE AREA']);
    $rol->syncPermissions(['roles.ver', 'roles.crear', 'roles.editar', 'plan_cuentas.ver']);
    $jefe = Usuario::factory()->create()->assignRole($rol);

    $this->actingAs($jefe)
        ->post(route('roles.store'), ['name' => 'AYUDANTE', 'permisos' => ['plan_cuentas.ver', 'usuarios.crear']])
        ->assertSessionHasErrors('permisos');
    $this->actingAs($jefe)
        ->put(route('roles.update', $rol), ['name' => 'JEFE DE AREA', 'permisos' => [...$rol->permissions->pluck('name'), 'usuarios.crear']])
        ->assertSessionHasErrors('permisos');
    expect(Role::where('name', 'AYUDANTE')->exists())->toBeFalse()
        ->and($jefe->refresh()->can('usuarios.crear'))->toBeFalse();

    // Con permisos que sí tiene, puede crear el rol
    $this->actingAs($jefe)
        ->post(route('roles.store'), ['name' => 'AYUDANTE', 'permisos' => ['plan_cuentas.ver']])
        ->assertSessionHasNoErrors();
});
