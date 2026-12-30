<?php

// Estado de Cuenta: deudas por cobrar, sus cobros (tabla intermedia), el reporte por mes, las cuentas elegidas, los permisos y las descargas

use App\Models\CobroPartida;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\CuentaEstadoCuenta;
use App\Models\Entidad;
use App\Models\Gestion;
use App\Models\PartidaPorCobrar;
use App\Models\Personal;
use App\Models\Usuario;
use Database\Seeders\PlanCuentasSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

const CLIENTES = '1010201002';
const BANCO = '1010102001';
const INGRESO = '4010102101';

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class, PlanCuentasSeeder::class]);
    $this->contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    $this->travelTo(Carbon::parse('2026-07-10 10:00:00'));
    $this->entidad = Entidad::factory()->create(['razon_social' => 'ELMER CHOQUE']);
    $this->clientes = Cuenta::where('codigo_cuenta', CLIENTES)->value('id');
    $this->actingAs($this->contador);
});

// Guarda un asiento con líneas [código, debe, haber]
function asientoCobrar($cf3j_prueba, string $cf3j_fecha, array $cf3j_lineas, array $cf3j_cambios = []): Comprobante
{
    static $cf3j_correlativo = 0;
    $cf3j_dia = Carbon::parse($cf3j_fecha);
    $cf3j_comprobante = Comprobante::create([
        'tipo_comprobante' => 'TRASPASO', 'clase_asiento' => 'NORMAL', 'fecha' => $cf3j_fecha, 'gestion' => $cf3j_dia->year, 'mes' => $cf3j_dia->month,
        'numero_correlativo' => ++$cf3j_correlativo, 'entidad_id' => $cf3j_prueba->entidad->id, 'usuario_id' => $cf3j_prueba->contador->id,
        'moneda' => 'BOB', 'glosa_general' => 'Alquiler del stand 14', 'estado' => 'VIGENTE', ...$cf3j_cambios,
    ]);
    foreach ($cf3j_lineas as $cf3j_orden => [$cf3j_codigo, $cf3j_debe, $cf3j_haber]) {
        $cf3j_comprobante->detalles()->create(['cuenta_id' => Cuenta::where('codigo_cuenta', $cf3j_codigo)->value('id'), 'orden' => $cf3j_orden + 1, 'debe' => $cf3j_debe, 'haber' => $cf3j_haber]);
    }

    return $cf3j_comprobante;
}

// Comprobante que crea una deuda (cuenta al debe) y comprobante que la cobra (cuenta al haber)
function ventaACredito($cf3j_prueba, string $cf3j_fecha, $cf3j_monto, array $cf3j_cambios = []): Comprobante
{
    return asientoCobrar($cf3j_prueba, $cf3j_fecha, [[CLIENTES, $cf3j_monto, 0], [INGRESO, 0, $cf3j_monto]], $cf3j_cambios);
}

function cobroDeCliente($cf3j_prueba, string $cf3j_fecha, $cf3j_monto, array $cf3j_cambios = []): Comprobante
{
    return asientoCobrar($cf3j_prueba, $cf3j_fecha, [[BANCO, $cf3j_monto, 0], [CLIENTES, 0, $cf3j_monto]], ['tipo_comprobante' => 'INGRESO', ...$cf3j_cambios]);
}

// Datos que envía el formulario de una deuda
function datosDeuda($cf3j_prueba, ?Comprobante $cf3j_comprobante, string $cf3j_monto, array $cf3j_cambios = []): array
{
    return [
        'comprobante_id' => $cf3j_comprobante?->id, 'cuenta_id' => $cf3j_prueba->clientes,
        'monto' => $cf3j_monto, 'observaciones' => '', ...$cf3j_cambios,
    ];
}

function registrarDeuda($cf3j_prueba, ?Comprobante $cf3j_comprobante, string $cf3j_monto, array $cf3j_cambios = []): PartidaPorCobrar
{
    $cf3j_prueba->post(route('partidas.store'), datosDeuda($cf3j_prueba, $cf3j_comprobante, $cf3j_monto, $cf3j_cambios))->assertSessionHasNoErrors()->assertRedirect();

    return PartidaPorCobrar::latest('id')->first();
}

// Relaciona un comprobante con deudas: [id de la deuda => monto]
function cobrar($cf3j_prueba, Comprobante $cf3j_comprobante, array $cf3j_montos)
{
    return $cf3j_prueba->post(route('partidas.cobros.store'), [
        'comprobante_id' => $cf3j_comprobante->id,
        'cobros' => array_map(fn ($cf3j_id, $cf3j_monto) => ['partida_id' => $cf3j_id, 'monto' => $cf3j_monto], array_keys($cf3j_montos), $cf3j_montos),
    ]);
}

// Saldos por nombre de la cuenta de clientes en un mes
function saldosDelMes($cf3j_prueba, int $cf3j_mes, int $cf3j_gestion = 2026): array
{
    $cf3j_bloques = $cf3j_prueba->get(route('reportes.estado_cuenta', ['gestion' => $cf3j_gestion, 'mes' => $cf3j_mes]))->assertOk()->inertiaProps('bloques');

    return collect(collect($cf3j_bloques)->firstWhere('codigo', CLIENTES)['filas'])->pluck('saldo', 'id')->all();
}

test('una deuda cobrada en partes muestra en cada mes lo que faltaba al cierre', function () {
    $cf3j_deuda = registrarDeuda($this, ventaACredito($this, '2026-03-05', 1000), '1000');
    cobrar($this, cobroDeCliente($this, '2026-04-10', 300), [$cf3j_deuda->id => '300'])->assertSessionHasNoErrors();
    cobrar($this, cobroDeCliente($this, '2026-06-30', 700), [$cf3j_deuda->id => '700.00'])->assertSessionHasNoErrors();

    expect(saldosDelMes($this, 2))->toBe([])
        ->and(saldosDelMes($this, 3))->toBe([$cf3j_deuda->id => '1,000.00'])
        ->and(saldosDelMes($this, 4))->toBe([$cf3j_deuda->id => '700.00'])
        ->and(saldosDelMes($this, 5))->toBe([$cf3j_deuda->id => '700.00'])
        ->and(saldosDelMes($this, 6))->toBe([]);
});

test('un pago se reparte entre varias deudas y el total coincide con el Libro Mayor', function () {
    $cf3j_primera = registrarDeuda($this, ventaACredito($this, '2026-02-01', '100.10'), '100.10');
    $cf3j_segunda = registrarDeuda($this, ventaACredito($this, '2026-03-01', '200.20'), '200.20');
    cobrar($this, cobroDeCliente($this, '2026-05-01', '250.00'), [$cf3j_primera->id => '100.10', $cf3j_segunda->id => '149.90'])->assertSessionHasNoErrors();

    $this->get(route('reportes.estado_cuenta', ['mes' => 5]))->assertInertia(fn (Assert $page) => $page->component('reportes/EstadoCuenta')
        ->where('descripcion', 'Al 31 de Mayo de 2026')->has('bloques', 3)->where('sinEnlazar', 0)->where('avisos', [])
        ->where('bloques.0.total', '50.30')->where('bloques.0.mayor', '50.30')->where('bloques.0.diferencia', null));
});

test('el reporte avisa la diferencia con el Mayor y lo que falta enlazar', function () {
    $cf3j_venta = ventaACredito($this, '2026-02-01', 500);
    $this->get(route('reportes.estado_cuenta', ['mes' => 2]))->assertInertia(fn (Assert $page) => $page->where('bloques.0.diferencia', '-500.00')->where('sinEnlazar', 1));
    $this->get(route('partidas.pendientes'))->assertInertia(fn (Assert $page) => $page->component('partidas/Pendientes')
        ->has('movimientos.data', 1)->where('movimientos.data.0.por_registrar', '500.00')->where('movimientos.data.0.por_cobrar', null));

    registrarDeuda($this, $cf3j_venta, '500');
    $this->get(route('reportes.estado_cuenta', ['mes' => 2]))->assertInertia(fn (Assert $page) => $page->where('bloques.0.diferencia', null)->where('sinEnlazar', 0));
});

test('la deuda no supera lo que su comprobante tiene al debe', function () {
    $cf3j_venta = ventaACredito($this, '2026-02-01', 500);
    registrarDeuda($this, $cf3j_venta, '400');
    $this->post(route('partidas.store'), datosDeuda($this, $cf3j_venta, '100.01'))->assertSessionHasErrors('monto');
    $cf3j_segunda = registrarDeuda($this, $cf3j_venta, '100');

    // Al editar, lo que ya usa la propia deuda sigue disponible para ella
    $this->put(route('partidas.update', $cf3j_segunda), datosDeuda($this, $cf3j_venta, '100.01'))->assertSessionHasErrors('monto');
    $this->put(route('partidas.update', $cf3j_segunda), datosDeuda($this, $cf3j_venta, '90', ['observaciones' => 'Pagará en agosto']))->assertSessionHasNoErrors();
    expect($cf3j_segunda->refresh()->monto)->toBe('90.00')->and($cf3j_segunda->observaciones)->toBe('Pagará en agosto');
});

test('un cobro no supera el saldo, ni el comprobante, ni se adelanta a la deuda', function () {
    $cf3j_deuda = registrarDeuda($this, ventaACredito($this, '2026-03-05', 100), '100');
    $cf3j_cobro = cobroDeCliente($this, '2026-04-01', 150);
    cobrar($this, $cf3j_cobro, [$cf3j_deuda->id => '100.01'])->assertSessionHasErrors('cobros');
    cobrar($this, $cf3j_cobro, [$cf3j_deuda->id => '0'])->assertSessionHasErrors('cobros.0.monto');
    cobrar($this, cobroDeCliente($this, '2026-04-01', 50), [$cf3j_deuda->id => '60'])->assertSessionHasErrors('cobros');
    cobrar($this, cobroDeCliente($this, '2026-03-04', 100), [$cf3j_deuda->id => '100'])->assertSessionHasErrors('cobros');
    cobrar($this, ventaACredito($this, '2026-04-01', 100), [$cf3j_deuda->id => '100'])->assertSessionHasErrors('cobros');
    expect(CobroPartida::count())->toBe(0);

    // Dos partes del mismo comprobante se suman en un solo cobro
    cobrar($this, $cf3j_cobro, [$cf3j_deuda->id => '40'])->assertSessionHasNoErrors();
    cobrar($this, $cf3j_cobro, [$cf3j_deuda->id => '60'])->assertSessionHasNoErrors();
    expect(CobroPartida::pluck('monto')->all())->toBe(['100.00']);
});

test('un comprobante anulado deja de contar y se avisa el cobro que quedó sin deuda', function () {
    $cf3j_venta = ventaACredito($this, '2026-03-05', 100);
    $cf3j_deuda = registrarDeuda($this, $cf3j_venta, '100');
    $cf3j_cobro = cobroDeCliente($this, '2026-04-01', 100);
    cobrar($this, $cf3j_cobro, [$cf3j_deuda->id => '100']);
    expect(saldosDelMes($this, 4))->toBe([]);

    // Se anula el cobro: la deuda vuelve a estar pendiente
    $cf3j_cobro->update(['estado' => 'ANULADO']);
    expect(saldosDelMes($this, 4))->toBe([$cf3j_deuda->id => '100.00']);

    // Se anula la venta: la deuda ya no sale y un cobro vigente queda sin deuda
    $cf3j_cobro->update(['estado' => 'VIGENTE']);
    $cf3j_venta->update(['estado' => 'ANULADO']);
    expect(saldosDelMes($this, 3))->toBe([]);
    $this->get(route('reportes.estado_cuenta'))->assertInertia(fn (Assert $page) => $page->has('avisos', 1)
        ->where('avisos.0', fn (string $cf3j_aviso) => str_contains($cf3j_aviso, $cf3j_cobro->numeroFormateado())));
    $this->get(route('partidas.index', ['estado' => 'anuladas']))->assertInertia(fn (Assert $page) => $page->has('partidas.data', 1)->where('partidas.data.0.editable', false));
});

test('avisa si un comprobante se editó y ya no respalda su deuda o su cobro', function () {
    $cf3j_venta = ventaACredito($this, '2026-03-05', 100);
    $cf3j_deuda = registrarDeuda($this, $cf3j_venta, '100');
    $cf3j_cobro = cobroDeCliente($this, '2026-04-01', 100);
    cobrar($this, $cf3j_cobro, [$cf3j_deuda->id => '100']);
    $cf3j_venta->detalles()->update(['cuenta_id' => Cuenta::where('codigo_cuenta', BANCO)->value('id')]);
    $cf3j_cobro->detalles()->where('cuenta_id', $this->clientes)->update(['haber' => 80]);

    $this->get(route('reportes.estado_cuenta'))->assertInertia(fn (Assert $page) => $page->has('avisos', 2)
        ->where('avisos.0', fn (string $cf3j_aviso) => str_contains($cf3j_aviso, $cf3j_venta->numeroFormateado()))
        ->where('avisos.1', fn (string $cf3j_aviso) => str_contains($cf3j_aviso, $cf3j_cobro->numeroFormateado())));
});

test('una deuda con cobros no se elimina hasta quitarlos', function () {
    $cf3j_deuda = registrarDeuda($this, ventaACredito($this, '2026-03-05', 100), '100');
    cobrar($this, cobroDeCliente($this, '2026-04-01', 30), [$cf3j_deuda->id => '30']);

    $this->delete(route('partidas.destroy', $cf3j_deuda));
    expect(PartidaPorCobrar::count())->toBe(1);
    $this->put(route('partidas.update', $cf3j_deuda), datosDeuda($this, null, '20'))->assertSessionHasErrors('monto');

    $this->delete(route('partidas.cobros.destroy', CobroPartida::first()));
    $this->delete(route('partidas.destroy', $cf3j_deuda))->assertRedirect(route('partidas.index'));
    expect(PartidaPorCobrar::count())->toBe(0)->and(Comprobante::count())->toBe(2);
});

test('una deuda solo se registra desde su comprobante y siempre es de su razón social', function () {
    $this->post(route('partidas.store'), datosDeuda($this, null, '10', ['documento' => 'CT', 'fecha' => '2023-01-01']))->assertSessionHasErrors('comprobante_id');
    $this->get('/partidas/create')->assertNotFound();
    expect(PartidaPorCobrar::count())->toBe(0);

    // Lo que se envíe de más (otro deudor, otro detalle) se ignora
    $cf3j_personal = Personal::factory()->create(['nombres' => 'Loyda', 'apellidos' => 'Abasto']);
    $cf3j_deEntidad = ventaACredito($this, '2026-01-01', 10);
    $this->get(route('partidas.enlazar', $cf3j_deEntidad))->assertInertia(fn (Assert $page) => $page
        ->where('comprobante.destinatario', ['tipo' => 'entidad', 'nombre' => 'ELMER CHOQUE'])->missing('entidades')->missing('personal'));
    $cf3j_deuda = registrarDeuda($this, $cf3j_deEntidad, '10', ['personal_id' => $cf3j_personal->id, 'detalle' => 'Otro']);
    expect($cf3j_deuda->nombreDeudor())->toBe('ELMER CHOQUE')->and($cf3j_deuda->observaciones)->toBeNull()->and($cf3j_deuda->textoDocumento())->toBe('CT 01/01/26');

    $cf3j_dePersonal = ventaACredito($this, '2026-01-02', 10, ['entidad_id' => null, 'personal_id' => $cf3j_personal->id]);
    $this->get(route('partidas.enlazar', $cf3j_dePersonal))->assertInertia(fn (Assert $page) => $page->where('comprobante.destinatario.tipo', 'personal'));
    expect(registrarDeuda($this, $cf3j_dePersonal, '10')->nombreDeudor())->toBe($cf3j_personal->nombre_completo);
});

test('el detalle es siempre la glosa del comprobante y las observaciones llevan solo letras y puntuación', function () {
    $cf3j_venta = ventaACredito($this, '2026-03-05', 100);
    foreach (['Pagará el 15', 'a@b', str_repeat('a', 251)] as $cf3j_invalida) {
        $this->post(route('partidas.store'), datosDeuda($this, $cf3j_venta, '100', ['observaciones' => $cf3j_invalida]))->assertSessionHasErrors('observaciones');
    }
    $cf3j_deuda = registrarDeuda($this, $cf3j_venta, '100', ['observaciones' => 'Pagará en agosto, según acordó (por teléfono).']);
    expect($cf3j_deuda->observaciones)->toBe('Pagará en agosto, según acordó (por teléfono).');
    expect(registrarDeuda($this, ventaACredito($this, '2026-04-05', 5), '5', ['observaciones' => str_repeat('ñ', 250)])->observaciones)->toHaveLength(250);

    // Corregir la glosa del comprobante se ve en el reporte y en la búsqueda
    $cf3j_venta->update(['glosa_general' => 'Alquiler del pabellón Cóndor']);
    $this->get(route('reportes.estado_cuenta', ['mes' => 3]))->assertInertia(fn (Assert $page) => $page->where('bloques.0.filas.0.detalle', 'Alquiler del pabellón Cóndor'));
    $this->get(route('partidas.index', ['buscar' => 'Cóndor']))->assertInertia(fn (Assert $page) => $page->has('partidas.data', 1)->where('partidas.data.0.detalle', 'Alquiler del pabellón Cóndor'));
});

test('la apertura, el cierre y los dólares no crean deudas', function (array $cf3j_cambios) {
    $cf3j_asiento = ventaACredito($this, '2026-01-01', 500, $cf3j_cambios);
    $this->post(route('partidas.store'), datosDeuda($this, $cf3j_asiento, '500'))->assertSessionHasErrors('comprobante_id');
    $this->get(route('partidas.enlazar', $cf3j_asiento))->assertRedirect(route('partidas.index'));
    $this->get(route('partidas.pendientes'))->assertInertia(fn (Assert $page) => $page->has('movimientos.data', 0));
    $this->get(route('comprobantes.show', $cf3j_asiento))->assertInertia(fn (Assert $page) => $page->where('porCobrar', null));
})->with([[['clase_asiento' => 'APERTURA']], [['clase_asiento' => 'CIERRE']], [['moneda' => 'USD']]]);

test('en una gestión cerrada no cambian sus deudas ni sus cobros, pero la deuda se cobra en la siguiente', function () {
    $cf3j_deuda = registrarDeuda($this, ventaACredito($this, '2025-12-05', 100), '100');
    $cf3j_cobro = cobroDeCliente($this, '2025-12-20', 30);
    cobrar($this, $cf3j_cobro, [$cf3j_deuda->id => '30']);
    Gestion::delAnio(2025)->update(['estado' => 'CERRADA']);

    $this->put(route('partidas.update', $cf3j_deuda), datosDeuda($this, null, '90'));
    $this->delete(route('partidas.cobros.destroy', CobroPartida::first()));
    $this->delete(route('partidas.destroy', $cf3j_deuda));
    $this->post(route('partidas.store'), datosDeuda($this, ventaACredito($this, '2025-12-21', 10), '10'))->assertSessionHasErrors('comprobante_id');
    expect($cf3j_deuda->refresh()->monto)->toBe('100.00')->and(CobroPartida::count())->toBe(1);

    cobrar($this, cobroDeCliente($this, '2026-02-01', 70), [$cf3j_deuda->id => '70'])->assertSessionHasNoErrors();
    expect(saldosDelMes($this, 12, 2025))->toBe([$cf3j_deuda->id => '70.00'])->and(saldosDelMes($this, 2))->toBe([]);
});

test('la ficha del comprobante avisa lo que falta relacionar y propone primero las deudas de la misma persona', function () {
    $cf3j_venta = ventaACredito($this, '2026-03-05', 100);
    $this->get(route('comprobantes.show', $cf3j_venta))->assertInertia(fn (Assert $page) => $page->where('porCobrar', ['deuda' => true, 'cobro' => false]));

    $cf3j_otro = Entidad::factory()->create();
    $cf3j_ajena = registrarDeuda($this, ventaACredito($this, '2026-02-01', 50, ['entidad_id' => $cf3j_otro->id]), '50');
    $cf3j_propia = registrarDeuda($this, $cf3j_venta, '100');
    $this->get(route('comprobantes.show', $cf3j_venta))->assertInertia(fn (Assert $page) => $page->where('porCobrar', ['deuda' => false, 'cobro' => false]));

    $cf3j_cobro = cobroDeCliente($this, '2026-04-01', 100);
    $this->get(route('comprobantes.show', $cf3j_cobro))->assertInertia(fn (Assert $page) => $page->where('porCobrar', ['deuda' => false, 'cobro' => true]));
    $this->get(route('partidas.enlazar', $cf3j_cobro))->assertInertia(fn (Assert $page) => $page->component('partidas/Enlazar')
        ->where('movimientos.0.por_cobrar', '100.00')->where('movimientos.0.deudas.0.id', $cf3j_propia->id)->where('movimientos.0.deudas.1.id', $cf3j_ajena->id));
    $this->get(route('partidas.show', $cf3j_propia))->assertInertia(fn (Assert $page) => $page->component('partidas/Show')->has('candidatos', 1)->where('candidatos.0.disponible', '100.00'));

    // Un comprobante sin cuentas del reporte no muestra nada
    $this->get(route('comprobantes.show', asientoCobrar($this, '2026-04-02', [[BANCO, 5, 0], [INGRESO, 0, 5]])))->assertInertia(fn (Assert $page) => $page->where('porCobrar', null));
});

test('el listado filtra por estado, cuenta y nombre', function () {
    $cf3j_personal = Personal::factory()->create(['nombres' => 'Loyda', 'apellidos' => 'Abasto']);
    $cf3j_pagada = registrarDeuda($this, ventaACredito($this, '2026-03-05', 100), '100');
    $cf3j_pendiente = registrarDeuda($this, ventaACredito($this, '2026-03-06', 100, ['entidad_id' => null, 'personal_id' => $cf3j_personal->id]), '100');
    cobrar($this, cobroDeCliente($this, '2026-04-01', 100), [$cf3j_pagada->id => '100']);
    $cf3j_ids = fn (array $cf3j_filtros) => collect($this->get(route('partidas.index', $cf3j_filtros))->assertOk()->inertiaProps('partidas.data'))->pluck('id')->all();

    expect($cf3j_ids([]))->toBe([$cf3j_pendiente->id])
        ->and($cf3j_ids(['estado' => 'cobradas']))->toBe([$cf3j_pagada->id])
        ->and($cf3j_ids(['estado' => 'todas']))->toHaveCount(2)
        ->and($cf3j_ids(['estado' => 'todas', 'buscar' => 'loyda']))->toBe([$cf3j_pendiente->id])
        ->and($cf3j_ids(['estado' => 'todas', 'cuenta' => '1']))->toBe([])
        ->and($cf3j_ids(['buscar' => ['x']]))->toHaveCount(1);
    $this->get(route('partidas.edit', $cf3j_pendiente))->assertInertia(fn (Assert $page) => $page->where('partida.deudor_tipo', 'personal'));
});

test('el contador elige las cuentas y se le avisa si quita una con deudas', function () {
    $cf3j_documentos = Cuenta::where('codigo_cuenta', '1010202001')->value('id');
    $cf3j_guardar = fn (array $cf3j_cuentas, bool $cf3j_confirmado = false) => $this->put(route('reportes.estado_cuenta.cuentas'), ['cuentas' => $cf3j_cuentas, 'confirmado' => $cf3j_confirmado, 'mes' => 3]);
    registrarDeuda($this, ventaACredito($this, '2026-03-05', 100), '100');

    $this->get(route('reportes.estado_cuenta'))->assertInertia(fn (Assert $page) => $page
        ->where('cuentas', fn ($cf3j_cuentas) => $cf3j_cuentas->pluck('codigo')->all() === CuentaEstadoCuenta::CODIGOS_INICIALES)
        ->where('elegibles', fn ($cf3j_cuentas) => $cf3j_cuentas->pluck('codigo')->all() === ['1010201001', '1010201002', '1010201003', '1010202001', '1010205001', '1010211001', '1010219001', '1020101001']));

    $cf3j_guardar([$this->clientes, $cf3j_documentos])->assertSessionHasNoErrors()->assertRedirect(route('reportes.estado_cuenta', ['mes' => 3]));
    expect(CuentaEstadoCuenta::ids())->toBe([$this->clientes, $cf3j_documentos]);

    $cf3j_guardar([$cf3j_documentos])->assertSessionHasErrors('confirmacion');
    $cf3j_guardar([$cf3j_documentos], true)->assertSessionHasNoErrors();
    expect(CuentaEstadoCuenta::ids())->toBe([$cf3j_documentos])->and(PartidaPorCobrar::count())->toBe(1);

    $cf3j_guardar([])->assertSessionHasErrors('cuentas');
    $cf3j_guardar([Cuenta::where('codigo_cuenta', '1020113001')->value('id')])->assertSessionHasErrors('cuentas.0');
    $cf3j_guardar([Cuenta::where('codigo_cuenta', BANCO)->value('id')])->assertSessionHasErrors('cuentas.0');
});

test('se emite solo con las cuentas marcadas y los filtros inválidos usan el mes actual', function () {
    $this->get(route('reportes.estado_cuenta', ['cuentas' => (string) $this->clientes]))->assertInertia(fn (Assert $page) => $page->has('bloques', 1)->has('cuentas', 3));
    foreach ([['mes' => '12'], ['mes' => 'x'], ['gestion' => '2019'], ['cuentas' => 'x,999999'], ['cuentas' => ['1']], ['mes' => ['1']]] as $cf3j_filtros) {
        $this->get(route('reportes.estado_cuenta', $cf3j_filtros))->assertInertia(fn (Assert $page) => $page->where('descripcion', 'Al 31 de Julio de 2026')->has('bloques', 3));
    }
    $this->get(route('reportes.estado_cuenta', ['gestion' => 2025]))->assertInertia(fn (Assert $page) => $page->where('descripcion', 'Al 31 de Diciembre de 2025')->has('meses', 12));
});

test('el Excel y el PDF llevan una tabla por cuenta con saldo', function () {
    $this->get(route('reportes.estado_cuenta.exportar', 'pdf'))->assertOk();
    $this->get(route('reportes.estado_cuenta.exportar', 'xlsx'))->assertOk();
    $cf3j_deuda = registrarDeuda($this, ventaACredito($this, '2026-03-05', '2200.50'), '2200.50');
    $this->put(route('partidas.update', $cf3j_deuda), datosDeuda($this, null, '2200.50', ['observaciones' => 'En cobranza']))->assertSessionHasNoErrors();

    $cf3j_pdf = $this->get(route('reportes.estado_cuenta.exportar', ['formato' => 'pdf', 'mes' => 3]))->assertDownload('estado-de-cuenta-2026-03.pdf');
    expect(substr($cf3j_pdf->getContent(), 0, 4))->toBe('%PDF');

    $cf3j_respuesta = $this->get(route('reportes.estado_cuenta.exportar', ['formato' => 'xlsx', 'mes' => 3]))->assertDownload('estado-de-cuenta-2026-03.xlsx');
    $cf3j_archivo = tempnam(sys_get_temp_dir(), 'estado');
    file_put_contents($cf3j_archivo, $cf3j_respuesta->streamedContent());
    $cf3j_hoja = IOFactory::createReader('Xlsx')->load($cf3j_archivo)->getActiveSheet();
    unlink($cf3j_archivo);

    expect($cf3j_hoja->getCell('A6')->getValue())->toBe('CUENTAS POR COBRAR CLIENTES')
        ->and($cf3j_hoja->getCell('A7')->getValue())->toBe('al 31 de Marzo de 2026')
        ->and($cf3j_hoja->rangeToArray('A9:E9')[0])->toEqual(['CT 05/03/26', 'ELMER CHOQUE', 'Alquiler del stand 14', '2,200.50', 'En cobranza'])
        ->and($cf3j_hoja->getCell('D10')->getValue())->toEqual(2200.5)
        ->and($cf3j_hoja->getCell('A13')->getValue())->toBeNull();
});

test('cada acción exige su permiso', function () {
    $cf3j_venta = ventaACredito($this, '2026-03-05', 100);
    $cf3j_deuda = registrarDeuda($this, $cf3j_venta, '50');
    $cf3j_cobro = cobroDeCliente($this, '2026-04-01', 100);
    cobrar($this, $cf3j_cobro, [$cf3j_deuda->id => '10']);
    $cf3j_rol = Role::create(['name' => 'CONSULTA']);
    $this->actingAs(Usuario::factory()->create()->assignRole($cf3j_rol));

    foreach ([
        ['get', route('partidas.index')], ['get', route('partidas.show', $cf3j_deuda)], ['get', route('partidas.pendientes')],
        ['post', route('partidas.store')], ['get', route('partidas.edit', $cf3j_deuda)], ['put', route('partidas.update', $cf3j_deuda)], ['delete', route('partidas.destroy', $cf3j_deuda)],
        ['get', route('partidas.enlazar', $cf3j_venta)], ['post', route('partidas.cobros.store')], ['delete', route('partidas.cobros.destroy', CobroPartida::first())],
        ['get', route('reportes.estado_cuenta')], ['put', route('reportes.estado_cuenta.cuentas')], ['get', route('reportes.estado_cuenta.exportar', 'pdf')],
    ] as [$cf3j_metodo, $cf3j_url]) {
        $this->{$cf3j_metodo}($cf3j_url)->assertForbidden();
    }

    $cf3j_rol->givePermissionTo('reportes.estado_cuenta', 'partidas.ver', 'comprobantes.ver');
    $this->get(route('reportes.estado_cuenta'))->assertOk();
    $this->get(route('reportes.estado_cuenta.exportar', 'pdf'))->assertForbidden();
    $this->put(route('reportes.estado_cuenta.cuentas'))->assertForbidden();
    $this->get(route('partidas.show', $cf3j_deuda))->assertInertia(fn (Assert $page) => $page->where('candidatos', null));
    $this->get(route('comprobantes.show', $cf3j_cobro))->assertInertia(fn (Assert $page) => $page->where('porCobrar', null));
});

test('una cuenta con deudas no se elimina; una elegida sin usar sí, y sale de la lista', function () {
    $cf3j_administrador = Usuario::where('email', 'admin@campoferial3dejulio.com')->first();
    $cf3j_deuda = registrarDeuda($this, ventaACredito($this, '2026-03-05', 10), '10');
    $cf3j_documentos = Cuenta::where('codigo_cuenta', '1010202001')->first();
    $this->put(route('reportes.estado_cuenta.cuentas'), ['cuentas' => [$this->clientes, $cf3j_documentos->id]]);

    $this->actingAs($cf3j_administrador)->delete(route('plan_cuentas.destroy', $this->clientes));
    $this->delete(route('plan_cuentas.destroy', $cf3j_documentos));
    expect(Cuenta::find($cf3j_deuda->cuenta_id))->not->toBeNull()->and(Cuenta::find($cf3j_documentos->id))->toBeNull()
        ->and(CuentaEstadoCuenta::ids())->toBe([$this->clientes]);
});
