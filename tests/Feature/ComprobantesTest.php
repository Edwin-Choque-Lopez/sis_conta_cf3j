<?php

// Comprobantes: partida doble en centavos, numeración por tipo y gestión, fechas del mes, edición, anulación y PDF

use App\Http\Controllers\ComprobanteController;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Empleado;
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
    $this->contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    // Plan mínimo: ACTIVO (agrupadora) con dos cuentas de movimiento y una desactivada
    $cf3j_activo = Cuenta::create(['codigo_cuenta' => '1', 'nombre_cuenta' => 'ACTIVO', 'nivel' => 1, 'acepta_movimiento' => false, 'estado' => true]);
    $this->caja = Cuenta::create(['codigo_cuenta' => '101', 'nombre_cuenta' => 'CAJA', 'descripcion_uso' => 'Efectivo', 'nivel' => 2, 'cuenta_padre_id' => $cf3j_activo->id, 'acepta_movimiento' => true, 'estado' => true]);
    $this->banco = Cuenta::create(['codigo_cuenta' => '102', 'nombre_cuenta' => 'BANCO', 'nivel' => 2, 'cuenta_padre_id' => $cf3j_activo->id, 'acepta_movimiento' => true, 'estado' => true]);
    $this->cerrada = Cuenta::create(['codigo_cuenta' => '103', 'nombre_cuenta' => 'CERRADA', 'nivel' => 2, 'cuenta_padre_id' => $cf3j_activo->id, 'acepta_movimiento' => true, 'estado' => false]);
    $this->agrupadora = $cf3j_activo;

    $this->entidad = Entidad::factory()->create();
    $this->empleado = Empleado::factory()->create();

    $this->travelTo(Carbon::parse('2026-07-10 10:00:00'));
});

// Datos válidos de un comprobante cuadrado (100.10 al debe y al haber)
function datosComprobante($cf3j_prueba, array $cf3j_cambios = []): array
{
    return [...[
        'tipo_comprobante' => 'INGRESO',
        'fecha' => '2026-07-10',
        'moneda' => 'BOB',
        'numero_cheque' => '',
        'glosa_general' => 'Cobro de alquiler de stands',
        'destinatario_tipo' => 'entidad',
        'entidad_id' => $cf3j_prueba->entidad->id,
        'empleado_id' => null,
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
        ->and($cf3j_comprobante->numeroFormateado())->toBe('1-0000001')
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

test('la numeración es por tipo y se reinicia cada gestión', function () {
    expect(registrarComprobante($this)->numero_correlativo)->toBe(1)
        ->and(registrarComprobante($this)->numero_correlativo)->toBe(2)
        ->and(registrarComprobante($this, ['tipo_comprobante' => 'EGRESO'])->numero_correlativo)->toBe(1)
        ->and(registrarComprobante($this, ['tipo_comprobante' => 'TRASPASO'])->numero_correlativo)->toBe(1);

    $this->travelTo(Carbon::parse('2027-01-05 09:00:00'));
    $cf3j_nuevo = registrarComprobante($this, ['fecha' => '2027-01-05']);

    expect($cf3j_nuevo->numero_correlativo)->toBe(1)->and($cf3j_nuevo->gestion)->toBe(2027);
});

test('no guarda si el debe y el haber no cuadran', function () {
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['detalles' => [
            ['cuenta_id' => $this->caja->id, 'debe' => '100.00', 'haber' => ''],
            ['cuenta_id' => $this->banco->id, 'debe' => '', 'haber' => '99.99'],
        ]]))
        ->assertSessionHasErrors(['detalles' => 'La suma del debe (100,00) no coincide con la del haber (99,99). Diferencia: 0,01.']);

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

test('la fecha va del día 1 del mes en curso hasta hoy', function () {
    foreach (['2026-06-30', '2026-07-11', '2026-08-01'] as $cf3j_fecha) {
        $this->actingAs($this->admin)
            ->post(route('comprobantes.store'), datosComprobante($this, ['fecha' => $cf3j_fecha]))
            ->assertSessionHasErrors('fecha');
    }

    expect(registrarComprobante($this, ['fecha' => '2026-07-01'])->fecha->toDateString())->toBe('2026-07-01');
});

test('sin tipo de comprobante no se registra', function () {
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['tipo_comprobante' => '']))
        ->assertSessionHasErrors(['tipo_comprobante' => 'Elija el tipo de comprobante.']);

    expect(Comprobante::count())->toBe(0);
});

test('el número de cheque es opcional, pero solo admite hasta 7 dígitos', function () {
    foreach (['12345678', '12A45', 'CH-1', '-123'] as $cf3j_cheque) {
        $this->actingAs($this->admin)
            ->post(route('comprobantes.store'), datosComprobante($this, ['numero_cheque' => $cf3j_cheque]))
            ->assertSessionHasErrors(['numero_cheque' => 'El número de cheque solo admite números (hasta 7 dígitos).']);
    }

    expect(Comprobante::count())->toBe(0)
        ->and(registrarComprobante($this, ['numero_cheque' => ' 001 2345 '])->numero_cheque)->toBe('0012345')
        ->and(registrarComprobante($this, ['numero_cheque' => ''])->numero_cheque)->toBeNull();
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

test('el destinatario es una entidad activa o un empleado activo, nunca ambos ni ninguno', function () {
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['empleado_id' => $this->empleado->id]))
        ->assertSessionHasErrors('empleado_id');

    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['entidad_id' => null]))
        ->assertSessionHasErrors('entidad_id');

    $cf3j_inactiva = Entidad::factory()->inactiva()->create();
    $this->actingAs($this->admin)
        ->post(route('comprobantes.store'), datosComprobante($this, ['entidad_id' => $cf3j_inactiva->id]))
        ->assertSessionHasErrors('entidad_id');

    $cf3j_paraEmpleado = registrarComprobante($this, ['destinatario_tipo' => 'empleado', 'entidad_id' => null, 'empleado_id' => $this->empleado->id]);

    expect($cf3j_paraEmpleado->empleado_id)->toBe($this->empleado->id)
        ->and($cf3j_paraEmpleado->entidad_id)->toBeNull();
});

test('editar cambia las líneas pero nunca el tipo, el número ni el destinatario', function () {
    $cf3j_comprobante = registrarComprobante($this);
    $cf3j_otraEntidad = Entidad::factory()->create();

    $this->actingAs($this->admin)->get(route('comprobantes.edit', $cf3j_comprobante))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('comprobantes/Edit')
            ->where('comprobante.numero', '1-0000001')
            ->has('comprobante.detalles', 2));

    $this->actingAs($this->admin)
        ->put(route('comprobantes.update', $cf3j_comprobante), datosComprobante($this, [
            'tipo_comprobante' => 'EGRESO',
            'entidad_id' => $cf3j_otraEntidad->id,
            'destinatario_tipo' => 'empleado',
            'empleado_id' => $this->empleado->id,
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
        ->and($cf3j_comprobante->numero_correlativo)->toBe(1)
        ->and($cf3j_comprobante->entidad_id)->toBe($this->entidad->id)
        ->and($cf3j_comprobante->empleado_id)->toBeNull()
        ->and($cf3j_comprobante->glosa_general)->toBe('Glosa corregida')
        ->and($cf3j_comprobante->detalles)->toHaveCount(3)
        ->and($cf3j_comprobante->totalCentavos())->toBe(5000);
});

test('pasado su mes, el comprobante ya no se edita ni se anula', function () {
    $cf3j_comprobante = registrarComprobante($this);
    $this->travelTo(Carbon::parse('2026-08-01 08:00:00'));

    $this->actingAs($this->admin)->get(route('comprobantes.edit', $cf3j_comprobante))
        ->assertRedirect(route('comprobantes.show', $cf3j_comprobante))
        ->assertSessionHas('inertia.flash_data.error');

    $this->actingAs($this->admin)
        ->put(route('comprobantes.update', $cf3j_comprobante), datosComprobante($this, ['fecha' => '2026-08-01', 'glosa_general' => 'Otra glosa para el mes siguiente']))
        ->assertSessionHas('inertia.flash_data.error');

    $this->actingAs($this->admin)->patch(route('comprobantes.anular', $cf3j_comprobante), ['motivo' => 'Error en el monto registrado'])
        ->assertSessionHas('inertia.flash_data.error');

    expect($cf3j_comprobante->refresh()->glosa_general)->toBe('Cobro de alquiler de stands')
        ->and($cf3j_comprobante->estado)->toBe(Comprobante::ESTADO_VIGENTE);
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

test('el índice solo muestra la gestión en curso y los de otro año quedan bloqueados', function () {
    $cf3j_de2026 = registrarComprobante($this);
    $this->travelTo(Carbon::parse('2027-02-01 09:00:00'));
    registrarComprobante($this, ['fecha' => '2027-02-01']);

    $this->actingAs($this->admin)->get(route('comprobantes.index'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('comprobantes/Index')
            ->where('gestion', 2027)
            ->has('comprobantes.data', 1)
            ->where('comprobantes.data.0.fecha', '01/02/2027'));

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

    // Por número de documento [tipo]-[correlativo]: 2-0000001 es el egreso 1, no el ingreso 1
    $this->actingAs($this->admin)->get(route('comprobantes.index', ['buscar' => '2-0000001']))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->has('comprobantes.data', 1)->where('comprobantes.data.0.numero', '2-0000001'));

    $this->actingAs($this->admin)->get(route('comprobantes.index', ['buscar' => '3-1']))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->has('comprobantes.data', 0));

    $this->actingAs($this->admin)->get(route('comprobantes.index', ['estado' => 'ANULADO']))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->has('comprobantes.data', 0));
});

test('la ficha y el PDF muestran el comprobante con su total en letras', function () {
    $cf3j_comprobante = registrarComprobante($this);

    $this->actingAs($this->admin)->get(route('comprobantes.show', [$cf3j_comprobante, 'imprimir' => 1]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('comprobantes/Show')
            ->where('abrirPdf', true)
            ->where('comprobante.total_debe', '100,10')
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

test('el formulario ofrece solo cuentas de movimiento activas con su ruta, y entidades y empleados activos', function () {
    Entidad::factory()->inactiva()->create();

    $this->actingAs($this->admin)->get(route('comprobantes.create'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('comprobantes/Create')
            ->where('fechaMinima', '2026-07-01')
            ->where('fechaMaxima', '2026-07-10')
            ->has('cuentas', 2)
            ->where('cuentas.0.codigo', '101')
            ->where('cuentas.0.ruta', 'ACTIVO')
            ->where('cuentas.0.descripcion', 'Efectivo')
            ->has('entidades', 1)
            ->where('siguientesNumeros.INGRESO', '1-0000001')
            ->where('siguientesNumeros.EGRESO', '2-0000001')
            ->where('siguientesNumeros.TRASPASO', '3-0000001'));
});
