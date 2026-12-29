<?php

// Avisos y datos repetidos (Auditoría 3): nombres que ya salen en comprobantes, cheques repetidos y personas en Personal y Entidades a la vez

use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Entidad;
use App\Models\Gestion;
use App\Models\Personal;
use App\Models\Usuario;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class]);
    $this->admin = Usuario::where('email', 'admin@campoferial3dejulio.com')->first();
    $this->empresa = Entidad::create(['tipo_entidad' => 'EMPRESA', 'tipo_documento' => 'NIT', 'nit_ci' => '298745016', 'razon_social' => 'FERRETERÍA EL CONSTRUCTOR SRL', 'estado' => true]);
    $this->cajero = Personal::create(['ci' => '6012457', 'nombres' => 'Luis Fernando', 'apellidos' => 'Gutiérrez Vargas', 'cargo' => 'Cajero', 'estado' => true]);

    $cf3j_activo = Cuenta::create(['codigo_cuenta' => '1', 'nombre_cuenta' => 'ACTIVO', 'nivel' => 1, 'acepta_movimiento' => false, 'estado' => true]);
    $this->caja = Cuenta::create(['codigo_cuenta' => '101', 'nombre_cuenta' => 'CAJA', 'nivel' => 2, 'cuenta_padre_id' => $cf3j_activo->id, 'acepta_movimiento' => true, 'estado' => true]);
    $this->banco = Cuenta::create(['codigo_cuenta' => '102', 'nombre_cuenta' => 'BANCO', 'nivel' => 2, 'cuenta_padre_id' => $cf3j_activo->id, 'acepta_movimiento' => true, 'estado' => true]);

    $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
    $this->actingAs($this->admin);
});

// Datos de un egreso con cheque para la empresa
function datosEgreso($cf3j_prueba, array $cf3j_cambios = []): array
{
    return [...[
        'tipo_comprobante' => 'EGRESO',
        'fecha' => '2027-03-10',
        'moneda' => 'BOB',
        'tipo_documento' => 'CHEQUE',
        'numero_documento' => '12345',
        'glosa_general' => 'Compra de materiales eléctricos',
        'destinatario_tipo' => 'entidad',
        'entidad_id' => $cf3j_prueba->empresa->id,
        'detalles' => [
            ['cuenta_id' => $cf3j_prueba->caja->id, 'debe' => '10', 'haber' => ''],
            ['cuenta_id' => $cf3j_prueba->banco->id, 'debe' => '', 'haber' => '10'],
        ],
    ], ...$cf3j_cambios];
}

// Registra el egreso y lo devuelve
function registrarEgreso($cf3j_prueba, array $cf3j_cambios = []): Comprobante
{
    $cf3j_prueba->post(route('comprobantes.store'), datosEgreso($cf3j_prueba, $cf3j_cambios))->assertSessionHasNoErrors();

    return Comprobante::latest('id')->first();
}

test('renombrar una entidad usada avisa en cuántos comprobantes se verá y guarda solo si se confirma', function () {
    registrarEgreso($this);
    registrarEgreso($this, ['fecha' => '2026-12-20', 'numero_documento' => '777']);
    Gestion::delAnio(2026)->cerrar('MANUAL', $this->admin->id);
    $cf3j_datos = ['tipo_entidad' => 'EMPRESA', 'nit_ci' => '298745016', 'razon_social' => 'Constructor Oruro SRL'];

    $this->put(route('entidades.update', $this->empresa), $cf3j_datos)
        ->assertSessionHasErrors(['confirmacion' => 'El nombre nuevo se verá en 2 comprobantes ya registrados, 1 de una gestión cerrada. Los escaneados firmados conservan el nombre anterior.']);
    expect($this->empresa->fresh()->razon_social)->toBe('FERRETERÍA EL CONSTRUCTOR SRL');

    $this->put(route('entidades.update', $this->empresa), [...$cf3j_datos, 'confirmado' => true])->assertSessionHasNoErrors();
    expect($this->empresa->fresh()->razon_social)->toBe('CONSTRUCTOR ORURO SRL');
});

test('sin comprobantes, o si el nombre no cambia, se guarda sin aviso', function () {
    $this->put(route('entidades.update', $this->empresa), ['tipo_entidad' => 'EMPRESA', 'nit_ci' => '298745016', 'razon_social' => 'Otro nombre SRL'])->assertSessionHasNoErrors();

    registrarEgreso($this);
    $this->put(route('entidades.update', $this->empresa), ['tipo_entidad' => 'EMPRESA', 'nit_ci' => '298745017', 'razon_social' => 'Otro nombre SRL'])->assertSessionHasNoErrors();
    expect($this->empresa->fresh()->nit_ci)->toBe('298745017');
});

test('renombrar al personal o una cuenta con comprobantes también avisa', function () {
    registrarEgreso($this, ['destinatario_tipo' => 'personal', 'entidad_id' => null, 'personal_id' => $this->cajero->id]);
    $cf3j_personal = ['ci' => '6012457', 'nombres' => 'Luis', 'apellidos' => 'Gutiérrez Vargas', 'cargo' => 'Cajero'];

    $this->put(route('personal.update', $this->cajero), $cf3j_personal)->assertSessionHasErrors('confirmacion');
    $this->put(route('personal.update', $this->cajero), [...$cf3j_personal, 'confirmado' => true])->assertSessionHasNoErrors();
    $this->put(route('personal.update', $this->cajero), [...$cf3j_personal, 'cargo' => 'Cajero Principal'])->assertSessionHasNoErrors();

    $this->put(route('plan_cuentas.update', $this->caja), ['nombre_cuenta' => 'Caja general'])
        ->assertSessionHasErrors(['confirmacion' => 'El nombre nuevo se verá en 1 comprobante ya registrado. Los escaneados firmados conservan el nombre anterior.']);
    $this->put(route('plan_cuentas.update', $this->caja), ['nombre_cuenta' => 'Caja general', 'confirmado' => true])->assertSessionHasNoErrors();

    expect($this->cajero->fresh()->nombres)->toBe('Luis')->and($this->caja->fresh()->nombre_cuenta)->toBe('CAJA GENERAL');
});

test('un cheque repetido en otro egreso vigente avisa y se puede continuar', function () {
    registrarEgreso($this);

    // 00012345 es el mismo cheque que 12345
    $this->post(route('comprobantes.store'), datosEgreso($this, ['numero_documento' => '00012345']))
        ->assertSessionHasErrors(['confirmacion' => 'El cheque 00012345 ya está en el egreso 2-030001 (10/03/2027). Continúe solo si es otro cheque (por ejemplo, de otro banco).']);
    expect(Comprobante::count())->toBe(1);

    registrarEgreso($this, ['confirmado' => true]);
    expect(Comprobante::count())->toBe(2);
});

test('el cheque no avisa en ingresos, en recibos, si el otro egreso está anulado ni si al editar no cambia', function () {
    $cf3j_egreso = registrarEgreso($this);
    registrarEgreso($this, ['tipo_comprobante' => 'INGRESO']);
    registrarEgreso($this, ['tipo_documento' => 'RECIBO']);
    $cf3j_otro = registrarEgreso($this, ['confirmado' => true]);

    // Editar sin tocar el número no vuelve a preguntar; cambiarlo por uno repetido sí
    $this->put(route('comprobantes.update', $cf3j_otro), datosEgreso($this))->assertSessionHasNoErrors();
    $this->put(route('comprobantes.update', $cf3j_otro), datosEgreso($this, ['numero_documento' => '888']))->assertSessionHasNoErrors();
    $this->put(route('comprobantes.update', $cf3j_otro), datosEgreso($this))->assertSessionHasErrors('confirmacion');

    $this->patch(route('comprobantes.anular', $cf3j_egreso), ['motivo' => 'Cheque anulado por el banco'])->assertSessionHasNoErrors();
    registrarEgreso($this);
});

test('una persona activa en Personal no se registra como entidad, ni al revés', function () {
    $cf3j_persona = ['tipo_entidad' => 'PERSONA', 'nit_ci' => '6012457', 'razon_social' => 'Luis Fernando Gutiérrez'];
    $this->post(route('entidades.store'), $cf3j_persona)
        ->assertSessionHasErrors(['nit_ci' => 'Este CI ya está en Personal (Luis Fernando Gutiérrez Vargas): elíjalo como «Personal» al registrar el comprobante.']);

    // Si dejó la empresa (desactivado), sí se registra como entidad, y entonces no se reactiva en Personal
    $this->cajero->update(['estado' => false]);
    $this->post(route('entidades.store'), $cf3j_persona)->assertSessionHasNoErrors();
    $this->patch(route('personal.estado', $this->cajero));
    expect($this->cajero->fresh()->estado)->toBeFalse();

    // Al revés: el CI de una entidad activa tampoco entra en Personal
    Entidad::create(['tipo_entidad' => 'PERSONA', 'tipo_documento' => 'CI', 'nit_ci' => '5214789', 'razon_social' => 'SILVIA QUISPE', 'estado' => true]);
    $this->post(route('personal.store'), ['ci' => '5214789', 'nombres' => 'Silvia', 'apellidos' => 'Quispe', 'cargo' => 'Cajera'])->assertSessionHasErrors('ci');
});

test('una entidad desactivada no se activa si la persona está activa en Personal', function () {
    $cf3j_entidad = Entidad::create(['tipo_entidad' => 'PERSONA', 'tipo_documento' => 'CI', 'nit_ci' => '6012457', 'razon_social' => 'LUIS GUTIÉRREZ', 'estado' => false]);

    $this->patch(route('entidades.estado', $cf3j_entidad));
    expect($cf3j_entidad->fresh()->estado)->toBeFalse();
});

test('los repetidos que ya existían se listan y se pueden seguir editando', function () {
    $this->artisan('personas:repetidas')->expectsOutputToContain('Ninguna persona está repetida')->assertSuccessful();

    $cf3j_entidad = Entidad::create(['tipo_entidad' => 'PERSONA', 'tipo_documento' => 'CI', 'nit_ci' => '6012457', 'razon_social' => 'LUIS GUTIÉRREZ', 'estado' => true]);
    $this->artisan('personas:repetidas')->expectsOutputToContain('6012457')->assertSuccessful();

    $this->put(route('entidades.update', $cf3j_entidad), ['tipo_entidad' => 'PERSONA', 'nit_ci' => '6012457', 'razon_social' => 'Luis F Gutiérrez'])->assertSessionHasNoErrors();
    $this->put(route('personal.update', $this->cajero), ['ci' => '6012457', 'nombres' => 'Luis', 'apellidos' => 'Gutiérrez', 'cargo' => 'Cajero'])->assertSessionHasNoErrors();
});

test('un comprobante con líneas no se borra de la base de datos y el historial no repite el año', function () {
    $cf3j_egreso = registrarEgreso($this);

    expect(fn () => DB::table('comprobantes')->where('id', $cf3j_egreso->id)->delete())->toThrow(QueryException::class)
        ->and(Schema::hasColumn('comprobantes_escaneados_historial', 'gestion'))->toBeFalse();
});

test('una entidad de tipo Otro con CI tampoco repite a una persona activa en Personal', function () {
    $cf3j_otro = ['tipo_entidad' => 'OTRO', 'tipo_documento' => 'CI', 'nit_ci' => '6012457', 'razon_social' => 'Junta vecinal'];
    $this->post(route('entidades.store'), $cf3j_otro)->assertSessionHasErrors('nit_ci');
    expect(Entidad::where('nit_ci', '6012457')->exists())->toBeFalse();

    // Con otro CI se registra, pero al editarla no puede pasar al de Personal
    $this->post(route('entidades.store'), [...$cf3j_otro, 'nit_ci' => '5214789'])->assertSessionHasNoErrors();
    $cf3j_entidad = Entidad::where('nit_ci', '5214789')->sole();
    $this->put(route('entidades.update', $cf3j_entidad), $cf3j_otro)->assertSessionHasErrors('nit_ci');

    // Al revés, Personal no acepta el CI de esa entidad activa
    $this->post(route('personal.store'), ['ci' => '5214789', 'nombres' => 'Silvia', 'apellidos' => 'Quispe', 'cargo' => 'Cajera'])->assertSessionHasErrors('ci');

    // Tampoco se activa una repetida, y el comando la lista
    $cf3j_entidad->update(['nit_ci' => '6012457', 'estado' => false]);
    $this->patch(route('entidades.estado', $cf3j_entidad));
    expect($cf3j_entidad->fresh()->estado)->toBeFalse();
    $this->artisan('personas:repetidas')->expectsOutputToContain('6012457')->assertSuccessful();
});

test('el mismo CI de extranjero no está activo a la vez en Personal y en Entidades', function () {
    $this->cajero->update(['ci' => 'E-6012457']);
    $cf3j_persona = ['tipo_entidad' => 'PERSONA', 'razon_social' => 'Luis Fernando Gutiérrez'];

    $this->post(route('entidades.store'), [...$cf3j_persona, 'nit_ci' => 'e6012457'])->assertSessionHasErrors('nit_ci');
    // Sin E- es otro documento
    $this->post(route('entidades.store'), [...$cf3j_persona, 'nit_ci' => '6012457'])->assertSessionHasNoErrors();
});
