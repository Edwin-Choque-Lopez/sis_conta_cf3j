<?php

// Módulo de roles: solo lo administra el SUPER ADMINISTRADOR, cuyo rol está protegido

use App\Models\Usuario;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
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

    $cf3j_rol = Role::findByName('AUXILIAR CONTABLE');
    expect($cf3j_rol->permissions->pluck('name')->sort()->values()->all())->toBe(['comprobantes.ver', 'plan_cuentas.ver']);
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
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->component('roles/Create')
            ->where('modulos', fn ($cf3j_modulos) => count(collect($cf3j_modulos)->firstWhere('modulo', 'plan_cuentas')['permisos']) === 6));
});

test('editar un rol cambia sus permisos', function () {
    $cf3j_contador = Role::findByName(Usuario::ROL_CONTADOR);

    $this->actingAs($this->admin)
        ->put(route('roles.update', $cf3j_contador), ['name' => Usuario::ROL_CONTADOR, 'permisos' => ['plan_cuentas.ver']])
        ->assertRedirect(route('roles.index'));

    expect($cf3j_contador->refresh()->permissions->pluck('name')->all())->toBe(['plan_cuentas.ver']);
});

test('el SUPER ADMINISTRADOR no se edita ni se elimina', function () {
    $cf3j_rolSuperAdministrador = Role::findByName(Usuario::ROL_SUPER_ADMINISTRADOR);

    $this->actingAs($this->admin)->put(route('roles.update', $cf3j_rolSuperAdministrador), ['name' => 'OTRO', 'permisos' => ['plan_cuentas.ver']]);
    $this->actingAs($this->admin)->delete(route('roles.destroy', $cf3j_rolSuperAdministrador));

    expect(Role::where('name', Usuario::ROL_SUPER_ADMINISTRADOR)->exists())->toBeTrue()
        ->and($cf3j_rolSuperAdministrador->refresh()->permissions()->count())->toBe(53);
});

test('un rol con usuarios no se elimina; uno sin usuarios sí', function () {
    $this->actingAs($this->admin)->delete(route('roles.destroy', Role::findByName(Usuario::ROL_CONTADOR)));
    expect(Role::where('name', Usuario::ROL_CONTADOR)->exists())->toBeTrue();

    $cf3j_rolSinUsuarios = Role::create(['name' => 'TEMPORAL']);
    $this->actingAs($this->admin)->delete(route('roles.destroy', $cf3j_rolSinUsuarios))->assertRedirect(route('roles.index'));
    expect(Role::where('name', 'TEMPORAL')->exists())->toBeFalse();
});

test('el contador no tiene acceso al módulo de roles', function () {
    $cf3j_contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($cf3j_contador)->get(route('roles.index'))
        ->assertForbidden()
        ->assertSee('No tiene el rol necesario para realizar esta acción.');
});

test('un rol cuyo único usuario está inactivo tampoco se elimina', function () {
    $cf3j_rol = Role::create(['name' => 'AUXILIAR']);
    $cf3j_rol->syncPermissions(['plan_cuentas.ver']);
    Usuario::factory()->create(['estado' => false])->assignRole($cf3j_rol);

    $this->actingAs($this->admin)->delete(route('roles.destroy', $cf3j_rol))
        ->assertSessionHas('inertia.flash_data.error', fn ($cf3j_mensaje) => str_contains($cf3j_mensaje, 'aunque estén inactivos'));

    expect(Role::where('name', 'AUXILIAR')->exists())->toBeTrue();
});

test('no existen permisos del módulo de roles: no se pueden otorgar', function () {
    $this->actingAs($this->admin)
        ->get(route('roles.create'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->where('modulos', fn ($cf3j_modulos) => collect($cf3j_modulos)->doesntContain('modulo', 'roles')
                && collect(collect($cf3j_modulos)->firstWhere('modulo', 'usuarios')['permisos'])->contains('nombre', 'usuarios.asignar_roles')));

    $this->actingAs($this->admin)
        ->post(route('roles.store'), ['name' => 'JEFE DE AREA', 'permisos' => ['roles.crear']])
        ->assertSessionHasErrors('permisos.0');
});

test('quien no es súper administrador no entra al módulo de roles aunque tenga todos los demás permisos', function () {
    $cf3j_rol = Role::create(['name' => 'JEFE DE AREA']);
    $cf3j_rol->syncPermissions(Permission::all());
    $cf3j_jefe = Usuario::factory()->create()->assignRole($cf3j_rol);
    $cf3j_contador = Role::findByName(Usuario::ROL_CONTADOR);

    $this->actingAs($cf3j_jefe)->get(route('roles.index'))->assertForbidden();
    $this->actingAs($cf3j_jefe)->get(route('roles.create'))->assertForbidden();
    $this->actingAs($cf3j_jefe)->post(route('roles.store'), ['name' => 'AYUDANTE', 'permisos' => ['plan_cuentas.ver']])->assertForbidden();
    $this->actingAs($cf3j_jefe)->get(route('roles.edit', $cf3j_contador))->assertForbidden();
    $this->actingAs($cf3j_jefe)->put(route('roles.update', $cf3j_contador), ['name' => 'CONTADOR', 'permisos' => ['plan_cuentas.ver']])->assertForbidden();
    $this->actingAs($cf3j_jefe)->delete(route('roles.destroy', $cf3j_rol))->assertForbidden();

    expect(Role::where('name', 'AYUDANTE')->exists())->toBeFalse()
        ->and($cf3j_contador->refresh()->permissions()->count())->toBe(40)
        ->and(Role::where('name', 'JEFE DE AREA')->exists())->toBeTrue();
});
