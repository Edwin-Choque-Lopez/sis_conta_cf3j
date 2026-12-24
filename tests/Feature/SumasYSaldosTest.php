<?php

// Balance de comprobación de sumas y saldos: código del SIAT, qué asientos suman, fechas, permisos, Excel y PDF

use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Entidad;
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

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class, PlanCuentasSeeder::class]);
    $this->contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    $this->travelTo(Carbon::parse('2026-07-10 10:00:00'));
    $this->entidad = Entidad::factory()->create();
});

// Guarda un asiento con líneas [código, debe, haber]
function asientoBalance($cf3j_prueba, string $cf3j_fecha, array $cf3j_lineas, array $cf3j_cambios = []): Comprobante
{
    static $cf3j_correlativo = 0;
    $cf3j_dia = Carbon::parse($cf3j_fecha);

    $cf3j_comprobante = Comprobante::create([
        'tipo_comprobante' => 'TRASPASO', 'clase_asiento' => 'NORMAL', 'fecha' => $cf3j_fecha, 'gestion' => $cf3j_dia->year, 'mes' => $cf3j_dia->month,
        'numero_correlativo' => ++$cf3j_correlativo, 'entidad_id' => $cf3j_prueba->entidad->id, 'usuario_id' => $cf3j_prueba->contador->id,
        'moneda' => 'BOB', 'glosa_general' => 'Asiento de prueba del balance', 'estado' => 'VIGENTE', ...$cf3j_cambios,
    ]);
    foreach ($cf3j_lineas as $cf3j_orden => [$cf3j_codigo, $cf3j_debe, $cf3j_haber]) {
        $cf3j_comprobante->detalles()->create(['cuenta_id' => Cuenta::where('codigo_cuenta', $cf3j_codigo)->value('id'), 'orden' => $cf3j_orden + 1, 'debe' => $cf3j_debe, 'haber' => $cf3j_haber]);
    }

    return $cf3j_comprobante;
}

// Los cuatro asientos del ejemplo que aprobó el usuario
function ejemploBalance($cf3j_prueba): void
{
    asientoBalance($cf3j_prueba, '2026-01-01', [['1010101001', 10000, 0], ['1010102001', 40000, 0], ['3010101001', 0, 50000]], ['clase_asiento' => 'APERTURA']);
    asientoBalance($cf3j_prueba, '2026-02-01', [['1010102001', 12000, 0], ['4010102101', 0, 12000]]);
    asientoBalance($cf3j_prueba, '2026-03-01', [['5020101001', 5000, 0], ['1010102001', 0, 4500], ['2010301101', 0, 500]]);
    asientoBalance($cf3j_prueba, '2026-07-10', [['5010102101', 800, 0], ['1010101001', 0, 800]], ['clase_asiento' => 'AJUSTE']);
}

// Página del balance
function verBalance($cf3j_prueba, array $cf3j_filtros = [])
{
    return $cf3j_prueba->actingAs($cf3j_prueba->contador)->get(route('reportes.sumas_y_saldos', $cf3j_filtros))->assertOk();
}

test('el código se divide en los cinco niveles del SIAT', function (string $cf3j_codigo, array $cf3j_partes) {
    expect(array_values((new Cuenta(['codigo_cuenta' => $cf3j_codigo]))->codigoSiat()))->toBe($cf3j_partes);
})->with([
    'nivel 5' => ['1010101001', ['1', '1', '1', '001', '001']],
    'nivel 6' => ['2010301101', ['2', '1', '3', '001', '101']],
    'subgrupo 10' => ['1021019020', ['1', '2', '10', '019', '020']],
    'sin analítica' => ['1010101', ['1', '1', '1', '001', '']],
]);

test('el ejemplo aprobado da las mismas sumas y saldos', function () {
    ejemploBalance($this);

    verBalance($this)->assertInertia(fn (Assert $page) => $page->component('reportes/SumasYSaldos')
        ->where('descripcion', 'Del 1 de Enero de 2026 al 10 de Julio de 2026')
        ->where('cuentas', fn ($cf3j_cuentas) => $cf3j_cuentas->pluck('codigo')->all() === ['1010101001', '1010102001', '2010301101', '3010101001', '4010102101', '5010102101', '5020101001'])
        ->where('cuentas.0.debe', '10,000.00')->where('cuentas.0.haber', '800.00')->where('cuentas.0.deudor', '9,200.00')->where('cuentas.0.acreedor', '-')
        ->where('cuentas.1.deudor', '47,500.00')
        ->where('cuentas.2.analitica', '101')
        ->where('cuentas.2.cuenta_principal', 'SUELDOS Y SALARIOS POR PAGAR [2.1.3.001]')
        ->where('cuentas.2.acreedor', '500.00')
        ->where('totales', ['debe' => '67,800.00', 'haber' => '67,800.00', 'deudor' => '62,500.00', 'acreedor' => '62,500.00'])
        ->where('cuadra', true)
        ->where('avisos', []));
});

test('no suman el cierre, los anulados, los dólares ni otra gestión; el saldo cero sí aparece', function () {
    $cf3j_lineas = [['1010101001', 100, 0], ['4010102001', 0, 100]];
    asientoBalance($this, '2025-12-31', $cf3j_lineas);
    asientoBalance($this, '2026-02-01', $cf3j_lineas, ['clase_asiento' => 'CIERRE']);
    asientoBalance($this, '2026-02-01', $cf3j_lineas, ['estado' => 'ANULADO']);
    asientoBalance($this, '2026-08-01', $cf3j_lineas);
    $cf3j_dolares = asientoBalance($this, '2026-02-01', $cf3j_lineas, ['moneda' => 'USD', 'tipo_cambio' => '6.96']);
    asientoBalance($this, '2026-02-02', [['1010101002', '0.10', 0], ['1010101002', '0.20', 0], ['1010101002', 0, '0.30']]);

    verBalance($this)->assertInertia(fn (Assert $page) => $page->has('cuentas', 1)
        ->where('cuentas.0.debe', '0.30')->where('cuentas.0.haber', '0.30')
        ->where('cuentas.0.deudor', '-')->where('cuentas.0.acreedor', '-')
        ->where('avisos', ['No incluye 1 comprobante en dólares: '.$cf3j_dolares->numeroFormateado().'.']));
});

test('siempre empieza el 1 de enero y las fechas se limitan a las gestiones visibles', function () {
    foreach ([['2026-05-13', '2026-01-01', '2026-05-13'], ['2025-06-30', '2025-01-01', '2025-06-30'], ['2020-01-01', '2025-01-01', '2025-01-01'], ['2030-01-01', '2026-01-01', '2026-12-31'], ['x', '2026-01-01', '2026-07-10'], [['x'], '2026-01-01', '2026-07-10']] as [$cf3j_pedida, $cf3j_desde, $cf3j_hasta]) {
        verBalance($this, ['hasta' => $cf3j_pedida, 'desde' => '2026-04-01'])->assertInertia(fn (Assert $page) => $page
            ->where('desde', $cf3j_desde)->where('filtros.hasta', $cf3j_hasta));
    }
});

test('una cuenta que no llega al quinto nivel sale con un aviso', function () {
    Cuenta::create(['codigo_cuenta' => '1010199', 'nombre_cuenta' => 'SIN ANALITICA', 'nivel' => 4, 'cuenta_padre_id' => Cuenta::where('codigo_cuenta', '10101')->value('id'), 'acepta_movimiento' => true, 'estado' => true]);
    asientoBalance($this, '2026-02-01', [['1010199', 100, 0], ['4010102001', 0, 100]]);

    verBalance($this)->assertInertia(fn (Assert $page) => $page->has('cuentas', 2)->has('avisos', 1)
        ->where('avisos.0', fn (string $cf3j_aviso) => str_contains($cf3j_aviso, '1010199')));
});

test('el Excel lleva valores sin fórmulas y conserva los ceros de los códigos', function () {
    ejemploBalance($this);
    $cf3j_respuesta = $this->actingAs($this->contador)->get(route('reportes.sumas_y_saldos.exportar', ['formato' => 'xlsx', 'hasta' => '2026-07-10']))
        ->assertOk()->assertDownload('SIAT-SUMASYSALDOS-'.config('empresa.nit').'-2026-07.xlsx');
    $cf3j_archivo = tempnam(sys_get_temp_dir(), 'balance');
    file_put_contents($cf3j_archivo, $cf3j_respuesta->streamedContent());
    $cf3j_hoja = IOFactory::createReader('Xlsx')->load($cf3j_archivo)->getActiveSheet();
    unlink($cf3j_archivo);

    expect($cf3j_hoja->rangeToArray('A10:G10')[0])->toEqual([2, 1, 3, '001', '101', 'CUENTA INDIVIDUAL GESTORA POR PAGAR', 'SUELDOS Y SALARIOS POR PAGAR [2.1.3.001]'])
        ->and($cf3j_hoja->getCell('D10')->getDataType())->toBe('s')
        ->and($cf3j_hoja->getCell('H10')->getFormattedValue())->toBe('-')
        ->and($cf3j_hoja->getCell('A15')->getValue())->toBe('TOTALES')
        ->and($cf3j_hoja->getCell('H15')->getValue())->toEqual(67800)
        ->and($cf3j_hoja->getCell('K15')->getValue())->toEqual(62500);
    foreach ($cf3j_hoja->getCoordinates() as $cf3j_celda) {
        expect($cf3j_hoja->getCell($cf3j_celda)->getDataType())->not->toBe('f');
    }
});

test('el PDF se descarga con y sin movimientos', function () {
    $this->actingAs($this->contador);
    $this->get(route('reportes.sumas_y_saldos.exportar', 'pdf'))->assertOk();
    ejemploBalance($this);
    $cf3j_pdf = $this->get(route('reportes.sumas_y_saldos.exportar', 'pdf'))->assertDownload('SIAT-SUMASYSALDOS-'.config('empresa.nit').'-2026-07.pdf');
    expect(substr($cf3j_pdf->getContent(), 0, 4))->toBe('%PDF');
    $this->get('/reportes/sumas-y-saldos/exportar/csv')->assertNotFound();
});

test('el balance exige su permiso, y descargarlo también el de exportar', function () {
    $cf3j_rol = Role::create(['name' => 'CONSULTA']);
    $this->actingAs(Usuario::factory()->create()->assignRole($cf3j_rol));

    $this->get(route('reportes.sumas_y_saldos'))->assertForbidden();
    $cf3j_rol->givePermissionTo('reportes.balance_comprobacion');
    $this->get(route('reportes.sumas_y_saldos'))->assertOk();
    $this->get(route('reportes.sumas_y_saldos.exportar', 'pdf'))->assertForbidden();
});
