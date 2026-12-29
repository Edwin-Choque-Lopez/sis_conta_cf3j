<?php

// Reportes: Libro Diario (orden, totales en centavos, filtros, anulados, dólares, permisos, Excel y PDF)

use App\Exports\LibroDiarioExportador;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\DetalleComprobante;
use App\Models\Entidad;
use App\Models\Usuario;
use App\Reportes\LibroDiario;
use App\Reportes\LibroMayor;
use App\Reportes\Periodo;
use App\Reportes\SaldosCuentas;
use App\Reportes\SumasYSaldos;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class]);
    $this->contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    $this->travelTo(Carbon::parse('2026-07-10 10:00:00'));

    $this->caja = Cuenta::create(['codigo_cuenta' => '101', 'nombre_cuenta' => 'CAJA', 'nivel' => 2, 'acepta_movimiento' => true, 'estado' => true]);
    $this->banco = Cuenta::create(['codigo_cuenta' => '102', 'nombre_cuenta' => 'BANCO', 'nivel' => 2, 'acepta_movimiento' => true, 'estado' => true]);
    $this->entidad = Entidad::factory()->create(['razon_social' => 'FERIA SUR']);
});

// Guarda un asiento de dos líneas (caja al debe, banco al haber)
function asientoDiario($cf3j_prueba, string $cf3j_fecha, string $cf3j_monto, array $cf3j_cambios = []): Comprobante
{
    static $cf3j_correlativo = 0;
    $cf3j_dia = Carbon::parse($cf3j_fecha);

    $cf3j_comprobante = Comprobante::create([
        'tipo_comprobante' => 'INGRESO', 'clase_asiento' => 'NORMAL', 'fecha' => $cf3j_fecha, 'gestion' => $cf3j_dia->year, 'mes' => $cf3j_dia->month,
        'numero_correlativo' => ++$cf3j_correlativo, 'entidad_id' => $cf3j_prueba->entidad->id, 'usuario_id' => $cf3j_prueba->contador->id,
        'moneda' => 'BOB', 'glosa_general' => 'Cobro de alquiler de stands', 'estado' => 'VIGENTE', ...$cf3j_cambios,
    ]);
    $cf3j_comprobante->detalles()->createMany([
        ['cuenta_id' => $cf3j_prueba->caja->id, 'orden' => 1, 'glosa_linea' => '=1+1 no es fórmula', 'debe' => $cf3j_monto, 'haber' => 0],
        ['cuenta_id' => $cf3j_prueba->banco->id, 'orden' => 2, 'debe' => 0, 'haber' => $cf3j_monto],
    ]);

    return $cf3j_comprobante;
}

// Fechas que abarcan toda la gestión 2026
const ANIO_2026 = ['desde' => '2026-01-01', 'hasta' => '2026-12-31'];

// Hoja del Excel descargado
function hojaDiario($cf3j_prueba, array $cf3j_filtros = [])
{
    $cf3j_respuesta = $cf3j_prueba->actingAs($cf3j_prueba->contador)->get(route('reportes.libro_diario.exportar', ['formato' => 'xlsx', ...$cf3j_filtros]))->assertOk();
    $cf3j_archivo = tempnam(sys_get_temp_dir(), 'diario');
    file_put_contents($cf3j_archivo, $cf3j_respuesta->streamedContent());
    $cf3j_hoja = IOFactory::createReader('Xlsx')->load($cf3j_archivo)->getActiveSheet();
    unlink($cf3j_archivo);

    return $cf3j_hoja;
}

test('muestra los asientos en orden de fecha con totales exactos', function () {
    asientoDiario($this, '2026-03-05', '0.20');
    asientoDiario($this, '2026-02-01', '0.10');

    $this->actingAs($this->contador)->get(route('reportes.libro_diario', ANIO_2026))
        ->assertInertia(fn (Assert $page) => $page->component('reportes/LibroDiario')
            ->where('asientos.data.0.fecha', '01/02/2026')
            ->where('asientos.data.1.fecha', '05/03/2026')
            ->where('asientos.data.1.lineas.0.debe', '0.20')
            ->where('asientos.data.1.lineas.0.haber', '')
            ->where('asientos.data.1.lineas.1.codigo', '102')
            ->where('totales.asientos', 2)
            ->where('totales.debe', '0.30')
            ->where('totales.haber', '0.30')
            ->where('totales.cuadra', true)
            ->where('descripcion', 'Del 01/01/2026 al 31/12/2026'));
});

test('en la misma fecha va primero la apertura, después el orden del Nro. Doc. y al final el cierre', function () {
    foreach ([['TRASPASO', 'CIERRE'], ['EGRESO', 'NORMAL'], ['INGRESO', 'NORMAL'], ['TRASPASO', 'APERTURA']] as [$cf3j_tipo, $cf3j_clase]) {
        asientoDiario($this, '2026-01-01', '10', ['tipo_comprobante' => $cf3j_tipo, 'clase_asiento' => $cf3j_clase]);
    }

    $cf3j_asientos = $this->actingAs($this->contador)->get(route('reportes.libro_diario', ANIO_2026))->inertiaProps('asientos.data');

    expect(array_column($cf3j_asientos, 'clase'))->toBe(['Apertura', null, null, 'Cierre'])
        ->and(array_column($cf3j_asientos, 'tipo_comprobante'))->toBe(['TRASPASO', 'INGRESO', 'EGRESO', 'TRASPASO']);
});

test('los totales son de todo el período y no solo de la página', function () {
    foreach (range(1, 21) as $cf3j_vez) {
        asientoDiario($this, '2026-05-01', '1.01');
    }

    $this->actingAs($this->contador)->get(route('reportes.libro_diario', ANIO_2026))
        ->assertInertia(fn (Assert $page) => $page->has('asientos.data', 20)->where('totales.asientos', 21)->where('totales.debe', '21.21'));
});

test('por defecto muestra el mes actual y admite cualquier rango de fechas, con sus extremos', function () {
    asientoDiario($this, '2025-12-31', '1');
    asientoDiario($this, '2026-04-04', '10');
    asientoDiario($this, '2026-04-05', '100');
    asientoDiario($this, '2026-05-13', '1000', ['tipo_comprobante' => 'EGRESO']);
    asientoDiario($this, '2026-07-01', '10000');
    asientoDiario($this, '2026-07-10', '20000');

    $cf3j_ver = fn (array $cf3j_filtros = []) => $this->actingAs($this->contador)->get(route('reportes.libro_diario', $cf3j_filtros))->assertOk();
    $cf3j_total = fn (array $cf3j_filtros) => $cf3j_ver($cf3j_filtros)->inertiaProps('totales.debe');

    $cf3j_ver()->assertInertia(fn (Assert $page) => $page->where('totales.debe', '30,000.00')
        ->where('filtros.desde', '2026-07-01')
        ->where('filtros.hasta', '2026-07-31')
        ->where('fechaMinima', '2025-01-01')
        ->where('fechaMaxima', '2026-12-31'));

    expect($cf3j_total(['desde' => '2026-04-05', 'hasta' => '2026-05-13']))->toBe('1,100.00')
        ->and($cf3j_total(['desde' => '2026-05-13', 'hasta' => '2026-04-05']))->toBe('1,100.00') // al revés: se ordenan
        ->and($cf3j_total(['desde' => '2026-04-05', 'hasta' => '2026-05-13', 'tipo' => 'EGRESO']))->toBe('1,000.00')
        ->and($cf3j_total(['desde' => '2025-12-01', 'hasta' => '2025-12-31']))->toBe('1.00')
        ->and($cf3j_total(['desde' => '2025-12-01', 'hasta' => '2026-04-05']))->toBe('110.00') // no mezcla gestiones
        ->and($cf3j_total(['desde' => '2026-04-05', 'hasta' => '2026-02-31']))->toBe('30,000.00') // no existe: mes actual
        ->and($cf3j_total(['desde' => ['x'], 'hasta' => ['x'], 'tipo' => ['x']]))->toBe('30,000.00');
});

test('los anulados solo se muestran si se piden y nunca suman', function () {
    asientoDiario($this, '2026-07-01', '100');
    asientoDiario($this, '2026-07-02', '50', ['estado' => 'ANULADO']);

    $this->actingAs($this->contador)->get(route('reportes.libro_diario'))
        ->assertInertia(fn (Assert $page) => $page->has('asientos.data', 1)->where('totales.anulados', 0));
    $this->get(route('reportes.libro_diario', ['anulados' => 1]))
        ->assertInertia(fn (Assert $page) => $page->has('asientos.data', 2)
            ->where('asientos.data.1.anulado', true)
            ->where('totales.asientos', 1)
            ->where('totales.anulados', 1)
            ->where('totales.debe', '100.00'));

    $cf3j_hoja = hojaDiario($this, ['anulados' => 1]);
    expect($cf3j_hoja->getCell('L8')->getValue())->toBe('Anulado')
        ->and($cf3j_hoja->getCell('J10')->getCalculatedValue())->toEqual(100);
});

test('los comprobantes en dólares no se suman y el reporte lo avisa', function () {
    asientoDiario($this, '2026-07-01', '100');
    $cf3j_dolares = asientoDiario($this, '2026-07-02', '50', ['moneda' => 'USD', 'tipo_cambio' => '11.71']);

    $this->actingAs($this->contador)->get(route('reportes.libro_diario'))
        ->assertInertia(fn (Assert $page) => $page->has('asientos.data', 1)
            ->where('totales.debe', '100.00')
            ->where('aviso', 'No incluye 1 comprobante en dólares: '.$cf3j_dolares->numeroFormateado().'.'));
    $this->get(route('reportes.libro_diario', ['desde' => '2026-06-01', 'hasta' => '2026-06-30']))->assertInertia(fn (Assert $page) => $page->where('aviso', null));

    expect(hojaDiario($this)->getCell('A4')->getValue())->toContain($cf3j_dolares->numeroFormateado());
});

test('el Excel lleva importes numéricos, fechas reales, textos sin fórmulas y el total', function () {
    asientoDiario($this, '2026-07-01', '1234.56');
    asientoDiario($this, '2026-07-02', '0.44');
    $cf3j_hoja = hojaDiario($this);

    expect($cf3j_hoja->rangeToArray('A5:L5')[0])->toBe(array_keys(LibroDiarioExportador::COLUMNAS))
        ->and($cf3j_hoja->getCell('A6')->getFormattedValue())->toBe('01/07/2026')
        ->and($cf3j_hoja->getCell('G6')->getValue())->toBe('101')
        ->and($cf3j_hoja->getCell('I6')->getDataType())->toBe('s')
        ->and($cf3j_hoja->getCell('J6')->getValue())->toBe(1234.56)
        ->and($cf3j_hoja->getCell('J10')->getCalculatedValue())->toEqual(1235)
        ->and($cf3j_hoja->getCell('K10')->getCalculatedValue())->toEqual(1235);
});

test('la cabecera de cada asiento lleva el tipo de cambio y el documento de respaldo que corresponda', function () {
    asientoDiario($this, '2026-07-01', '100', ['tipo_documento' => 'CHEQUE', 'numero_documento' => '123', 'tipo_cambio' => '11.7100']);
    asientoDiario($this, '2026-07-02', '100');

    $this->actingAs($this->contador)->get(route('reportes.libro_diario'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('asientos.data.0.tipo_cambio', '11.71')
            ->where('asientos.data.0.etiqueta_documento', 'N° de cheque')
            ->where('asientos.data.0.numero_documento', '123')
            ->where('asientos.data.1.tipo_cambio', '')
            ->where('asientos.data.1.numero_documento', null));
});

test('el PDF y el Excel se descargan con el período en el nombre, también sin asientos', function () {
    asientoDiario($this, '2026-07-01', '100');
    $this->actingAs($this->contador);

    $cf3j_pdf = $this->get(route('reportes.libro_diario.exportar', ['formato' => 'pdf', 'tipo' => 'INGRESO']));
    $cf3j_pdf->assertOk()->assertDownload('libro-diario-2026-07-01-a-2026-07-31-ingresos.pdf');
    expect(substr($cf3j_pdf->getContent(), 0, 4))->toBe('%PDF');

    $this->get(route('reportes.libro_diario.exportar', ['formato' => 'pdf', 'desde' => '2026-01-01', 'hasta' => '2026-01-31']))->assertOk();
    $this->get(route('reportes.libro_diario.exportar', ['formato' => 'xlsx', 'desde' => '2026-01-01', 'hasta' => '2026-01-31']))->assertDownload('libro-diario-2026-01-01-a-2026-01-31.xlsx');
    $this->get('/reportes/libro-diario/exportar/csv')->assertNotFound();
});

test('cada permiso habilita lo suyo', function () {
    $cf3j_rol = Role::create(['name' => 'CONSULTA']);
    $cf3j_usuario = Usuario::factory()->create()->assignRole($cf3j_rol);

    $this->actingAs($cf3j_usuario)->get('/reportes')->assertNotFound(); // cada reporte se abre desde el menú
    $this->get(route('reportes.libro_diario'))->assertForbidden();

    $cf3j_rol->givePermissionTo('reportes.libro_diario');
    $this->get(route('reportes.libro_diario'))->assertOk();
    $this->get(route('reportes.libro_diario.exportar', 'pdf'))->assertForbidden();
});

test('el mes por defecto termina en su último día', function () {
    $this->travelTo(Carbon::parse('2026-02-10'));

    expect(Periodo::desdeFiltros()->texto())->toBe('Del 01/02/2026 al 28/02/2026')
        ->and(Periodo::desdeFiltros('2020-01-01', '2020-12-31')->texto())->toBe('Del 01/01/2025 al 01/01/2025');
});

test('un período demasiado largo para un PDF vuelve a la pantalla con un aviso', function () {
    $cf3j_comprobante = asientoDiario($this, '2026-07-01', '100');
    $cf3j_linea = ['comprobante_id' => $cf3j_comprobante->id, 'cuenta_id' => $this->caja->id, 'orden' => 3, 'debe' => 0, 'haber' => 0];
    foreach (array_chunk(array_fill(0, LibroDiarioExportador::MAX_FILAS_PDF, $cf3j_linea), 1000) as $cf3j_lote) {
        DetalleComprobante::insert($cf3j_lote);
    }

    $this->actingAs($this->contador)->get(route('reportes.libro_diario.exportar', ['formato' => 'pdf', ...ANIO_2026]))
        ->assertRedirect(route('reportes.libro_diario', ANIO_2026))
        ->assertInertiaFlash('error');
});

test('demasiadas líneas para un Excel vuelven a la pantalla con un aviso', function () {
    $cf3j_comprobante = asientoDiario($this, '2026-07-01', '100');
    $cf3j_linea = ['comprobante_id' => $cf3j_comprobante->id, 'cuenta_id' => $this->caja->id, 'orden' => 3, 'debe' => 0, 'haber' => 0];
    foreach (array_chunk(array_fill(0, LibroDiarioExportador::MAX_LINEAS_EXCEL, $cf3j_linea), 5000) as $cf3j_lote) {
        DetalleComprobante::insert($cf3j_lote);
    }

    foreach (['reportes.libro_diario' => ANIO_2026, 'reportes.libro_mayor' => ['cuenta' => $this->caja->id, ...ANIO_2026]] as $cf3j_ruta => $cf3j_filtros) {
        $this->actingAs($this->contador)->get(route("{$cf3j_ruta}.exportar", ['formato' => 'xlsx', ...$cf3j_filtros]))
            ->assertRedirect(route($cf3j_ruta, $cf3j_filtros))
            ->assertInertiaFlash('error');
    }
});

test('el Excel guarda el resultado del total, sin los anulados, y el borde de cada asiento', function () {
    asientoDiario($this, '2026-02-01', '0.10');
    asientoDiario($this, '2026-02-02', '1234567.89');
    asientoDiario($this, '2026-02-03', '50', ['estado' => 'ANULADO']);

    $cf3j_hoja = hojaDiario($this, [...ANIO_2026, 'anulados' => 1]);
    $cf3j_total = $cf3j_hoja->getCell('J12');

    expect($cf3j_total->getValue())->toStartWith('=SUMIFS(')
        ->and($cf3j_total->getOldCalculatedValue())->toEqual(1234567.99)
        ->and($cf3j_total->getCalculatedValue())->toEqual(1234567.99) // la fórmula da lo mismo
        ->and($cf3j_hoja->getStyle('A6')->getBorders()->getTop()->getBorderStyle())->toBe('thin')
        ->and($cf3j_hoja->getStyle('L8')->getBorders()->getTop()->getBorderStyle())->toBe('thin')
        ->and($cf3j_hoja->getStyle('A7')->getBorders()->getTop()->getBorderStyle())->toBe('none');
});

test('las sumas son exactas al centavo, también con importes muy grandes', function () {
    foreach (range(1, 30) as $cf3j_dia) {
        asientoDiario($this, sprintf('2026-06-%02d', $cf3j_dia), '0.10');
        asientoDiario($this, sprintf('2026-06-%02d', $cf3j_dia), '1.15');
    }
    asientoDiario($this, '2026-06-30', '9999999999999.99');

    $cf3j_esperado = 999999999999999 + 30 * 10 + 30 * 115;
    $cf3j_periodo = Periodo::desdeFiltros('2026-06-15', '2026-06-30');
    $cf3j_mayor = (new LibroMayor($cf3j_periodo, $this->caja))->cuentas()->first();

    expect((new LibroDiario(Periodo::desdeFiltros('2026-06-01', '2026-06-30')))->totales()['debe'])->toBe($cf3j_esperado)
        ->and((new SumasYSaldos(Periodo::desdeInicioDeGestion('2026-06-30')))->totales()['haber'])->toBe($cf3j_esperado)
        ->and((new SaldosCuentas(Periodo::alCorte('2026-06-30')))->movimientos()[$this->banco->id])->toBe(-$cf3j_esperado)
        ->and($cf3j_mayor['anterior'])->toBe(14 * 125)
        ->and($cf3j_mayor['movimientos'])->toBe(33)
        ->and($cf3j_mayor['saldo'])->toBe($cf3j_esperado);
});
