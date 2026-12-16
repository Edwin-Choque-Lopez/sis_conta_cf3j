<?php

// Módulo de usuarios: cuenta de acceso para empleados registrados, contraseña confirmada y un rol

use App\Models\Empleado;
use App\Models\Usuario;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class]);
    $this->admin = Usuario::where('email', 'admin@campoferial3dejulio.com')->first();
    $this->empleado = Empleado::factory()->create();
});

// Datos válidos de un usuario nuevo para $cf3j_empleado
function datosUsuario(Empleado $cf3j_empleado, array $cf3j_cambios = []): array
{
    return [...[
        'empleado_id' => $cf3j_empleado->id,
        'email' => 'nuevo@campoferial3dejulio.com',
        'password' => 'clave2026',
        'password_confirmation' => 'clave2026',
        'rol' => Usuario::ROL_CONTADOR,
    ], ...$cf3j_cambios];
}

test('se crea el usuario de un empleado con un rol y puede iniciar sesión', function () {
    $this->actingAs($this->admin)
        ->post(route('usuarios.store'), datosUsuario($this->empleado, ['email' => ' Nuevo@CampoFerial3deJulio.com ']))
        ->assertRedirect(route('usuarios.index'));

    $cf3j_usuario = Usuario::where('email', 'nuevo@campoferial3dejulio.com')->first();
    expect($cf3j_usuario->empleado_id)->toBe($this->empleado->id)
        ->and($cf3j_usuario->getRoleNames()->all())->toBe([Usuario::ROL_CONTADOR])
        ->and(Hash::check('clave2026', $cf3j_usuario->password_hash))->toBeTrue();

    auth()->logout();
    $this->post('/login', ['email' => 'nuevo@campoferial3dejulio.com', 'password' => 'clave2026'])->assertRedirect('/dashboard');
});

test('las contraseñas deben coincidir y tener letras y números', function (array $cf3j_cambios) {
    $this->actingAs($this->admin)
        ->post(route('usuarios.store'), datosUsuario($this->empleado, $cf3j_cambios))
        ->assertSessionHasErrors('password');
})->with([
    'no coinciden' => [['password_confirmation' => 'otraclave1']],
    'muy corta' => [['password' => 'ab12', 'password_confirmation' => 'ab12']],
    'sin números' => [['password' => 'soloLetras', 'password_confirmation' => 'soloLetras']],
]);

test('un empleado no puede tener dos usuarios ni usarse uno inactivo', function () {
    $cf3j_conUsuario = Usuario::where('email', 'contador@campoferial3dejulio.com')->first()->empleado;
    $cf3j_inactivo = Empleado::factory()->inactivo()->create();

    $this->actingAs($this->admin)->post(route('usuarios.store'), datosUsuario($cf3j_conUsuario))->assertSessionHasErrors('empleado_id');
    $this->actingAs($this->admin)->post(route('usuarios.store'), datosUsuario($cf3j_inactivo))->assertSessionHasErrors('empleado_id');
});

test('el correo es único y el rol debe existir', function () {
    $this->actingAs($this->admin)
        ->post(route('usuarios.store'), datosUsuario($this->empleado, ['email' => 'contador@campoferial3dejulio.com', 'rol' => 'NO EXISTE']))
        ->assertSessionHasErrors(['email', 'rol']);
});

test('el formulario solo ofrece empleados activos sin usuario', function () {
    Empleado::factory()->inactivo()->create();

    $this->actingAs($this->admin)
        ->get(route('usuarios.create', ['empleado' => $this->empleado->id]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->component('usuarios/Create')
            ->has('empleados', 1)
            ->where('empleados.0.id', $this->empleado->id)
            ->where('empleadoId', $this->empleado->id));
});

test('editar cambia el correo y el único rol', function () {
    Role::create(['name' => 'AUXILIAR CONTABLE'])->syncPermissions(['plan_cuentas.ver']);
    $cf3j_usuario = Usuario::factory()->create(['empleado_id' => $this->empleado->id]);
    $cf3j_usuario->assignRole(Usuario::ROL_CONTADOR);

    $this->actingAs($this->admin)
        ->put(route('usuarios.update', $cf3j_usuario), ['email' => 'cambiado@campoferial3dejulio.com', 'rol' => 'AUXILIAR CONTABLE'])
        ->assertRedirect(route('usuarios.index'));

    $cf3j_usuario->refresh();
    expect($cf3j_usuario->email)->toBe('cambiado@campoferial3dejulio.com')
        ->and($cf3j_usuario->getRoleNames()->all())->toBe(['AUXILIAR CONTABLE']);
});

test('el rol SUPER ADMINISTRADOR es único: el súper administrador no lo asigna al crear ni al editar', function () {
    $this->actingAs($this->admin)
        ->post(route('usuarios.store'), datosUsuario($this->empleado, ['rol' => Usuario::ROL_SUPER_ADMINISTRADOR]))
        ->assertSessionHasErrors(['rol' => Usuario::ERROR_ROL_UNICO]);
    expect(Usuario::where('email', 'nuevo@campoferial3dejulio.com')->exists())->toBeFalse();

    $cf3j_contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    $this->actingAs($this->admin)
        ->put(route('usuarios.update', $cf3j_contador), ['email' => $cf3j_contador->email, 'rol' => Usuario::ROL_SUPER_ADMINISTRADOR])
        ->assertSessionHasErrors(['rol' => Usuario::ERROR_ROL_UNICO]);
    expect($cf3j_contador->refresh()->getRoleNames()->all())->toBe([Usuario::ROL_CONTADOR]);

    // Los formularios no ofrecen el rol
    $this->actingAs($this->admin)->get(route('usuarios.create'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('roles', [Usuario::ROL_CONTADOR]));
    $this->actingAs($this->admin)->get(route('usuarios.edit', $cf3j_contador))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('roles', [Usuario::ROL_CONTADOR]));

    expect(Usuario::role(Usuario::ROL_SUPER_ADMINISTRADOR)->count())->toBe(1);
});

test('un súper administrador duplicado de antes se corrige quitándole el rol', function () {
    // Datos creados antes de la regla: dos cuentas con el rol
    $cf3j_duplicado = Usuario::factory()->create()->assignRole(Usuario::ROL_SUPER_ADMINISTRADOR);

    $this->actingAs($this->admin)
        ->put(route('usuarios.update', $cf3j_duplicado), ['email' => $cf3j_duplicado->email, 'rol' => Usuario::ROL_CONTADOR])
        ->assertSessionHasNoErrors();

    expect($cf3j_duplicado->refresh()->getRoleNames()->all())->toBe([Usuario::ROL_CONTADOR])
        ->and(Usuario::role(Usuario::ROL_SUPER_ADMINISTRADOR)->count())->toBe(1)
        ->and($this->admin->esUltimoSuperAdministrador())->toBeTrue();
});

test('nadie puede desactivarse ni cambiarse el rol a sí mismo', function () {
    $this->actingAs($this->admin)->patch(route('usuarios.estado', $this->admin));
    $this->actingAs($this->admin)
        ->put(route('usuarios.update', $this->admin), ['email' => $this->admin->email, 'rol' => Usuario::ROL_CONTADOR])
        ->assertSessionHasErrors('rol');

    expect($this->admin->refresh()->estado)->toBeTrue()
        ->and($this->admin->esSuperAdministrador())->toBeTrue();
});

test('la cuenta y el empleado del súper administrador nunca se desactivan', function () {
    // Duplicado creado antes de que el rol fuera único (la aplicación ya no lo permite)
    $cf3j_otroAdmin = Usuario::factory()->create()->assignRole(Usuario::ROL_SUPER_ADMINISTRADOR);

    $this->actingAs($cf3j_otroAdmin)->patch(route('usuarios.estado', $this->admin))
        ->assertSessionHas('inertia.flash_data.error', Usuario::ERROR_SUPER_ADMINISTRADOR_PROTEGIDO);
    $this->actingAs($cf3j_otroAdmin)->patch(route('empleados.estado', $this->admin->empleado))
        ->assertSessionHas('inertia.flash_data.error', Usuario::ERROR_SUPER_ADMINISTRADOR_PROTEGIDO);

    expect($this->admin->refresh()->estado)->toBeTrue()
        ->and($this->admin->empleado->refresh()->estado)->toBeTrue();

    // Si quedó inactivo desde la base de datos, sí se puede volver a activar
    $this->admin->update(['estado' => false]);
    $this->actingAs($cf3j_otroAdmin)->patch(route('usuarios.estado', $this->admin));
    expect($this->admin->refresh()->estado)->toBeTrue();
});

test('los listados y las fichas marcan como protegidos los datos del súper administrador', function () {
    $cf3j_contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($this->admin)->get(route('usuarios.show', $this->admin))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('protegido', true));
    $this->actingAs($this->admin)->get(route('usuarios.show', $cf3j_contador))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('protegido', false));
    $this->actingAs($this->admin)->get(route('empleados.show', $this->admin->empleado))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('protegido', true));
    $this->actingAs($this->admin)->get(route('usuarios.index', ['buscar' => $this->admin->email]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('usuarios.data.0.protegido', true));
    $this->actingAs($this->admin)->get(route('empleados.index', ['buscar' => $this->admin->empleado->ci]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('empleados.data.0.protegido', true));
});

test('restablecer la contraseña exige escribirla dos veces', function () {
    $cf3j_contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($this->admin)
        ->patch(route('usuarios.password', $cf3j_contador), ['password' => 'nueva2026', 'password_confirmation' => 'otra2026'])
        ->assertSessionHasErrors('password');

    $this->actingAs($this->admin)
        ->patch(route('usuarios.password', $cf3j_contador), ['password' => 'nueva2026', 'password_confirmation' => 'nueva2026'])
        ->assertSessionHasNoErrors();

    expect(Hash::check('nueva2026', $cf3j_contador->refresh()->password_hash))->toBeTrue();
});

test('el contador no tiene acceso al módulo de usuarios', function () {
    $cf3j_contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($cf3j_contador)->get(route('usuarios.index'))->assertForbidden();
    $this->actingAs($cf3j_contador)->post(route('usuarios.store'), datosUsuario($this->empleado))->assertForbidden();
});

// Usuario con un rol que administra usuarios sin ser súper administrador
function administradorDeUsuarios(): Usuario
{
    $cf3j_rol = Role::create(['name' => 'RECURSOS HUMANOS']);
    $cf3j_rol->syncPermissions(['usuarios.ver', 'usuarios.crear', 'usuarios.editar', 'usuarios.desactivar',
        'usuarios.asignar_roles', 'usuarios.restablecer_password']);

    return Usuario::factory()->create()->assignRole($cf3j_rol);
}

test('quien no es súper administrador solo asigna roles con permisos que él tiene', function () {
    $cf3j_rrhh = administradorDeUsuarios();

    foreach ([Usuario::ROL_SUPER_ADMINISTRADOR, Usuario::ROL_CONTADOR] as $cf3j_rol) {
        $this->actingAs($cf3j_rrhh)
            ->post(route('usuarios.store'), datosUsuario($this->empleado, ['rol' => $cf3j_rol]))
            ->assertSessionHasErrors('rol');
    }
    expect(Usuario::where('email', 'nuevo@campoferial3dejulio.com')->exists())->toBeFalse();

    // Su propio rol sí lo puede asignar, y el formulario solo ofrece ese
    $this->actingAs($cf3j_rrhh)
        ->post(route('usuarios.store'), datosUsuario($this->empleado, ['rol' => 'RECURSOS HUMANOS']))
        ->assertSessionHasNoErrors();
    $this->actingAs($cf3j_rrhh)->get(route('usuarios.create'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('roles', ['RECURSOS HUMANOS']));
});

test('quien no es súper administrador no modifica a usuarios con más permisos que él', function () {
    $cf3j_rrhh = administradorDeUsuarios();
    $cf3j_contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($cf3j_rrhh)
        ->patch(route('usuarios.password', $this->admin), ['password' => 'robada2026', 'password_confirmation' => 'robada2026'])
        ->assertSessionHas('inertia.flash_data.error');
    $this->actingAs($cf3j_rrhh)->patch(route('usuarios.estado', $cf3j_contador));
    $this->actingAs($cf3j_rrhh)->put(route('usuarios.update', $cf3j_contador), ['email' => 'otro@campoferial3dejulio.com']);
    $this->actingAs($cf3j_rrhh)->get(route('usuarios.edit', $this->admin))->assertRedirect(route('usuarios.index'));

    expect(Hash::check('robada2026', $this->admin->refresh()->password_hash))->toBeFalse()
        ->and($cf3j_contador->refresh()->estado)->toBeTrue()
        ->and($cf3j_contador->email)->toBe('contador@campoferial3dejulio.com');

    // El listado marca a quién puede administrar
    $this->actingAs($cf3j_rrhh)->get(route('usuarios.index'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->where('usuarios.data', fn ($cf3j_filas) => collect($cf3j_filas)->every(
                fn ($cf3j_fila) => $cf3j_fila['administrable'] === ($cf3j_fila['email'] === $cf3j_rrhh->email))));
});

test('restablecer la contraseña cierra las sesiones abiertas de ese usuario', function () {
    config(['session.driver' => 'database']);
    $cf3j_contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    foreach (['sesion-contador' => $cf3j_contador->id, 'sesion-admin' => $this->admin->id] as $cf3j_idUsuario => $cf3j_usuarioId) {
        DB::table('sessions')->insert(['id' => $cf3j_idUsuario, 'user_id' => $cf3j_usuarioId, 'payload' => '', 'last_activity' => time()]);
    }

    $this->actingAs($this->admin)
        ->patch(route('usuarios.password', $cf3j_contador), ['password' => 'nueva2026', 'password_confirmation' => 'nueva2026'])
        ->assertSessionHasNoErrors();

    expect(DB::table('sessions')->pluck('id')->all())->not->toContain('sesion-contador')->toContain('sesion-admin');
});

test('la ficha del usuario muestra su cuenta, su empleado y los permisos de su rol', function () {
    $cf3j_contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($this->admin)->get(route('usuarios.show', $cf3j_contador))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->component('usuarios/Show')
            ->where('usuario.email', 'contador@campoferial3dejulio.com')
            ->where('usuario.rol', Usuario::ROL_CONTADOR)
            ->where('usuario.esSuperAdministrador', false)
            ->where('usuario.empleado.id', $cf3j_contador->empleado_id)
            ->has('usuario.permisos', 47)
            ->where('administrable', true));

    $this->actingAs($this->admin)->get(route('usuarios.show', $this->admin))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->where('usuario.esSuperAdministrador', true)
            ->has('usuario.permisos', 0));
});

test('la ficha del usuario se ve con usuarios.ver y sin él responde 403', function () {
    $cf3j_rrhh = administradorDeUsuarios();
    $cf3j_contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($cf3j_rrhh)->get(route('usuarios.show', $this->admin))
        ->assertOk()
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('administrable', false));

    $this->actingAs($cf3j_contador)->get(route('usuarios.show', $this->admin))->assertForbidden();
});
