<?php

// Pruebas de los seeders de roles, permisos y usuarios iniciales

use App\Models\Cuenta;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('se crean los dos roles con sus permisos', function () {
    expect(Role::pluck('name')->sort()->values()->all())
        ->toBe([Usuario::ROL_CONTADOR, Usuario::ROL_SUPER_ADMINISTRADOR])
        ->and(Permission::count())->toBe(57)
        ->and(Role::findByName(Usuario::ROL_SUPER_ADMINISTRADOR)->permissions()->count())->toBe(57)
        ->and(Role::findByName(Usuario::ROL_CONTADOR)->permissions()->count())->toBe(44);
});

test('el contador no administra usuarios, roles, personal ni auditoría', function () {
    $cf3j_contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    expect($cf3j_contador->hasRole(Usuario::ROL_CONTADOR))->toBeTrue()
        ->and($cf3j_contador->can('plan_cuentas.crear'))->toBeTrue()
        ->and($cf3j_contador->can('comprobantes.imprimir'))->toBeTrue()
        ->and($cf3j_contador->can('plan_cuentas.eliminar'))->toBeFalse()
        ->and($cf3j_contador->can('usuarios.ver'))->toBeFalse()
        ->and($cf3j_contador->can('roles.ver'))->toBeFalse()
        ->and($cf3j_contador->can('personal.ver'))->toBeFalse()
        ->and($cf3j_contador->can('auditoria.ver'))->toBeFalse();
});

test('el súper administrador puede todo, incluso permisos no registrados', function () {
    $cf3j_admin = Usuario::where('email', 'admin@campoferial3dejulio.com')->first();

    expect($cf3j_admin->hasRole(Usuario::ROL_SUPER_ADMINISTRADOR))->toBeTrue()
        ->and($cf3j_admin->can('usuarios.restablecer_password'))->toBeTrue()
        ->and($cf3j_admin->can('permiso.que_no_existe'))->toBeTrue();
});

test('el contador inicia sesión y ve el plan de cuentas pero no puede eliminar', function () {
    $this->post('/login', ['email' => 'contador@campoferial3dejulio.com', 'password' => 'contador123'])
        ->assertRedirect('/dashboard');

    $this->get(route('plan_cuentas.index'))->assertOk();
    $this->delete(route('plan_cuentas.destroy', Cuenta::where('nivel', 2)->first()))->assertForbidden();
});

test('volver a ejecutar los seeders no duplica datos', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Usuario::count())->toBe(2)
        ->and(Role::count())->toBe(2)
        ->and(Permission::count())->toBe(57);
});

test('cada usuario de prueba tiene su propia contraseña', function () {
    $this->post('/login', ['email' => 'admin@campoferial3dejulio.com', 'password' => 'contador123'])
        ->assertSessionHasErrors('email');

    $this->post('/login', ['email' => 'admin@campoferial3dejulio.com', 'password' => 'admin123'])
        ->assertRedirect('/dashboard');
});

test('el seeder elimina los permisos que ya no están en la lista', function () {
    Permission::create(['name' => 'entidades.eliminar']);

    $this->seed(RolesPermisosSeeder::class);

    expect(Permission::where('name', 'entidades.eliminar')->exists())->toBeFalse()
        ->and(Permission::count())->toBe(57)
        ->and(Permission::where('name', 'entidades.desactivar')->exists())->toBeTrue();
});

test('el seeder quita los permisos del módulo de roles a los roles que los tenían', function () {
    $cf3j_rolAntiguo = Role::create(['name' => 'JEFE DE AREA']);
    $cf3j_rolAntiguo->givePermissionTo(Permission::create(['name' => 'roles.editar']));

    $this->seed(RolesPermisosSeeder::class);

    expect(Permission::where('name', 'like', 'roles.%')->exists())->toBeFalse()
        ->and($cf3j_rolAntiguo->refresh()->permissions()->count())->toBe(0);
});
