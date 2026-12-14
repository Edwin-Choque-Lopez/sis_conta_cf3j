<?php

// Inicio de sesión: solo entran usuarios activos cuyo empleado también está activo

use App\Models\Usuario;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class]);
    $this->contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
});

// Intenta iniciar sesión como el contador
function loginContador($test)
{
    return $test->from('/login')->post('/login', ['email' => 'contador@campoferial3dejulio.com', 'password' => 'contador123']);
}

test('un usuario y empleado activos inician sesión y ven su nombre y cargo', function () {
    loginContador($this)->assertRedirect('/dashboard');

    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('auth.user.nombre', 'Contador General')
        ->where('auth.user.cargo', 'Contador General')
        ->where('auth.user.roles', [Usuario::ROL_CONTADOR]));
});

test('la contraseña se guarda cifrada en password_hash', function () {
    expect($this->contador->getAttributes()['password_hash'])->not->toBe('contador123')
        ->and(password_verify('contador123', $this->contador->password_hash))->toBeTrue();
});

test('un usuario desactivado no puede iniciar sesión', function () {
    $this->contador->update(['estado' => false]);

    loginContador($this)->assertRedirect('/login')->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('un usuario cuyo empleado está desactivado no puede iniciar sesión', function () {
    $this->contador->empleado->update(['estado' => false]);

    loginContador($this)->assertRedirect('/login')->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('el mensaje de error es el mismo para clave incorrecta y cuenta inactiva', function () {
    $mensaje = ['email' => 'Las credenciales no coinciden con nuestros registros.'];

    $this->from('/login')
        ->post('/login', ['email' => 'contador@campoferial3dejulio.com', 'password' => 'mala1234'])
        ->assertSessionHasErrors($mensaje);

    $this->contador->update(['estado' => false]);
    loginContador($this)->assertSessionHasErrors($mensaje);
});

test('si se desactiva al empleado con la sesión abierta, se cierra en la siguiente petición', function () {
    $this->actingAs($this->contador)->get('/dashboard')->assertOk();

    $this->contador->empleado->update(['estado' => false]);

    $this->get('/dashboard')->assertRedirect(route('login'));
    $this->assertGuest();
});

test('el correo se acepta con mayúsculas y espacios', function () {
    $this->post('/login', ['email' => ' Contador@CampoFerial3deJulio.com ', 'password' => 'contador123'])
        ->assertRedirect('/dashboard');
});

test('se bloquea tras 5 intentos fallidos con un correo, sin bloquear a los demás usuarios', function () {
    foreach (range(1, 5) as $intento) {
        $this->post('/login', ['email' => 'contador@campoferial3dejulio.com', 'password' => 'incorrecta'])
            ->assertSessionHasErrors('email');
    }

    $this->post('/login', ['email' => 'contador@campoferial3dejulio.com', 'password' => 'incorrecta'])->assertTooManyRequests();
    $this->post('/login', ['email' => 'admin@campoferial3dejulio.com', 'password' => 'admin123'])->assertRedirect('/dashboard');
});
