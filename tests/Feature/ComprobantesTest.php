<?php

// Comprobantes: partida doble en centavos, numeración por tipo y mes, fechas de la gestión, edición, anulación y PDF

use App\Http\Controllers\ComprobanteController;
use App\Models\Comprobante;
use App\Models\ComprobanteEscaneado;
use App\Models\ComprobanteEscaneadoHistorial;
use App\Models\Cuenta;
use App\Models\Entidad;
use App\Models\Gestion;
use App\Models\Personal;
use App\Models\Usuario;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class]);
    $this->admin = Usuario::where('email', 'admin@campoferial3dejulio.com')->first();
    $this->contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    // Plan mínimo: ACTIVO (agrupadora) con dos cuentas de movimiento y una desactivada
    $cf3j_activo = Cuenta::create(['codigo_cuenta' => '1', 'nombre_cuenta' => 'ACTIVO', 'nivel' => 1, 'acepta_movimiento' => false, 'estado' => true]);
    $this->caja = Cuenta::create(['codigo_cuenta' => '101', 'nombre_cuenta' => 'CAJA', 'descripcion_uso' => 'Efectivo', 'nivel' => 2, 'cuenta_padre_id' => $cf3j_activo->id, 'acepta_movimiento' => true, 'estado' => true]);
    $this->banco = Cuenta::create(['codigo_cuenta' => '102', 'nombre_cuenta' => 'BANCO', 'nivel' => 2, 'cuenta_padre_id' => $cf3j_activo->id, 'acepta_movimiento' => true, 'estado' => true]);
    $this->cerrada = Cuenta::create(['codigo_cuenta' => '103', 'nombre_cuenta' => 'CERRADA', 'nivel' => 2, 'cuenta_padre_id' => $cf3j_activo->id, 'acepta_movimiento' => true, 'estado' => false]);
    $this->agrupadora = $cf3j_activo;

    $this->entidad = Entidad::factory()->create();
    $this->personal = Personal::factory()->create();

    $this->travelTo(Carbon::parse('2026-07-10 10:00:00'));
});

// Datos válidos de un comprobante cuadrado (100.10 al debe y al haber)
function datosComprobante($cf3j_prueba, array $cf3j_cambios = []): array
{
    return [...[
        'tipo_comprobante' => 'INGRESO',
        'fecha' => '2026-07-10',
        'moneda' => 'BOB',
        'tipo_documento' => 'CHEQUE',
        'numero_documento' => '',
        'glosa_general' => 'Cobro de alquiler de stands',
        'destinatario_tipo' => 'entidad',
        'entidad_id' => $cf3j_prueba->entidad->id,
        'personal_id' => null,
        'detalles' => [
            ['cuenta_id' => $cf3j_prueba->caja->id, 'glosa_linea' => 'Efectivo recibido', 'debe' => '100.10', 'haber' => ''],
            ['cuenta_id' => $cf3j_prueba->banco->id, 'glosa_linea' => '', 'debe' => '', 'haber' => '100.1'],
        ],
    ], ...$cf3j_cambios];
}

// Registra un comprobante como administrador y lo devuelve
function registrarComprobante($cf3j_prueba, array $cf3j_cambios = []): Comprobante
{
    $cf3j_prueba->actingAs($cf3j_prueba->admin)
        ->post(route('comprobantes.store'), datosComprobante($cf3j_prueba, $cf3j_cambios))
        ->assertSessionHasNoErrors();

    return Comprobante::latest('id')->first();
}

test('registra un comprobante cuadrado con su usuario, gestión y número 1', function () {
    $this->actingAs($this->contador)
        ->post(route('comprobantes.store'), datosComprobante($this))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('comprobantes.show', [Comprobante::first(), 'imprimir' => 1]));

    $cf3j_comprobante = Comprobante::with('detalles')->first();

    expect($cf3j_comprobante->usuario_id)->toBe($this->contador->id)
        ->and($cf3j_comprobante->gestion)->toBe(2026)
        ->and($cf3j_comprobante->numero_correlativo)->toBe(1)
        ->and($cf3j_comprobante->mes)->toBe(7)
        ->and($cf3j_comprobante->numeroFormateado())->toBe('1-070001')
        ->and($cf3j_comprobante->tipo_cambio)->toBeNull()
        ->and($cf3j_comprobante->estado)->toBe(Comprobante::ESTADO_VIGENTE)
        ->and($cf3j_comprobante->detalles->pluck('debe')->all())->toBe(['100.10', '0.00'])
        ->and($cf3j_comprobante->detalles->pluck('haber')->all())->toBe(['0.00', '100.10'])
        ->and($cf3j_comprobante->detalles->pluck('orden')->all())->toBe([1, 2]);
});

test('los centavos se suman exactos, sin errores de punto flotante', function () {
    // 0.10 + 0.20 en float da 0.30000000000000004; en centavos cuadra con 0.30
    registrarComprobante($this, ['detalles' => [
        ['cuenta_id' => $this->caja->id, 'debe' => '0.10', 'haber' => ''],
        ['cuenta_id' => $this->caja->id, 'debe' => '0.2', 'haber' => ''],
        ['cuenta_id' => $this->banco->id, 'debe' => '', 'haber' => '0.30'],
    ]]);

    expect(Comprobante::first()->totalCentavos())->toBe(30);
});

test('la numeración es por tipo y mes, y se reinicia cada mes y cada gestión', function () {
    expect(registrarComprobante($this)->numero_correlativo)->toBe(1)
        ->and(registrarComprobante($this)->numeroFormateado())->toBe('1-070002')
        ->and(registrarComprobante($this, ['tipo_comprobante' => 'EGRESO'])->numeroFormateado())->toBe('2-070001')
        ->and(registrarComprobante($this, ['tipo_comprobante' => 'TRASPASO'])->numeroFormateado())->toBe('3-070001');

    // Un comprobante de un mes anterior toma el mes de su fecha y empieza en 1
    $cf3j_dejunio = registrarComprobante($this, ['fecha' => '2026-06-15']);
    expect($cf3j_dejunio->mes)->toBe(6)->and($cf3j_dejunio->numeroFormateado())->toBe('1-060001');

    $this->travelTo(Carbon::parse('2026-08-03 09:00:00'));
    expect(registrarComprobante($this, ['fecha' => '2026-08-03'])->numeroFormateado())->toBe('1-080001');

    $this->travelTo(Carbon::parse('2027-07-05 09:00:00'));
    $cf3j_nuevo = registrarComprobante($this, ['fecha' => '2027-07-05']);

    expect($cf3j_nuevo->numeroFormateado())->toBe('1-070001')->and($cf3j_nuevo->gestion)->toBe(2027);
});

test('el correlativo se puede escribir, pero no repetir el de uno vigente del mismo tipo y mes', function () {
    $cf3j_escrito = registrarComprobante($this, ['numero_correlativo' => '0015']);
    expect($cf3j_escrito->numeroFormateado())->toBe('1-070015');

    // Vacío: el siguiente después del más alto del mes
    expect(registrarComprobante($this, ['numero_correlativo' => ''])->numeroFormateado())->toBe('1-070016');

    // Repetido en el mismo tipo y mes, con el otro vigente
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['numero_correlativo' => '15']))
        ->assertSessionHasErrors(['numero_correlativo' => Comprobante::ERROR_NUMERO_OCUPADO]);

    // El mismo número sí vale en otro tipo o en otro mes
    expect(registrarComprobante($this, ['tipo_comprobante' => 'EGRESO', 'numero_correlativo' => '15'])->numeroFormateado())->toBe('2-070015')
        ->and(registrarComprobante($this, ['fecha' => '2026-05-20', 'numero_correlativo' => '15'])->numeroFormateado())->toBe('1-050015');

    // Formato y rango: de 1 a 9999, solo dígitos
    foreach (['0', '0000', '12345', 'A1', '-3', '1.5'] as $cf3j_numero) {
        $this->actingAs($this->admin)
            ->post(route('comprobantes.store'), datosComprobante($this, ['numero_correlativo' => $cf3j_numero]))
            ->assertSessionHasErrors('numero_correlativo');
    }
});

test('sin números libres en el mes, pide escribir uno', function () {
    registrarComprobante($this, ['numero_correlativo' => '9999']);

    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this))
        ->assertSessionHasErrors(['numero_correlativo' => Comprobante::ERROR_SIN_NUMEROS]);

    expect(registrarComprobante($this, ['numero_correlativo' => '1'])->numeroFormateado())->toBe('1-070001');
});

test('no guarda si el debe y el haber no cuadran', function () {
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['detalles' => [
            ['cuenta_id' => $this->caja->id, 'debe' => '100.00', 'haber' => ''],
            ['cuenta_id' => $this->banco->id, 'debe' => '', 'haber' => '99.99'],
        ]]))
        ->assertSessionHasErrors(['detalles' => 'La suma del debe (100.00) no coincide con la del haber (99.99). Diferencia: 0.01.']);

    expect(Comprobante::count())->toBe(0);
});

test('cada línea lleva un solo monto, hay al menos dos líneas y una al debe y otra al haber', function () {
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['detalles' => [
            ['cuenta_id' => $this->caja->id, 'debe' => '10', 'haber' => '10'],
            ['cuenta_id' => $this->banco->id, 'debe' => '', 'haber' => ''],
        ]]))
        ->assertSessionHasErrors(['detalles.0.debe', 'detalles.1.debe']);

    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['detalles' => [
            ['cuenta_id' => $this->caja->id, 'debe' => '10', 'haber' => ''],
        ]]))
        ->assertSessionHasErrors('detalles');

    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['detalles' => [
            ['cuenta_id' => $this->caja->id, 'debe' => '10', 'haber' => ''],
            ['cuenta_id' => $this->banco->id, 'debe' => '10', 'haber' => ''],
        ]]))
        ->assertSessionHasErrors(['detalles' => 'El comprobante necesita al menos una línea al debe y otra al haber.']);

    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['detalles' => [
            ['cuenta_id' => $this->caja->id, 'debe' => '10.555', 'haber' => ''],
            ['cuenta_id' => $this->banco->id, 'debe' => '', 'haber' => '1e3'],
        ]]))
        ->assertSessionHasErrors(['detalles.0.debe', 'detalles.1.haber']);

    expect(Comprobante::count())->toBe(0);
});

test('solo acepta cuentas activas que aceptan movimiento', function () {
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['detalles' => [
            ['cuenta_id' => $this->agrupadora->id, 'debe' => '10', 'haber' => ''],
            ['cuenta_id' => $this->cerrada->id, 'debe' => '', 'haber' => '10'],
        ]]))
        ->assertSessionHasErrors(['detalles.0.cuenta_id', 'detalles.1.cuenta_id']);
});

test('la fecha es de la gestión en curso y hasta dos días después de hoy', function () {
    // De la gestión anterior abierta solo se acepta diciembre (prueba aparte en GestionesTest)
    foreach (['2025-11-30', '2026-07-13', '2026-08-01', '2026-02-30', '10/07/2026'] as $cf3j_fecha) {
        $this->actingAs($this->admin)
            ->post(route('comprobantes.store'), datosComprobante($this, ['fecha' => $cf3j_fecha]))
            ->assertSessionHasErrors('fecha');
    }

    expect(registrarComprobante($this, ['fecha' => '2026-01-01'])->fecha->toDateString())->toBe('2026-01-01')
        ->and(registrarComprobante($this, ['fecha' => '2026-07-12'])->fecha->toDateString())->toBe('2026-07-12');
});

test('el margen de dos días no pasa a la gestión siguiente', function () {
    $this->travelTo(Carbon::parse('2026-12-30 10:00:00'));

    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['fecha' => '2027-01-01']))
        ->assertSessionHasErrors('fecha');

    expect(registrarComprobante($this, ['fecha' => '2026-12-31'])->numeroFormateado())->toBe('1-120001');
});

test('sin tipo de comprobante no se registra', function () {
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['tipo_comprobante' => '']))
        ->assertSessionHasErrors(['tipo_comprobante' => 'Elija el tipo de comprobante.']);

    expect(Comprobante::count())->toBe(0);
});

test('el cheque es opcional en los tres tipos, pero solo admite hasta 8 dígitos', function () {
    foreach (['INGRESO', 'EGRESO', 'TRASPASO'] as $cf3j_tipo) {
        foreach (['123456789', '12A45', 'CH-1', '-123'] as $cf3j_cheque) {
            $this->actingAs($this->admin)
                ->post(route('comprobantes.store'), datosComprobante($this, ['tipo_comprobante' => $cf3j_tipo, 'numero_documento' => $cf3j_cheque]))
                ->assertSessionHasErrors(['numero_documento' => 'El número de cheque solo admite números (hasta 8 dígitos).']);
        }
    }

    $cf3j_cheque = registrarComprobante($this, ['tipo_comprobante' => 'TRASPASO', 'numero_documento' => ' 0012 3456 ']);
    $cf3j_sinNumero = registrarComprobante($this, ['tipo_comprobante' => 'EGRESO', 'numero_documento' => '']);

    expect($cf3j_cheque->numero_documento)->toBe('00123456')
        ->and($cf3j_cheque->tipo_documento)->toBe('CHEQUE')
        ->and($cf3j_sinNumero->numero_documento)->toBeNull()
        ->and($cf3j_sinNumero->tipo_documento)->toBeNull();
});

test('recibo y banco admiten letras, números y guiones, hasta 15', function () {
    $cf3j_recibo = registrarComprobante($this, ['tipo_documento' => 'RECIBO', 'numero_documento' => ' rec-00 15 ']);
    $cf3j_banco = registrarComprobante($this, ['tipo_comprobante' => 'EGRESO', 'tipo_documento' => 'BANCO', 'numero_documento' => 'TR-99887766554']);

    expect($cf3j_recibo->numero_documento)->toBe('REC-0015')
        ->and($cf3j_recibo->tipo_documento)->toBe('RECIBO')
        ->and($cf3j_banco->tipo_documento)->toBe('BANCO')
        ->and(Comprobante::etiquetaDocumento('RECIBO'))->toBe('N° de recibo')
        ->and(Comprobante::etiquetaDocumento('BANCO'))->toBe('N° de banco')
        ->and(Comprobante::etiquetaDocumento('CHEQUE'))->toBe('N° de cheque');

    foreach (['REC 15/2', '-15', str_repeat('9', 16), 'Ñ15'] as $cf3j_documento) {
        $this->actingAs($this->admin)
            ->post(route('comprobantes.store'), datosComprobante($this, ['tipo_documento' => 'BANCO', 'numero_documento' => $cf3j_documento]))
            ->assertSessionHasErrors('numero_documento');
    }

    $this->actingAs($this->admin)->get(route('comprobantes.show', $cf3j_banco))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('comprobante.etiqueta_documento', 'N° de banco'));

    $this->actingAs($this->admin)->get(route('comprobantes.pdf', $cf3j_banco))->assertOk();
});

test('con número, el tipo de documento es obligatorio y de la lista', function () {
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['tipo_documento' => '', 'numero_documento' => '123']))
        ->assertSessionHasErrors('tipo_documento');
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['tipo_documento' => 'TRANSFERENCIA', 'numero_documento' => '123']))
        ->assertSessionHasErrors('tipo_documento');

    expect(Comprobante::count())->toBe(0);
});

test('la glosa general es obligatoria y las glosas escritas tienen al menos 15 caracteres', function () {
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['glosa_general' => '   ']))
        ->assertSessionHasErrors(['glosa_general' => 'Escriba la glosa general.']);

    // 14 caracteres después de quitar los espacios sobrantes
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['glosa_general' => '  Pago   de luz 12 ']))
        ->assertSessionHasErrors(['glosa_general' => 'La glosa general debe tener al menos 15 caracteres.']);

    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['detalles' => [
            ['cuenta_id' => $this->caja->id, 'glosa_linea' => 'Efectivo', 'debe' => '10', 'haber' => ''],
            ['cuenta_id' => $this->banco->id, 'glosa_linea' => '   ', 'debe' => '', 'haber' => '10'],
        ]]))
        ->assertSessionHasErrors(['detalles.0.glosa_linea' => 'La glosa de la línea 1 debe tener al menos 15 caracteres (o déjela vacía).'])
        ->assertSessionDoesntHaveErrors('detalles.1.glosa_linea');

    expect(Comprobante::count())->toBe(0);

    $cf3j_comprobante = registrarComprobante($this, ['glosa_general' => 'Pago de luz de julio']);

    expect($cf3j_comprobante->glosa_general)->toBe('Pago de luz de julio')
        ->and($cf3j_comprobante->detalles()->pluck('glosa_linea')->all())->toBe(['Efectivo recibido', null]);
});

test('las glosas y el motivo no admiten signos de interrogación', function () {
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, [
            'glosa_general' => '¿Cobro de alquiler de stands?',
            'detalles' => [
                ['cuenta_id' => $this->caja->id, 'glosa_linea' => 'Efectivo recibido?', 'debe' => '10', 'haber' => ''],
                ['cuenta_id' => $this->banco->id, 'glosa_linea' => '', 'debe' => '', 'haber' => '10'],
            ],
        ]))
        ->assertSessionHasErrors(['glosa_general', 'detalles.0.glosa_linea']);

    $cf3j_comprobante = registrarComprobante($this);

    $this->actingAs($this->admin)->patch(route('comprobantes.anular', $cf3j_comprobante), ['motivo' => '¿Monto mal escrito en caja?'])
        ->assertSessionHasErrors('motivo');

    expect($cf3j_comprobante->refresh()->estado)->toBe(Comprobante::ESTADO_VIGENTE);
});

test('el motivo de anulación tiene al menos 15 caracteres', function () {
    $cf3j_comprobante = registrarComprobante($this);

    $this->actingAs($this->admin)->patch(route('comprobantes.anular', $cf3j_comprobante), ['motivo' => 'Monto   errado'])
        ->assertSessionHasErrors(['motivo' => 'El motivo de la anulación debe tener al menos 15 caracteres.']);

    expect($cf3j_comprobante->refresh()->estado)->toBe(Comprobante::ESTADO_VIGENTE)
        ->and($cf3j_comprobante->motivo_anulacion)->toBeNull();
});

test('el destinatario es una entidad activa o un personal activo, nunca ambos ni ninguno', function () {
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['personal_id' => $this->personal->id]))
        ->assertSessionHasErrors('personal_id');

    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['entidad_id' => null]))
        ->assertSessionHasErrors('entidad_id');

    $cf3j_inactiva = Entidad::factory()->inactiva()->create();
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['entidad_id' => $cf3j_inactiva->id]))
        ->assertSessionHasErrors('entidad_id');

    $cf3j_paraPersonal = registrarComprobante($this, ['destinatario_tipo' => 'personal', 'entidad_id' => null, 'personal_id' => $this->personal->id]);

    expect($cf3j_paraPersonal->personal_id)->toBe($this->personal->id)
        ->and($cf3j_paraPersonal->entidad_id)->toBeNull();
});

test('editar cambia las líneas y el correlativo, pero nunca el tipo, el mes ni el destinatario', function () {
    $cf3j_comprobante = registrarComprobante($this);
    $cf3j_otraEntidad = Entidad::factory()->create();

    $this->actingAs($this->admin)->get(route('comprobantes.edit', $cf3j_comprobante))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('comprobantes/Edit')
            ->where('comprobante.numero', '1-070001')
            ->where('comprobante.mes', 7)
            ->where('comprobante.numero_correlativo', '0001')
            ->where('fechaMinima', '2026-07-01')
            ->where('fechaMaxima', '2026-07-12')
            ->has('comprobante.detalles', 2));

    $this->actingAs($this->admin)
        ->put(route('comprobantes.update', $cf3j_comprobante), datosComprobante($this, [
            'tipo_comprobante' => 'EGRESO',
            'entidad_id' => $cf3j_otraEntidad->id,
            'destinatario_tipo' => 'personal',
            'personal_id' => $this->personal->id,
            'numero_correlativo' => 99,
            'glosa_general' => 'Glosa corregida',
            'detalles' => [
                ['cuenta_id' => $this->banco->id, 'debe' => '50', 'haber' => ''],
                ['cuenta_id' => $this->caja->id, 'debe' => '', 'haber' => '25'],
                ['cuenta_id' => $this->caja->id, 'debe' => '', 'haber' => '25.00'],
            ],
        ]))
        ->assertSessionHasNoErrors();

    $cf3j_comprobante->refresh()->load('detalles');

    expect($cf3j_comprobante->tipo_comprobante)->toBe('INGRESO')
        ->and($cf3j_comprobante->numeroFormateado())->toBe('1-070099')
        ->and($cf3j_comprobante->entidad_id)->toBe($this->entidad->id)
        ->and($cf3j_comprobante->personal_id)->toBeNull()
        ->and($cf3j_comprobante->glosa_general)->toBe('Glosa corregida')
        ->and($cf3j_comprobante->detalles)->toHaveCount(3)
        ->and($cf3j_comprobante->totalCentavos())->toBe(5000);
});

test('al editar no se repite el correlativo y vacío se conserva', function () {
    $cf3j_primero = registrarComprobante($this);
    registrarComprobante($this);

    $this->actingAs($this->admin)
        ->put(route('comprobantes.update', $cf3j_primero), datosComprobante($this, ['numero_correlativo' => '2']))
        ->assertSessionHasErrors(['numero_correlativo' => Comprobante::ERROR_NUMERO_OCUPADO]);

    // Su propio número no choca consigo mismo, y vacío lo deja igual
    foreach (['0001', ''] as $cf3j_numero) {
        $this->actingAs($this->admin)
            ->put(route('comprobantes.update', $cf3j_primero), datosComprobante($this, ['numero_correlativo' => $cf3j_numero, 'glosa_general' => 'Glosa revisada del cobro']))
            ->assertSessionHasNoErrors();
    }

    expect($cf3j_primero->refresh()->numero_correlativo)->toBe(1);
});

test('un comprobante de un mes anterior se edita y se anula, pero su fecha no sale de su mes', function () {
    $cf3j_comprobante = registrarComprobante($this);
    $this->travelTo(Carbon::parse('2026-09-15 08:00:00'));

    $this->actingAs($this->admin)->get(route('comprobantes.edit', $cf3j_comprobante))
        ->assertOk()
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('fechaMinima', '2026-07-01')->where('fechaMaxima', '2026-07-31'));

    // El mes forma parte del número: no se mueve a otro mes
    foreach (['2026-06-30', '2026-08-01'] as $cf3j_fecha) {
        $this->actingAs($this->admin)
            ->put(route('comprobantes.update', $cf3j_comprobante), datosComprobante($this, ['fecha' => $cf3j_fecha]))
            ->assertSessionHasErrors('fecha');
    }

    $this->actingAs($this->admin)
        ->put(route('comprobantes.update', $cf3j_comprobante), datosComprobante($this, ['fecha' => '2026-07-31', 'glosa_general' => 'Corrección de un mes anterior']))
        ->assertSessionHasNoErrors();

    expect($cf3j_comprobante->refresh()->fecha->toDateString())->toBe('2026-07-31')
        ->and($cf3j_comprobante->numeroFormateado())->toBe('1-070001');

    $this->actingAs($this->admin)->patch(route('comprobantes.anular', $cf3j_comprobante), ['motivo' => 'Error en el monto registrado'])
        ->assertSessionHasNoErrors();

    expect($cf3j_comprobante->refresh()->estado)->toBe(Comprobante::ESTADO_ANULADO);
});

test('al editar en el mes en curso, la fecha llega hasta dos días después de hoy', function () {
    $cf3j_comprobante = registrarComprobante($this);

    $this->actingAs($this->admin)
        ->put(route('comprobantes.update', $cf3j_comprobante), datosComprobante($this, ['fecha' => '2026-07-13']))
        ->assertSessionHasErrors('fecha');

    $this->actingAs($this->admin)
        ->put(route('comprobantes.update', $cf3j_comprobante), datosComprobante($this, ['fecha' => '2026-07-12']))
        ->assertSessionHasNoErrors();
});

test('anular exige motivo, conserva el número y no se reutiliza', function () {
    $cf3j_comprobante = registrarComprobante($this);

    $this->actingAs($this->admin)->patch(route('comprobantes.anular', $cf3j_comprobante), ['motivo' => '  '])
        ->assertSessionHasErrors('motivo');

    $this->actingAs($this->contador)->patch(route('comprobantes.anular', $cf3j_comprobante), ['motivo' => 'Monto mal escrito'])
        ->assertSessionHasNoErrors();

    $cf3j_comprobante->refresh();

    expect($cf3j_comprobante->estado)->toBe(Comprobante::ESTADO_ANULADO)
        ->and($cf3j_comprobante->motivo_anulacion)->toBe('Monto mal escrito')
        ->and($cf3j_comprobante->anulado_por)->toBe($this->contador->id)
        ->and($cf3j_comprobante->numero_correlativo)->toBe(1)
        ->and(registrarComprobante($this)->numero_correlativo)->toBe(2);

    // Un anulado no se edita
    $this->actingAs($this->admin)->get(route('comprobantes.edit', $cf3j_comprobante))
        ->assertSessionHas('inertia.flash_data.error', 'El comprobante está anulado: no se puede modificar.');
});

test('el índice muestra la gestión en curso y las de hace dos años o más quedan bloqueadas', function () {
    $cf3j_de2026 = registrarComprobante($this);
    $this->travelTo(Carbon::parse('2028-02-01 09:00:00'));
    registrarComprobante($this, ['fecha' => '2028-02-01']);

    $this->actingAs($this->admin)->get(route('comprobantes.index'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('comprobantes/Index')
            ->where('gestion', 2028)
            ->has('comprobantes.data', 1)
            ->where('comprobantes.data.0.fecha', '01/02/2028'));

    // Una gestión que no es visible en el filtro vuelve a la en curso
    $this->actingAs($this->admin)->get(route('comprobantes.index', ['gestion' => 2026]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('gestion', 2028));

    foreach (['comprobantes.show', 'comprobantes.pdf', 'comprobantes.edit'] as $cf3j_ruta) {
        $this->actingAs($this->admin)->get(route($cf3j_ruta, $cf3j_de2026))
            ->assertRedirect(route('comprobantes.index'))
            ->assertSessionHas('inertia.flash_data.error', ComprobanteController::ERROR_OTRA_GESTION);
    }
});

test('el índice filtra por número, tipo y estado', function () {
    registrarComprobante($this);
    registrarComprobante($this, ['tipo_comprobante' => 'EGRESO', 'glosa_general' => 'Pago de luz eléctrica de julio']);

    $this->actingAs($this->admin)->get(route('comprobantes.index', ['tipo' => 'EGRESO']))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->has('comprobantes.data', 1)->where('comprobantes.data.0.glosa_general', 'Pago de luz eléctrica de julio'));

    $this->actingAs($this->admin)->get(route('comprobantes.index', ['buscar' => 'luz']))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->has('comprobantes.data', 1));

    // Por número de documento [tipo]-[mes][correlativo]: 2-070001 (o 2-071) es el egreso 1 de julio, no el ingreso 1
    foreach (['2-070001', '2-071'] as $cf3j_numero) {
        $this->actingAs($this->admin)->get(route('comprobantes.index', ['buscar' => $cf3j_numero]))
            ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->has('comprobantes.data', 1)->where('comprobantes.data.0.numero', '2-070001'));
    }

    foreach (['3-1', '2-060001', '2-130001'] as $cf3j_numero) {
        $this->actingAs($this->admin)->get(route('comprobantes.index', ['buscar' => $cf3j_numero]))
            ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->has('comprobantes.data', 0));
    }

    // Filtro por mes (columna mes)
    registrarComprobante($this, ['fecha' => '2026-06-05']);
    $this->actingAs($this->admin)->get(route('comprobantes.index', ['mes' => 6]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->has('comprobantes.data', 1)->where('comprobantes.data.0.numero', '1-060001'));

    $this->actingAs($this->admin)->get(route('comprobantes.index', ['estado' => 'ANULADO']))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->has('comprobantes.data', 0));
});

test('la ficha y el PDF muestran el comprobante con su total en letras', function () {
    $cf3j_comprobante = registrarComprobante($this);

    $this->actingAs($this->admin)->get(route('comprobantes.show', [$cf3j_comprobante, 'imprimir' => 1]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('comprobantes/Show')
            ->where('abrirPdf', true)
            ->where('comprobante.total_debe', '100.10')
            ->where('comprobante.literal', 'CIEN 10/100 BOLIVIANOS')
            ->where('comprobante.destinatario.nombre', $this->entidad->razon_social));

    $this->actingAs($this->admin)->get(route('comprobantes.pdf', $cf3j_comprobante))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('los permisos protegen cada acción', function () {
    $cf3j_comprobante = registrarComprobante($this);
    $cf3j_rol = Role::create(['name' => 'CONSULTA']);
    $cf3j_rol->syncPermissions(['comprobantes.ver']);
    $cf3j_consulta = Usuario::factory()->create()->assignRole($cf3j_rol);
    $cf3j_sinPermiso = Usuario::factory()->create();

    $this->actingAs($cf3j_sinPermiso)->get(route('comprobantes.index'))->assertForbidden();
    $this->actingAs($cf3j_consulta)->get(route('comprobantes.index'))->assertOk();
    $this->actingAs($cf3j_consulta)->post(route('comprobantes.store'), datosComprobante($this))->assertForbidden();
    $this->actingAs($cf3j_consulta)->put(route('comprobantes.update', $cf3j_comprobante), datosComprobante($this))->assertForbidden();
    $this->actingAs($cf3j_consulta)->patch(route('comprobantes.anular', $cf3j_comprobante), ['motivo' => 'X'])->assertForbidden();
    $this->actingAs($cf3j_consulta)->get(route('comprobantes.pdf', $cf3j_comprobante))->assertForbidden();
});

test('una cuenta con movimientos ya no se puede eliminar', function () {
    expect($this->caja->tieneMovimientos())->toBeFalse();

    registrarComprobante($this);

    expect($this->caja->tieneMovimientos())->toBeTrue();

    $this->actingAs($this->admin)->delete(route('plan_cuentas.destroy', $this->caja))
        ->assertSessionHas('inertia.flash_data.error');

    expect(Cuenta::find($this->caja->id))->not->toBeNull();
});

test('el formulario ofrece solo cuentas de movimiento activas con su ruta, y entidades y personal activos', function () {
    Entidad::factory()->inactiva()->create();

    $this->actingAs($this->admin)->get(route('comprobantes.create'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('comprobantes/Create')
            // La gestión 2025 sigue abierta: se acepta su diciembre (asientos de cierre)
            ->where('fechaMinima', '2025-12-01')
            ->where('gestionAnteriorAbierta', 2025)
            ->where('fechaMaxima', '2026-07-12')
            ->where('hoy', '2026-07-10')
            ->has('cuentas', 2)
            ->where('cuentas.0.codigo', '101')
            ->where('cuentas.0.ruta', 'ACTIVO')
            ->where('cuentas.0.descripcion', 'Efectivo')
            ->has('entidades', 1)
            ->where('siguientesCorrelativos.INGRESO.2026-07', 1)
            ->where('siguientesCorrelativos.EGRESO.2026-01', 1)
            ->where('siguientesCorrelativos.EGRESO.2025-12', 1)
            ->has('siguientesCorrelativos.TRASPASO', 8)
            ->where('codigosTipo.EGRESO', 2));

    registrarComprobante($this, ['fecha' => '2026-03-02', 'numero_correlativo' => '40']);

    $this->actingAs($this->admin)->get(route('comprobantes.create'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('siguientesCorrelativos.INGRESO.2026-03', 41)->where('siguientesCorrelativos.INGRESO.2026-07', 1));
});

// Sube un escaneado al comprobante como administrador y devuelve su ruta
function subirEscaneadoDe($cf3j_prueba, Comprobante $cf3j_comprobante): string
{
    $cf3j_prueba->actingAs($cf3j_prueba->admin)
        ->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), ['archivo' => UploadedFile::fake()->create('escaneado.pdf', 100, 'application/pdf')])
        ->assertSessionHasNoErrors();

    return $cf3j_comprobante->escaneado()->first()->ruta_archivo;
}

test('editar datos impresos manda el escaneado al historial con el año en la ruta', function () {
    Storage::fake(ComprobanteEscaneado::DISCO);
    $cf3j_comprobante = registrarComprobante($this);
    $cf3j_ruta = subirEscaneadoDe($this, $cf3j_comprobante);

    $this->actingAs($this->contador)
        ->put(route('comprobantes.update', $cf3j_comprobante), datosComprobante($this, ['glosa_general' => 'Cobro corregido de alquiler de stands']))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.success', fn ($cf3j_texto) => str_contains($cf3j_texto, 'historial'));

    $cf3j_anterior = ComprobanteEscaneadoHistorial::first();
    $cf3j_disco = Storage::disk(ComprobanteEscaneado::DISCO);

    expect($cf3j_comprobante->escaneado()->exists())->toBeFalse()
        ->and($cf3j_anterior->motivo)->toBe('EDITADO')
        ->and($cf3j_anterior->usuario_id)->toBe($this->admin->id)
        ->and($cf3j_anterior->desvinculado_por)->toBe($this->contador->id)
        ->and($cf3j_anterior->ruta_archivo)->toStartWith('comprobantes/historial/2026/1-070001-');
    $cf3j_disco->assertMissing($cf3j_ruta);
    $cf3j_disco->assertExists($cf3j_anterior->ruta_archivo);

    // Vuelve a la tabla del Dashboard y la ficha lista el anterior
    $this->actingAs($this->admin)->get(route('dashboard'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('sinEscaneado.data.0.id', $cf3j_comprobante->id));
    $this->actingAs($this->admin)->get(route('comprobantes.show', $cf3j_comprobante))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('comprobante.escaneado', null)
            ->has('comprobante.escaneados_anteriores', 1)
            ->where('comprobante.escaneados_anteriores.0.motivo', 'Comprobante editado'));

    // El PDF anterior se puede ver; desde otro comprobante, no
    $this->actingAs($this->admin)->get(route('comprobantes.escaneado.historial', [$cf3j_comprobante, $cf3j_anterior]))->assertOk();
    $cf3j_otro = registrarComprobante($this);
    $this->actingAs($this->admin)->get(route('comprobantes.escaneado.historial', [$cf3j_otro, $cf3j_anterior]))->assertNotFound();
});

test('guardar la edición sin cambiar lo impreso conserva el escaneado', function () {
    Storage::fake(ComprobanteEscaneado::DISCO);
    $cf3j_comprobante = registrarComprobante($this);
    $cf3j_ruta = subirEscaneadoDe($this, $cf3j_comprobante);

    $this->actingAs($this->admin)
        ->put(route('comprobantes.update', $cf3j_comprobante), datosComprobante($this))
        ->assertSessionHasNoErrors();

    expect($cf3j_comprobante->escaneado()->first()->ruta_archivo)->toBe($cf3j_ruta)
        ->and(ComprobanteEscaneadoHistorial::count())->toBe(0);
});

test('cambiar un monto o la fecha también manda el escaneado al historial', function () {
    Storage::fake(ComprobanteEscaneado::DISCO);
    $cf3j_comprobante = registrarComprobante($this);
    subirEscaneadoDe($this, $cf3j_comprobante);

    $this->actingAs($this->admin)->put(route('comprobantes.update', $cf3j_comprobante), datosComprobante($this, ['detalles' => [
        ['cuenta_id' => $this->caja->id, 'glosa_linea' => 'Efectivo recibido', 'debe' => '200', 'haber' => ''],
        ['cuenta_id' => $this->banco->id, 'glosa_linea' => '', 'debe' => '', 'haber' => '200'],
    ]]))->assertSessionHasNoErrors();

    subirEscaneadoDe($this, $cf3j_comprobante);
    $this->actingAs($this->admin)->put(route('comprobantes.update', $cf3j_comprobante), datosComprobante($this, ['fecha' => '2026-07-09', 'detalles' => [
        ['cuenta_id' => $this->caja->id, 'glosa_linea' => 'Efectivo recibido', 'debe' => '200', 'haber' => ''],
        ['cuenta_id' => $this->banco->id, 'glosa_linea' => '', 'debe' => '', 'haber' => '200'],
    ]]))->assertSessionHasNoErrors();

    expect(ComprobanteEscaneadoHistorial::where('comprobante_id', $cf3j_comprobante->id)->count())->toBe(2)
        ->and($cf3j_comprobante->escaneado()->exists())->toBeFalse();
});

test('anular conserva el escaneado', function () {
    Storage::fake(ComprobanteEscaneado::DISCO);
    $cf3j_comprobante = registrarComprobante($this);
    $cf3j_ruta = subirEscaneadoDe($this, $cf3j_comprobante);

    $this->actingAs($this->admin)
        ->patch(route('comprobantes.anular', $cf3j_comprobante), ['motivo' => 'Comprobante registrado por error de digitación'])
        ->assertSessionHasNoErrors();

    expect($cf3j_comprobante->escaneado()->first()->ruta_archivo)->toBe($cf3j_ruta)
        ->and(ComprobanteEscaneadoHistorial::count())->toBe(0);
});

test('la edición avisa si el comprobante ya tiene escaneado', function () {
    Storage::fake(ComprobanteEscaneado::DISCO);
    $cf3j_comprobante = registrarComprobante($this);

    $this->actingAs($this->admin)->get(route('comprobantes.edit', $cf3j_comprobante))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('comprobante.tiene_escaneado', false));

    subirEscaneadoDe($this, $cf3j_comprobante);

    $this->actingAs($this->admin)->get(route('comprobantes.edit', $cf3j_comprobante))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('comprobante.tiene_escaneado', true));
});

test('el historial de escaneados solo se ve con el permiso ver_historial', function () {
    Storage::fake(ComprobanteEscaneado::DISCO);
    $cf3j_comprobante = registrarComprobante($this);
    subirEscaneadoDe($this, $cf3j_comprobante);
    $this->actingAs($this->admin)->put(route('comprobantes.update', $cf3j_comprobante), datosComprobante($this, ['glosa_general' => 'Cobro corregido de alquiler de stands']));
    $cf3j_anterior = ComprobanteEscaneadoHistorial::first();

    $cf3j_rol = Role::create(['name' => 'SIN HISTORIAL']);
    $cf3j_rol->syncPermissions(['comprobantes.ver', 'comprobantes_escaneados.ver']);
    $cf3j_sinHistorial = Usuario::factory()->create()->assignRole($cf3j_rol);

    $this->actingAs($cf3j_sinHistorial)->get(route('comprobantes.escaneado.historial', [$cf3j_comprobante, $cf3j_anterior]))->assertForbidden();
    $this->actingAs($cf3j_sinHistorial)->get(route('comprobantes.show', $cf3j_comprobante))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->has('comprobante.escaneados_anteriores', 0));

    // El contador lo tiene por defecto
    expect($this->contador->can('comprobantes_escaneados.ver_historial'))->toBeTrue();
    $this->actingAs($this->contador)->get(route('comprobantes.escaneado.historial', [$cf3j_comprobante, $cf3j_anterior]))->assertOk();
});

test('solo se repite el correlativo de un comprobante anulado, al registrar y al editar', function () {
    $cf3j_anular = fn (Comprobante $cf3j_comprobante) => $this->actingAs($this->admin)
        ->patch(route('comprobantes.anular', $cf3j_comprobante), ['motivo' => 'Se registró con un monto equivocado']);
    $cf3j_anulado = registrarComprobante($this);
    $cf3j_anular($cf3j_anulado);
    expect($cf3j_anulado->refresh()->estado)->toBe(Comprobante::ESTADO_ANULADO);

    // Vacío sigue con el siguiente; escrito, toma el del anulado, que conserva el suyo
    $cf3j_segundo = registrarComprobante($this);
    $cf3j_repetido = registrarComprobante($this, ['numero_correlativo' => '1']);
    expect($cf3j_segundo->numero_correlativo)->toBe(2)
        ->and($cf3j_repetido->numero_correlativo)->toBe(1)
        ->and($cf3j_anulado->refresh()->numero_correlativo)->toBe(1);

    // Ya hay un vigente con ese número: no se repite otra vez
    $this->post(route('comprobantes.store'), datosComprobante($this, ['numero_correlativo' => '1']))
        ->assertSessionHasErrors(['numero_correlativo' => Comprobante::ERROR_NUMERO_OCUPADO]);
    $this->put(route('comprobantes.update', $cf3j_segundo), datosComprobante($this, ['numero_correlativo' => '1']))
        ->assertSessionHasErrors(['numero_correlativo' => Comprobante::ERROR_NUMERO_OCUPADO]);

    // Al anularlo también, el número vuelve a quedar libre para la edición
    $cf3j_anular($cf3j_repetido);
    $this->put(route('comprobantes.update', $cf3j_segundo), datosComprobante($this, ['numero_correlativo' => '1']))->assertSessionHasNoErrors();
    expect($cf3j_segundo->refresh()->numero_correlativo)->toBe(1)
        ->and(Comprobante::where('numero_correlativo', 1)->count())->toBe(3);

    // La base de datos tampoco admite dos vigentes con el mismo número
    expect(fn () => $cf3j_segundo->replicate(['numero_vigente'])->save())->toThrow(UniqueConstraintViolationException::class);
});

test('un número mayor no lleva una fecha anterior a la de un número menor, en los tres tipos', function (string $cf3j_tipo) {
    $this->travelTo(Carbon::parse('2026-01-03 10:00:00'));
    $cf3j_primero = registrarComprobante($this, ['tipo_comprobante' => $cf3j_tipo, 'fecha' => '2026-01-02']);

    // Con el número sugerido y con el mismo número escrito
    foreach (['', '2'] as $cf3j_numero) {
        $this->post(route('comprobantes.store'), datosComprobante($this, ['tipo_comprobante' => $cf3j_tipo, 'fecha' => '2026-01-01', 'numero_correlativo' => $cf3j_numero]))
            ->assertSessionHasErrors(['fecha' => Comprobante::errorOrden($cf3j_tipo, Carbon::parse('2026-01-01'), 2)]);
    }

    expect(Comprobante::count())->toBe(1)
        ->and(Comprobante::errorOrden($cf3j_tipo, Carbon::parse('2026-01-01'), 2))->toContain($cf3j_primero->numeroFormateado().' es del 02/01/2026');

    // La misma fecha y una posterior sí; los otros tipos tienen su propio orden
    registrarComprobante($this, ['tipo_comprobante' => $cf3j_tipo, 'fecha' => '2026-01-02']);
    registrarComprobante($this, ['tipo_comprobante' => $cf3j_tipo, 'fecha' => '2026-01-03']);
    registrarComprobante($this, ['tipo_comprobante' => $cf3j_tipo === 'INGRESO' ? 'EGRESO' : 'INGRESO', 'fecha' => '2026-01-01']);
})->with(['INGRESO', 'EGRESO', 'TRASPASO']);

test('se dejan números libres para registrar después comprobantes de fechas pasadas', function () {
    $this->travelTo(Carbon::parse('2026-01-02 10:00:00'));
    foreach (['3', '4', '5'] as $cf3j_numero) {
        registrarComprobante($this, ['fecha' => '2026-01-02', 'numero_correlativo' => $cf3j_numero]);
    }

    // Al día siguiente, el 1 y el 2 con fecha 1; con fecha 3 quedarían después del 3
    $this->travelTo(Carbon::parse('2026-01-03 10:00:00'));
    $this->post(route('comprobantes.store'), datosComprobante($this, ['fecha' => '2026-01-03', 'numero_correlativo' => '1']))
        ->assertSessionHasErrors('fecha');

    expect(registrarComprobante($this, ['fecha' => '2026-01-01', 'numero_correlativo' => '1'])->numeroFormateado())->toBe('1-010001')
        ->and(registrarComprobante($this, ['fecha' => '2026-01-01', 'numero_correlativo' => '2'])->numeroFormateado())->toBe('1-010002')
        ->and(registrarComprobante($this, ['fecha' => '2026-01-03'])->numeroFormateado())->toBe('1-010006');
});

test('al editar, la fecha y el número siguen el orden del mes', function () {
    registrarComprobante($this, ['fecha' => '2026-07-02']);
    $cf3j_segundo = registrarComprobante($this, ['fecha' => '2026-07-04']);
    registrarComprobante($this, ['fecha' => '2026-07-06']);
    $cf3j_editar = fn (array $cf3j_cambios) => $this->put(route('comprobantes.update', $cf3j_segundo), datosComprobante($this, $cf3j_cambios));

    $this->get(route('comprobantes.edit', $cf3j_segundo))->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
        ->where('limitesOrden.anterior', '2026-07-02')->where('limitesOrden.siguiente', '2026-07-06'));

    $cf3j_editar(['fecha' => '2026-07-01'])->assertSessionHasErrors('fecha');
    $cf3j_editar(['fecha' => '2026-07-07'])->assertSessionHasErrors('fecha');
    $cf3j_editar(['fecha' => '2026-07-04', 'numero_correlativo' => '4'])->assertSessionHasErrors('fecha');
    expect($cf3j_segundo->refresh()->fecha->toDateString())->toBe('2026-07-04')->and($cf3j_segundo->numero_correlativo)->toBe(2);

    $cf3j_editar(['fecha' => '2026-07-06'])->assertSessionHasNoErrors();
    $cf3j_editar(['fecha' => '2026-07-07', 'numero_correlativo' => '4'])->assertSessionHasNoErrors();
    expect($cf3j_segundo->refresh()->numeroFormateado())->toBe('1-070004');
});

test('los anulados no limitan la fecha de los demás', function () {
    $cf3j_anulado = registrarComprobante($this, ['fecha' => '2026-07-08']);
    $this->patch(route('comprobantes.anular', $cf3j_anulado), ['motivo' => 'Se registró con una fecha equivocada'])->assertSessionHasNoErrors();

    expect(registrarComprobante($this, ['fecha' => '2026-07-05'])->numero_correlativo)->toBe(2);
    $this->get(route('comprobantes.create'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('ultimasFechas.INGRESO.2026-07', '2026-07-05'));
});

test('uno que ya estaba desordenado se lista, corrige sus otros datos y se puede ordenar', function () {
    $this->artisan('comprobantes:desordenados')->expectsOutputToContain('en orden cronológico')->assertSuccessful();

    registrarComprobante($this, ['fecha' => '2026-07-02']);
    $cf3j_segundo = registrarComprobante($this, ['fecha' => '2026-07-02']);
    Comprobante::whereKey($cf3j_segundo->id)->update(['fecha' => '2026-07-01']);

    $this->artisan('comprobantes:desordenados')->expectsOutputToContain('1-070002')->assertSuccessful();

    $this->put(route('comprobantes.update', $cf3j_segundo), datosComprobante($this, ['fecha' => '2026-07-01', 'glosa_general' => 'Glosa corregida del cobro']))
        ->assertSessionHasNoErrors();
    $this->put(route('comprobantes.update', $cf3j_segundo), datosComprobante($this, ['fecha' => '2026-07-03']))->assertSessionHasNoErrors();

    $this->artisan('comprobantes:desordenados')->expectsOutputToContain('en orden cronológico')->assertSuccessful();
});

test('copiar abre el registro con los datos del original y no guarda nada', function () {
    $cf3j_original = registrarComprobante($this, ['tipo_comprobante' => 'EGRESO', 'fecha' => '2026-07-03', 'tipo_documento' => 'RECIBO', 'numero_documento' => 'A-15', 'clase_asiento' => 'AJUSTE']);

    $cf3j_copia = $this->get(route('comprobantes.copiar', $cf3j_original))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('comprobantes/Create')
            ->where('hoy', '2026-07-10')
            ->where('siguientesCorrelativos.EGRESO.2026-07', 2)
            ->where('copia.numero', '2-070001')
            ->where('copia.tipo_comprobante', 'EGRESO')
            ->where('copia.clase_asiento', 'AJUSTE')
            ->where('copia.tipo_documento', 'RECIBO')
            ->where('copia.entidad_id', $this->entidad->id)
            ->where('copia.detalles.0', ['cuenta_id' => $this->caja->id, 'glosa_linea' => 'Efectivo recibido', 'debe' => '100.10', 'haber' => ''])
            ->where('copia.detalles.1.haber', '100.10')
            ->where('copia.avisos', [])
            ->missing('copia.fecha')->missing('copia.numero_documento')->missing('copia.numero_correlativo'))
        ->viewData('page')['props']['copia'];
    expect(Comprobante::count())->toBe(1);

    // Al guardarla es un comprobante nuevo y el original queda igual
    $cf3j_nuevo = registrarComprobante($this, [...collect($cf3j_copia)->except(['numero', 'avisos'])->all(), 'numero_documento' => '']);
    expect($cf3j_nuevo->numeroFormateado())->toBe('2-070002')
        ->and($cf3j_nuevo->fecha->toDateString())->toBe('2026-07-10')
        ->and($cf3j_nuevo->totalCentavos())->toBe(10010)
        ->and($cf3j_original->fresh()->getAttributes())->toBe($cf3j_original->getAttributes());
});

test('copiar vale para anulados y gestiones cerradas, pero no repite el cierre ni sale de las gestiones visibles', function () {
    $cf3j_original = registrarComprobante($this, ['clase_asiento' => 'CIERRE']);
    $this->patch(route('comprobantes.anular', $cf3j_original), ['motivo' => 'Se registró con un monto equivocado'])->assertSessionHasNoErrors();

    $this->travelTo(Carbon::parse('2027-02-01 09:00:00'));
    Gestion::updateOrCreate(['anio' => 2026], ['estado' => Gestion::ESTADO_CERRADA]);
    $this->get(route('comprobantes.copiar', $cf3j_original))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('copia.clase_asiento', 'NORMAL')->where('hoy', '2027-02-01'));

    $this->travelTo(Carbon::parse('2028-02-01 09:00:00'));
    $this->get(route('comprobantes.copiar', $cf3j_original))->assertRedirect(route('comprobantes.index'))
        ->assertSessionHas('inertia.flash_data.error', ComprobanteController::ERROR_OTRA_GESTION);
});

test('la copia avisa si la razón social o una cuenta ya no están disponibles', function () {
    $cf3j_original = registrarComprobante($this);
    $this->entidad->update(['estado' => false]);
    $this->banco->update(['estado' => false]);

    $this->get(route('comprobantes.copiar', $cf3j_original))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->where('copia.entidad_id', null)
            ->where('copia.detalles.1.cuenta_id', $this->banco->id)
            ->has('copia.avisos', 2)
            ->where('cuentas', fn ($cf3j_cuentas) => collect($cf3j_cuentas)->firstWhere('id', $this->banco->id)['disponible'] === false));
});

test('copiar exige los permisos copiar, ver y crear', function () {
    $cf3j_original = registrarComprobante($this);
    $cf3j_todos = ['comprobantes.ver', 'comprobantes.crear', 'comprobantes.copiar'];
    $cf3j_rol = Role::create(['name' => 'COPIAS']);
    $cf3j_usuario = Usuario::factory()->create()->assignRole($cf3j_rol);

    foreach ($cf3j_todos as $cf3j_falta) {
        $cf3j_rol->syncPermissions(array_diff($cf3j_todos, [$cf3j_falta]));
        $this->actingAs($cf3j_usuario->fresh())->get(route('comprobantes.copiar', $cf3j_original))->assertForbidden();
    }

    $cf3j_rol->syncPermissions($cf3j_todos);
    $this->actingAs($cf3j_usuario->fresh())->get(route('comprobantes.copiar', $cf3j_original))->assertOk();
});
