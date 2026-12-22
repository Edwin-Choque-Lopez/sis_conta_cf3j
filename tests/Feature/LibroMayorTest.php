<?php

// Libro Mayor: saldo anterior y acumulado según la naturaleza de la cuenta, filtros, paginación, dólares, permisos, Excel y PDF

use App\Exports\LibroMayorExportador;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\DetalleComprobante;
use App\Models\Entidad;
use App\Models\Usuario;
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

    $cf3j_cuenta = fn (string $cf3j_codigo, string $cf3j_nombre, ?Cuenta $cf3j_padre = null) => Cuenta::create(['codigo_cuenta' => $cf3j_codigo, 'nombre_cuenta' => $cf3j_nombre,
        'nivel' => $cf3j_padre ? 2 : 1, 'cuenta_padre_id' => $cf3j_padre?->id, 'acepta_movimiento' => (bool) $cf3j_padre, 'estado' => true]);
    $this->activo = $cf3j_cuenta('1', 'ACTIVO');
    $this->caja = $cf3j_cuenta('101', 'CAJA', $this->activo);
    $this->banco = $cf3j_cuenta('102', 'BANCO', $this->activo);
    $this->ingresos = $cf3j_cuenta('4', 'INGRESOS');
    $this->multas = $cf3j_cuenta('401', 'MULTAS Y SANCIONES COBRADAS', $this->ingresos);
    $this->entidad = Entidad::factory()->create(['razon_social' => 'UNIVERSIDAD TÉCNICA DE ORURO']);
});

// Guarda un asiento: la primera cuenta al debe y la segunda al haber
function asientoMayor($cf3j_prueba, string $cf3j_fecha, string $cf3j_monto, Cuenta $cf3j_debe, Cuenta $cf3j_haber, array $cf3j_cambios = []): Comprobante
{
    static $cf3j_correlativo = 0;
    $cf3j_dia = Carbon::parse($cf3j_fecha);

    $cf3j_comprobante = Comprobante::create([
        'tipo_comprobante' => 'INGRESO', 'clase_asiento' => 'NORMAL', 'fecha' => $cf3j_fecha, 'gestion' => $cf3j_dia->year, 'mes' => $cf3j_dia->month,
        'numero_correlativo' => ++$cf3j_correlativo, 'entidad_id' => $cf3j_prueba->entidad->id, 'usuario_id' => $cf3j_prueba->contador->id,
        'moneda' => 'BOB', 'glosa_general' => 'Pago total de multa por apertura tardía', 'estado' => 'VIGENTE', ...$cf3j_cambios,
    ]);
    $cf3j_comprobante->detalles()->createMany([
        ['cuenta_id' => $cf3j_debe->id, 'orden' => 1, 'debe' => $cf3j_monto, 'haber' => 0],
        ['cuenta_id' => $cf3j_haber->id, 'orden' => 2, 'glosa_linea' => '=1+1 no es fórmula', 'debe' => 0, 'haber' => $cf3j_monto],
    ]);

    return $cf3j_comprobante;
}

// Página del Libro Mayor con los filtros
function verMayor($cf3j_prueba, array $cf3j_filtros = [])
{
    return $cf3j_prueba->actingAs($cf3j_prueba->contador)->get(route('reportes.libro_mayor', $cf3j_filtros))->assertOk();
}

// Hoja del Excel descargado
function hojaMayor($cf3j_prueba, array $cf3j_filtros = [])
{
    $cf3j_respuesta = $cf3j_prueba->actingAs($cf3j_prueba->contador)->get(route('reportes.libro_mayor.exportar', ['formato' => 'xlsx', ...$cf3j_filtros]))->assertOk();
    $cf3j_archivo = tempnam(sys_get_temp_dir(), 'mayor');
    file_put_contents($cf3j_archivo, $cf3j_respuesta->streamedContent());
    $cf3j_hoja = IOFactory::createReader('Xlsx')->load($cf3j_archivo)->getActiveSheet();
    unlink($cf3j_archivo);

    return $cf3j_hoja;
}

test('una cuenta de ingresos aumenta con el haber y arrastra su saldo anterior', function () {
    asientoMayor($this, '2026-06-30', '2580', $this->caja, $this->multas);
    asientoMayor($this, '2026-07-01', '200.10', $this->caja, $this->multas, ['numero_documento' => '494', 'tipo_documento' => 'CHEQUE', 'tipo_cambio' => '11.8800']);
    asientoMayor($this, '2026-07-02', '50.20', $this->multas, $this->caja, ['numero_documento' => '77', 'tipo_documento' => 'RECIBO']);

    verMayor($this, ['cuenta' => $this->multas->id])->assertInertia(fn (Assert $page) => $page->component('reportes/LibroMayor')
        ->where('descripcion', 'Del 1 de Julio de 2026 al 31 de Julio de 2026')
        ->where('fechaAnterior', '30/06/2026')
        ->where('cuentas.0.codigo', '401')
        ->where('cuentas.0.anterior', '2,580.00')
        ->where('cuentas.0.debe', '50.20')
        ->where('cuentas.0.haber', '200.10')
        ->where('cuentas.0.saldo', '2,729.90')
        ->has('movimientos.data', 2)
        ->where('movimientos.data.0.fecha', '01/07/2026')
        ->where('movimientos.data.0.razon_social', 'UNIVERSIDAD TÉCNICA DE ORURO')
        ->where('movimientos.data.0.documento', '494')
        ->where('movimientos.data.0.tipo_cambio', '11.88')
        ->where('movimientos.data.0.debe', '0.00')
        ->where('movimientos.data.0.saldo', '2,780.10')
        ->where('movimientos.data.1.documento', 'Rec. 77')
        ->where('movimientos.data.1.saldo', '2,729.90'));
});

test('una cuenta de activo aumenta con el debe y su saldo puede ser negativo', function () {
    asientoMayor($this, '2026-07-01', '100', $this->caja, $this->multas);
    asientoMayor($this, '2026-07-02', '150.50', $this->banco, $this->caja);

    verMayor($this, ['cuenta' => $this->caja->id])->assertInertia(fn (Assert $page) => $page
        ->where('movimientos.data.0.saldo', '100.00')
        ->where('movimientos.data.1.saldo', '-50.50')
        ->where('cuentas.0.saldo', '-50.50'));
});

test('el saldo anterior solo cuenta la gestión elegida, sin anulados ni dólares', function () {
    asientoMayor($this, '2025-12-31', '1', $this->caja, $this->multas);
    asientoMayor($this, '2026-01-01', '10', $this->caja, $this->multas, ['clase_asiento' => 'APERTURA']);
    asientoMayor($this, '2026-03-01', '100', $this->caja, $this->multas, ['estado' => 'ANULADO']);
    $cf3j_dolares = asientoMayor($this, '2026-03-02', '1000', $this->caja, $this->multas, ['moneda' => 'USD', 'tipo_cambio' => '6.96']);

    verMayor($this, ['cuenta' => $this->caja->id])->assertInertia(fn (Assert $page) => $page
        ->where('cuentas.0.anterior', '10.00')
        ->has('movimientos.data', 0)
        ->where('aviso', 'No incluye 1 comprobante en dólares: '.$cf3j_dolares->numeroFormateado().'.'));
    verMayor($this, ['cuenta' => $this->banco->id])->assertInertia(fn (Assert $page) => $page->where('aviso', null)->where('cuentas.0.saldo', '0.00'));
});

test('el saldo sigue de una página a otra', function () {
    foreach (range(1, 21) as $cf3j_vez) {
        asientoMayor($this, '2026-07-01', '1.01', $this->caja, $this->multas);
    }

    verMayor($this, ['cuenta' => $this->caja->id, 'page' => 2])->assertInertia(fn (Assert $page) => $page
        ->has('movimientos.data', 1)
        ->where('movimientos.data.0.saldo', '21.21')
        ->where('cuentas.0.saldo', '21.21'));
});

test('sin cuenta resume las que tienen saldo o movimientos; una agrupadora incluye sus subcuentas', function () {
    asientoMayor($this, '2026-06-01', '5', $this->banco, $this->multas);
    asientoMayor($this, '2026-07-01', '100', $this->caja, $this->multas);

    verMayor($this)->assertInertia(fn (Assert $page) => $page
        ->where('movimientos', null)
        ->where('cuentas', fn ($cf3j_cuentas) => $cf3j_cuentas->pluck('codigo')->all() === ['101', '102', '401'])
        ->where('totales.debe', '100.00')
        ->where('totales.haber', '100.00'));
    verMayor($this, ['cuenta' => $this->activo->id])->assertInertia(fn (Assert $page) => $page
        ->where('cuentas', fn ($cf3j_cuentas) => $cf3j_cuentas->pluck('codigo')->all() === ['101', '102']));
    verMayor($this, ['cuenta' => ['x'], 'desde' => ['x']])->assertInertia(fn (Assert $page) => $page->has('cuentas', 3));
    verMayor($this, ['cuenta' => '999999'])->assertInertia(fn (Assert $page) => $page->has('cuentas', 3)->where('filtros.cuenta', null));
});

test('el Excel lleva un bloque por cuenta con importes numéricos, saldo y totales', function () {
    asientoMayor($this, '2026-06-30', '1000', $this->caja, $this->multas);
    asientoMayor($this, '2026-07-01', '234.56', $this->caja, $this->multas);
    $cf3j_hoja = hojaMayor($this);

    // Caja: filas 6 a 11; Multas empieza dos filas en blanco después
    expect($cf3j_hoja->getCell('C6')->getValue())->toBe('101')
        ->and($cf3j_hoja->rangeToArray('A8:J8')[0])->toBe(array_keys(LibroMayorExportador::COLUMNAS))
        ->and($cf3j_hoja->getCell('A9')->getFormattedValue())->toBe('30/06/2026')
        ->and($cf3j_hoja->getCell('J9')->getValue())->toEqual(1000)
        ->and($cf3j_hoja->getCell('H10')->getValue())->toBe(234.56)
        ->and($cf3j_hoja->getCell('H11')->getCalculatedValue())->toBe(234.56)
        ->and($cf3j_hoja->getCell('J11')->getCalculatedValue())->toBe(1234.56)
        ->and($cf3j_hoja->getCell('C14')->getValue())->toBe('401')
        ->and($cf3j_hoja->getCell('E18')->getDataType())->toBe('s');
});

test('el PDF y el Excel se descargan con la cuenta en el nombre, también sin movimientos', function () {
    $this->actingAs($this->contador);

    $cf3j_pdf = $this->get(route('reportes.libro_mayor.exportar', ['formato' => 'pdf', 'cuenta' => $this->multas->id]));
    $cf3j_pdf->assertOk()->assertDownload('libro-mayor-401-2026-07-01-a-2026-07-31.pdf');
    expect(substr($cf3j_pdf->getContent(), 0, 4))->toBe('%PDF');

    $this->get(route('reportes.libro_mayor.exportar', 'pdf'))->assertOk();
    $this->get(route('reportes.libro_mayor.exportar', 'xlsx'))->assertDownload('libro-mayor-2026-07-01-a-2026-07-31.xlsx');
    $this->get('/reportes/libro-mayor/exportar/csv')->assertNotFound();

    asientoMayor($this, '2026-07-01', '100', $this->caja, $this->multas);
    $this->get(route('reportes.libro_mayor.exportar', 'pdf'))->assertOk();
});

test('demasiados movimientos para un PDF vuelven a la pantalla con un aviso', function () {
    $cf3j_comprobante = asientoMayor($this, '2026-07-01', '100', $this->caja, $this->multas);
    $cf3j_linea = ['comprobante_id' => $cf3j_comprobante->id, 'cuenta_id' => $this->caja->id, 'orden' => 3, 'debe' => 0, 'haber' => 0];
    foreach (array_chunk(array_fill(0, LibroMayorExportador::MAX_FILAS_PDF, $cf3j_linea), 1000) as $cf3j_lote) {
        DetalleComprobante::insert($cf3j_lote);
    }

    $this->actingAs($this->contador)->get(route('reportes.libro_mayor.exportar', ['formato' => 'pdf', 'cuenta' => $this->caja->id]))
        ->assertRedirect(route('reportes.libro_mayor', ['cuenta' => $this->caja->id]))
        ->assertInertiaFlash('error');
});

test('el permiso del Libro Mayor es independiente del Libro Diario', function () {
    $cf3j_rol = Role::create(['name' => 'CONSULTA']);
    $cf3j_usuario = Usuario::factory()->create()->assignRole($cf3j_rol);

    $this->actingAs($cf3j_usuario)->get(route('reportes.libro_mayor'))->assertForbidden();
    $cf3j_rol->givePermissionTo('reportes.libro_mayor');
    $this->get(route('reportes.index'))->assertOk();
    $this->get(route('reportes.libro_mayor'))->assertOk();
    $this->get(route('reportes.libro_diario'))->assertForbidden();
    $this->get(route('reportes.libro_mayor.exportar', 'pdf'))->assertForbidden();
});
