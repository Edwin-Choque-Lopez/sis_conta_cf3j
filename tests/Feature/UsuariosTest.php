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

// Datos válidos de un usuario nuevo para $empleado
function datosUsuario(Empleado $empleado, array $cambios = []): array
{
    return [...[
        'empleado_id' => $empleado->id,
        'email' => 'nuevo@campoferial3dejulio.com',
        'password' => 'clave2026',
        'password_confirmation' => 'clave2026',
        'rol' => Usuario::ROL_CONTADOR,
    ], ...$cambios];
}

test('se crea el usuario de un empleado con un rol y puede iniciar sesión', function () {
    $this->actingAs($this->admin)
        ->post(route('usuarios.store'), datosUsuario($this->empleado, ['email' => ' Nuevo@CampoFerial3deJulio.com ']))
        ->assertRedirect(route('usuarios.index'));

    $usuario = Usuario::where('email', 'nuevo@campoferial3dejulio.com')->first();
    expect($usuario->empleado_id)->toBe($this->empleado->id)
        ->and($usuario->getRoleNames()->all())->toBe([Usuario::ROL_CONTADOR])
        ->and(Hash::check('clave2026', $usuario->password_hash))->toBeTrue();

    auth()->logout();
    $this->post('/login', ['email' => 'nuevo@campoferial3dejulio.com', 'password' => 'clave2026'])->assertRedirect('/dashboard');
});

test('las contraseñas deben coincidir y tener letras y números', function (array $cambios) {
    $this->actingAs($this->admin)
        ->post(route('usuarios.store'), datosUsuario($this->empleado, $cambios))
        ->assertSessionHasErrors('password');
})->with([
    'no coinciden' => [['password_confirmation' => 'otraclave1']],
    'muy corta' => [['password' => 'ab12', 'password_confirmation' => 'ab12']],
    'sin números' => [['password' => 'soloLetras', 'password_confirmation' => 'soloLetras']],
]);

test('un empleado no puede tener dos usuarios ni usarse uno inactivo', function () {
    $conUsuario = Usuario::where('email', 'contador@campoferial3dejulio.com')->first()->empleado;
    $inactivo = Empleado::factory()->inactivo()->create();

    $this->actingAs($this->admin)->post(route('usuarios.store'), datosUsuario($conUsuario))->assertSessionHasErrors('empleado_id');
    $this->actingAs($this->admin)->post(route('usuarios.store'), datosUsuario($inactivo))->assertSessionHasErrors('empleado_id');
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
        ->assertInertia(fn (Assert $page) => $page
            ->component('usuarios/Create')
            ->has('empleados', 1)
            ->where('empleados.0.id', $this->empleado->id)
            ->where('empleadoId', $this->empleado->id));
});

test('editar cambia el correo y el único rol', function () {
    Role::create(['name' => 'AUXILIAR CONTABLE'])->syncPermissions(['plan_cuentas.ver']);
    $usuario = Usuario::factory()->create(['empleado_id' => $this->empleado->id]);
    $usuario->assignRole(Usuario::ROL_CONTADOR);

    $this->actingAs($this->admin)
        ->put(route('usuarios.update', $usuario), ['email' => 'cambiado@campoferial3dejulio.com', 'rol' => 'AUXILIAR CONTABLE'])
        ->assertRedirect(route('usuarios.index'));

    $usuario->refresh();
    expect($usuario->email)->toBe('cambiado@campoferial3dejulio.com')
        ->and($usuario->getRoleNames()->all())->toBe(['AUXILIAR CONTABLE']);
});

test('el rol SUPER ADMINISTRADOR es único: el súper administrador no lo asigna al crear ni al editar', function () {
    $this->actingAs($this->admin)
        ->post(route('usuarios.store'), datosUsuario($this->empleado, ['rol' => Usuario::ROL_SUPER_ADMINISTRADOR]))
        ->assertSessionHasErrors(['rol' => Usuario::ERROR_ROL_UNICO]);
    expect(Usuario::where('email', 'nuevo@campoferial3dejulio.com')->exists())->toBeFalse();

    $contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    $this->actingAs($this->admin)
        ->put(route('usuarios.update', $contador), ['email' => $contador->email, 'rol' => Usuario::ROL_SUPER_ADMINISTRADOR])
        ->assertSessionHasErrors(['rol' => Usuario::ERROR_ROL_UNICO]);
    expect($contador->refresh()->getRoleNames()->all())->toBe([Usuario::ROL_CONTADOR]);

    // Los formularios no ofrecen el rol
    $this->actingAs($this->admin)->get(route('usuarios.create'))
        ->assertInertia(fn (Assert $page) => $page->where('roles', [Usuario::ROL_CONTADOR]));
    $this->actingAs($this->admin)->get(route('usuarios.edit', $contador))
        ->assertInertia(fn (Assert $page) => $page->where('roles', [Usuario::ROL_CONTADOR]));

    expect(Usuario::role(Usuario::ROL_SUPER_ADMINISTRADOR)->count())->toBe(1);
});

test('un súper administrador duplicado de antes se corrige quitándole el rol', function () {
    // Datos creados antes de la regla: dos cuentas con el rol
    $duplicado = Usuario::factory()->create()->assignRole(Usuario::ROL_SUPER_ADMINISTRADOR);

    $this->actingAs($this->admin)
        ->put(route('usuarios.update', $duplicado), ['email' => $duplicado->email, 'rol' => Usuario::ROL_CONTADOR])
        ->assertSessionHasNoErrors();

    expect($duplicado->refresh()->getRoleNames()->all())->toBe([Usuario::ROL_CONTADOR])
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

test('no se puede desactivar al último super administrador activo', function () {
    // Duplicado creado antes de que el rol fuera único (la aplicación ya no lo permite)
    $otroAdmin = Usuario::factory()->create()->assignRole(Usuario::ROL_SUPER_ADMINISTRADOR);

    // Con dos súper administradores, uno puede desactivar al otro
    $this->actingAs($otroAdmin)->patch(route('usuarios.estado', $this->admin));
    expect($this->admin->refresh()->estado)->toBeFalse();

    // Reactivado el primero, se desactiva al segundo; ahora el primero es el único
    $this->admin->update(['estado' => true]);
    $this->actingAs($this->admin)->patch(route('usuarios.estado', $otroAdmin));
    expect($otroAdmin->refresh()->estado)->toBeFalse()
        ->and($this->admin->esUltimoSuperAdministrador())->toBeTrue();
});

test('restablecer la contraseña exige escribirla dos veces', function () {
    $contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($this->admin)
        ->patch(route('usuarios.password', $contador), ['password' => 'nueva2026', 'password_confirmation' => 'otra2026'])
        ->assertSessionHasErrors('password');

    $this->actingAs($this->admin)
        ->patch(route('usuarios.password', $contador), ['password' => 'nueva2026', 'password_confirmation' => 'nueva2026'])
        ->assertSessionHasNoErrors();

    expect(Hash::check('nueva2026', $contador->refresh()->password_hash))->toBeTrue();
});

test('el contador no tiene acceso al módulo de usuarios', function () {
    $contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($contador)->get(route('usuarios.index'))->assertForbidden();
    $this->actingAs($contador)->post(route('usuarios.store'), datosUsuario($this->empleado))->assertForbidden();
});

// Usuario con un rol que administra usuarios sin ser súper administrador
function administradorDeUsuarios(): Usuario
{
    $rol = Role::create(['name' => 'RECURSOS HUMANOS']);
    $rol->syncPermissions(['usuarios.ver', 'usuarios.crear', 'usuarios.editar', 'usuarios.desactivar',
        'usuarios.asignar_roles', 'usuarios.restablecer_password']);

    return Usuario::factory()->create()->assignRole($rol);
}

test('quien no es súper administrador solo asigna roles con permisos que él tiene', function () {
    $rrhh = administradorDeUsuarios();

    foreach ([Usuario::ROL_SUPER_ADMINISTRADOR, Usuario::ROL_CONTADOR] as $rol) {
        $this->actingAs($rrhh)
            ->post(route('usuarios.store'), datosUsuario($this->empleado, ['rol' => $rol]))
            ->assertSessionHasErrors('rol');
    }
    expect(Usuario::where('email', 'nuevo@campoferial3dejulio.com')->exists())->toBeFalse();

    // Su propio rol sí lo puede asignar, y el formulario solo ofrece ese
    $this->actingAs($rrhh)
        ->post(route('usuarios.store'), datosUsuario($this->empleado, ['rol' => 'RECURSOS HUMANOS']))
        ->assertSessionHasNoErrors();
    $this->actingAs($rrhh)->get(route('usuarios.create'))
        ->assertInertia(fn (Assert $page) => $page->where('roles', ['RECURSOS HUMANOS']));
});

test('quien no es súper administrador no modifica a usuarios con más permisos que él', function () {
    $rrhh = administradorDeUsuarios();
    $contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->actingAs($rrhh)
        ->patch(route('usuarios.password', $this->admin), ['password' => 'robada2026', 'password_confirmation' => 'robada2026'])
        ->assertSessionHas('inertia.flash_data.error');
    $this->actingAs($rrhh)->patch(route('usuarios.estado', $contador));
    $this->actingAs($rrhh)->put(route('usuarios.update', $contador), ['email' => 'otro@campoferial3dejulio.com']);
    $this->actingAs($rrhh)->get(route('usuarios.edit', $this->admin))->assertRedirect(route('usuarios.index'));

    expect(Hash::check('robada2026', $this->admin->refresh()->password_hash))->toBeFalse()
        ->and($contador->refresh()->estado)->toBeTrue()
        ->and($contador->email)->toBe('contador@campoferial3dejulio.com');

    // El listado marca a quién puede administrar
    $this->actingAs($rrhh)->get(route('usuarios.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('usuarios.data', fn ($filas) => collect($filas)->every(
                fn ($fila) => $fila['administrable'] === ($fila['email'] === $rrhh->email))));
});

test('restablecer la contraseña cierra las sesiones abiertas de ese usuario', function () {
    config(['session.driver' => 'database']);
    $contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    foreach (['sesion-contador' => $contador->id, 'sesion-admin' => $this->admin->id] as $id => $usuarioId) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $usuarioId, 'payload' => '', 'last_activity' => time()]);
    }

    $this->actingAs($this->admin)
        ->patch(route('usuarios.password', $contador), ['password' => 'nueva2026', 'password_confirmation' => 'nueva2026'])
        ->assertSessionHasNoErrors();

    expect(DB::table('sessions')->pluck('id')->all())->not->toContain('sesion-contador')->toContain('sesion-admin');
});
