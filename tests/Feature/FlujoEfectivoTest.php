<?php

// Flujo de efectivo: signo de cada variación, clasificación, utilidad y su traspaso, control con el balance, estructura de iContab, permisos, Excel y PDF

use App\Exports\Hojas\HojaFlujoEfectivo;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Entidad;
use App\Models\Usuario;
use App\Reportes\BalanceGeneral;
use App\Reportes\FlujoEfectivo;
use App\Reportes\Periodo;
use Database\Seeders\PlanCuentasSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class, PlanCuentasSeeder::class]);
    $this->contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    $this->travelTo(Carbon::parse('2026-07-10 10:00:00'));
    $this->entidad = Entidad::factory()->create();
});

// Guarda un asiento con líneas [código, debe, haber]
function asientoFlujo($cf3j_prueba, string $cf3j_fecha, array $cf3j_lineas, array $cf3j_cambios = []): Comprobante
{
    static $cf3j_correlativo = 0;
    $cf3j_dia = Carbon::parse($cf3j_fecha);

    $cf3j_comprobante = Comprobante::create([
        'tipo_comprobante' => 'TRASPASO', 'clase_asiento' => 'NORMAL', 'fecha' => $cf3j_fecha, 'gestion' => $cf3j_dia->year, 'mes' => $cf3j_dia->month,
        'numero_correlativo' => ++$cf3j_correlativo, 'entidad_id' => $cf3j_prueba->entidad->id, 'usuario_id' => $cf3j_prueba->contador->id,
        'moneda' => 'BOB', 'glosa_general' => 'Asiento de prueba del flujo', 'estado' => 'VIGENTE', ...$cf3j_cambios,
    ]);
    foreach ($cf3j_lineas as $cf3j_orden => [$cf3j_codigo, $cf3j_debe, $cf3j_haber]) {
        $cf3j_comprobante->detalles()->create(['cuenta_id' => Cuenta::where('codigo_cuenta', $cf3j_codigo)->value('id'), 'orden' => $cf3j_orden + 1, 'debe' => $cf3j_debe, 'haber' => $cf3j_haber]);
    }

    return $cf3j_comprobante;
}

// Página del estado
function verFlujo($cf3j_prueba, array $cf3j_filtros = [])
{
    return $cf3j_prueba->actingAs($cf3j_prueba->contador)->get(route('reportes.flujo_efectivo', $cf3j_filtros))->assertOk();
}

// Filas del estado a hoy: 'c' + código => [clasificación, variación, anterior, actual, efecto] en centavos
function filasFlujo(?FlujoEfectivo $cf3j_flujo = null): array
{
    return collect(($cf3j_flujo ?? new FlujoEfectivo(Periodo::alCorte()))->filas())
        ->mapWithKeys(fn ($cf3j_fila) => ['c'.$cf3j_fila['codigo'] => [$cf3j_fila['clasificacion'], $cf3j_fila['variacion'], $cf3j_fila['anterior'], $cf3j_fila['actual'], $cf3j_fila['efecto']]])->all();
}

// El mismo caso del archivo de iContab
function ejemploFlujoIcontab($cf3j_prueba): void
{
    asientoFlujo($cf3j_prueba, '2026-02-01', [
        ['1010101001', '247.14', 0], ['1010601001', '9.60', 0], ['3010205001', 120, 0],
        ['1010606001', 0, '8.84'], ['2010401001', 0, '41.60'], ['2010404001', 0, '9.60'], ['4010102001', 0, '316.70'],
    ]);
}

test('cuando aumenta el saldo acreedor el efecto es positivo, también en las regularizadoras de activo', function () {
    asientoFlujo($this, '2026-01-01', [['1010101001', 2000, 0], ['1010201002', 1000, 0], ['1020303001', 5000, 0], ['1020113001', 0, 100], ['1020401001', 0, 400], ['3010101001', 0, 7500]], ['clase_asiento' => 'APERTURA']);
    // Previsión para incobrables, depreciación, amortización y previsión para indemnizaciones: gastos sin salida de efectivo
    foreach (['1020113001' => 50, '1020401001' => 600, '1021007001' => 70, '2020301001' => 80] as $cf3j_codigo => $cf3j_importe) {
        asientoFlujo($this, '2026-06-30', [['5020101001', $cf3j_importe, 0], [(string) $cf3j_codigo, 0, $cf3j_importe]], ['clase_asiento' => 'AJUSTE']);
    }

    $cf3j_flujo = new FlujoEfectivo(Periodo::alCorte());
    expect(filasFlujo($cf3j_flujo))->toBe([
        'c3010401001' => ['OPERACION', 'DISMINUCION', 0, -80000, -80000],
        // En el activo su saldo es negativo y baja, pero suma en el efectivo
        'c1020113001' => ['OPERACION', 'DISMINUCION', -10000, -15000, 5000],
        'c1020401001' => ['OPERACION', 'DISMINUCION', -40000, -100000, 60000],
        'c1021007001' => ['OPERACION', 'DISMINUCION', 0, -7000, 7000],
        'c2020301001' => ['OPERACION', 'AUMENTO', 0, 8000, 8000],
    ])
        // La pérdida por gastos sin salida de efectivo se anula: el efectivo no cambia
        ->and($cf3j_flujo->totales())->toBe(['operacion' => 0, 'inversion' => 0, 'financiacion' => 0, 'diferencia' => 0, 'inicial' => 200000, 'final' => 200000])
        ->and($cf3j_flujo->cuadra())->toBeTrue();
});

test('el signo depende del saldo acreedor y no de la clase de la cuenta', function () {
    asientoFlujo($this, '2026-01-01', [['1010101001', 9000, 0], ['1010201002', 1000, 0], ['1020113001', 0, 300], ['2010401001', 0, 500], ['3010101001', 0, 9200]], ['clase_asiento' => 'APERTURA']);
    asientoFlujo($this, '2026-02-01', [['1010101001', 400, 0], ['1010201002', 0, 400]]); // se cobra: entra efectivo
    asientoFlujo($this, '2026-02-02', [['1020303001', 2000, 0], ['1010102001', 0, 2000]]); // se compra un vehículo: sale
    asientoFlujo($this, '2026-02-03', [['2010401001', 200, 0], ['1010101001', 0, 200]]); // se paga una deuda: sale
    asientoFlujo($this, '2026-02-04', [['1010101001', 700, 0], ['3010101001', 0, 700]]); // aporte de capital: entra
    asientoFlujo($this, '2026-02-05', [['1020113001', 300, 0], ['1010201002', 0, 300]]); // se da de baja una cuenta incobrable: no hay efectivo

    $cf3j_flujo = new FlujoEfectivo(Periodo::alCorte());
    expect(filasFlujo($cf3j_flujo))->toBe([
        'c1010201002' => ['OPERACION', 'DISMINUCION', 100000, 30000, 70000],
        'c1020113001' => ['OPERACION', 'AUMENTO', -30000, 0, -30000],
        'c1020303001' => ['INVERSION', 'AUMENTO', 0, 200000, -200000],
        'c2010401001' => ['OPERACION', 'DISMINUCION', 50000, 30000, -20000],
        'c3010101001' => ['FINANCIACION', 'AUMENTO', 920000, 990000, 70000],
    ])
        ->and($cf3j_flujo->totales())->toBe(['operacion' => 20000, 'inversion' => -200000, 'financiacion' => 70000, 'diferencia' => -110000, 'inicial' => 900000, 'final' => 790000])
        ->and($cf3j_flujo->cuadra())->toBeTrue();
});

test('la utilidad entra completa en operación, el traspaso no es un flujo y lo repartido es financiación', function () {
    asientoFlujo($this, '2026-01-01', [['1010101001', 1300, 0], ['3010101001', 0, 1000], ['3010401001', 0, 300]], ['clase_asiento' => 'APERTURA']);
    asientoFlujo($this, '2026-05-01', [['1010101001', 50, 0], ['4010102001', 0, 50]]);
    $cf3j_utilidad = ['c3010401001' => ['OPERACION', 'AUMENTO', 0, 5000, 5000]];
    expect(filasFlujo())->toBe($cf3j_utilidad);

    // Traspaso a resultados acumulados: sigue igual
    asientoFlujo($this, '2026-05-02', [['3010401001', 300, 0], ['3010301001', 0, 300]]);
    expect(filasFlujo())->toBe($cf3j_utilidad);

    // Dividendos pagados desde resultados acumulados
    asientoFlujo($this, '2026-05-03', [['3010301001', 120, 0], ['1010101001', 0, 120]]);
    $cf3j_flujo = new FlujoEfectivo(Periodo::alCorte());
    expect(filasFlujo($cf3j_flujo))->toBe([...$cf3j_utilidad, 'c3010301001' => ['FINANCIACION', 'DISMINUCION', 30000, 18000, -12000]])
        ->and($cf3j_flujo->totales())->toBe(['operacion' => 5000, 'inversion' => 0, 'financiacion' => -12000, 'diferencia' => -7000, 'inicial' => 130000, 'final' => 123000])
        ->and($cf3j_flujo->cuadra())->toBeTrue();
});

test('un retiro pagado directamente de la cuenta de la utilidad también es financiación', function () {
    asientoFlujo($this, '2026-01-01', [['1010101001', 1300, 0], ['3010101001', 0, 1000], ['3010401001', 0, 300]], ['clase_asiento' => 'APERTURA']);
    asientoFlujo($this, '2026-05-01', [['3010401001', 100, 0], ['1010101001', 0, 100]]);
    asientoFlujo($this, '2026-05-02', [['5020101001', 40, 0], ['1010101001', 0, 40]]);
    $cf3j_totales = ['operacion' => -4000, 'inversion' => 0, 'financiacion' => -10000, 'diferencia' => -14000, 'inicial' => 130000, 'final' => 116000];
    expect((new FlujoEfectivo(Periodo::alCorte()))->totales())->toBe($cf3j_totales);

    // Aunque ya no exista la cuenta de resultados acumulados
    Cuenta::where('codigo_cuenta', FlujoEfectivo::CUENTA_ACUMULADOS)->delete();
    $cf3j_flujo = new FlujoEfectivo(Periodo::alCorte());
    expect($cf3j_flujo->totales())->toBe($cf3j_totales)->and($cf3j_flujo->cuadra())->toBeTrue()
        ->and(array_column($cf3j_flujo->filas(), 'nombre'))->toBe(['UTILIDAD DE LA GESTION', 'RESULTADOS DE GESTIONES ANTERIORES']);
});

test('la clasificación editada en la cuenta cambia de actividad su variación', function () {
    asientoFlujo($this, '2026-02-01', [['1020303001', 80, 0], ['2010401001', 0, 80]]);
    expect((new FlujoEfectivo(Periodo::alCorte()))->totales())->toMatchArray(['operacion' => 8000, 'inversion' => -8000, 'financiacion' => 0, 'diferencia' => 0]);

    Cuenta::where('codigo_cuenta', '2010401001')->update(['flujo_efectivo' => 'FINANCIACION']);
    expect((new FlujoEfectivo(Periodo::alCorte()))->totales())->toMatchArray(['operacion' => 0, 'inversion' => -8000, 'financiacion' => 8000, 'diferencia' => 0]);

    // Sin clasificación no suma en ninguna actividad, y se avisa
    Cuenta::where('codigo_cuenta', '2010401001')->update(['flujo_efectivo' => null]);
    verFlujo($this)->assertInertia(fn (Assert $page) => $page->where('cuadra', false)
        ->where('avisos', ['Cuentas sin clasificación de flujo de efectivo, que no suman en ninguna actividad: 2010401001.']));
});

test('con todas las cuentas del plan, el efectivo final es el del balance general', function () {
    // Cada cuenta de movimiento con importes distintos en la apertura y en la gestión, contra la caja
    foreach (['APERTURA' => '2026-01-01', 'NORMAL' => '2026-03-01'] as $cf3j_clase => $cf3j_fecha) {
        $cf3j_lineas = Cuenta::where('acepta_movimiento', true)->where('codigo_cuenta', '!=', '1010101001')->orderBy('codigo_cuenta')->get()
            ->filter(fn (Cuenta $cf3j_cuenta) => $cf3j_clase === 'NORMAL' || $cf3j_cuenta->llevaFlujo())->values()
            ->map(fn (Cuenta $cf3j_cuenta, int $cf3j_indice) => ($cf3j_indice + ($cf3j_clase === 'NORMAL' ? 1 : 0)) % 3
                ? [$cf3j_cuenta->codigo_cuenta, $cf3j_indice + 1, 0] : [$cf3j_cuenta->codigo_cuenta, 0, 5 * $cf3j_indice + 2])->all();
        asientoFlujo($this, $cf3j_fecha, [...$cf3j_lineas, ['1010101001', array_sum(array_column($cf3j_lineas, 2)), 0], ['1010101001', 0, array_sum(array_column($cf3j_lineas, 1))]], ['clase_asiento' => $cf3j_clase]);
    }

    $cf3j_periodo = Periodo::alCorte();
    $cf3j_flujo = new FlujoEfectivo($cf3j_periodo);
    $cf3j_balance = array_column((new BalanceGeneral($cf3j_periodo))->filas(), 'importe', 'codigo');
    expect($cf3j_flujo->cuadra())->toBeTrue()
        ->and($cf3j_flujo->totales()['final'])->toBe($cf3j_balance['10101'])
        ->and(count($cf3j_flujo->filas()))->toBeGreaterThan(50)
        ->and($cf3j_flujo->filas()[0]['efecto'])->toBe($cf3j_flujo->saldos->resultado())
        // Las cuentas de nivel 6 tienen su propia fila y ninguna se repite
        ->and(isset(filasFlujo($cf3j_flujo)['c2010301101']))->toBeTrue()
        ->and(count(filasFlujo($cf3j_flujo)))->toBe(count($cf3j_flujo->filas()));

    // Un listado largo ocupa varias hojas del PDF
    $this->actingAs($this->contador)->get(route('reportes.flujo_efectivo.exportar', 'pdf'))->assertOk();
});

test('sin asiento de apertura compara con el final de la gestión anterior', function () {
    asientoFlujo($this, '2025-06-01', [['1010101001', 1000, 0], ['3010101001', 0, 1000]]);
    asientoFlujo($this, '2025-07-01', [['1010101001', 300, 0], ['4010102001', 0, 300]]);
    asientoFlujo($this, '2025-12-31', [['4010102001', 300, 0], ['3010401001', 0, 300]], ['clase_asiento' => 'CIERRE']);
    asientoFlujo($this, '2026-02-01', [['1010101001', 50, 0], ['4010102001', 0, 50]]);
    // Ni los anulados ni lo posterior al corte suman
    asientoFlujo($this, '2026-02-02', [['1010101001', 9, 0], ['4010102001', 0, 9]], ['estado' => 'ANULADO']);
    asientoFlujo($this, '2026-08-01', [['1010101001', 9, 0], ['4010102001', 0, 9]]);

    verFlujo($this)->assertInertia(fn (Assert $page) => $page->component('reportes/FlujoEfectivo')
        ->where('descripcion', 'Al 10 de Julio de 2026')
        ->has('filas', 1)
        ->where('totales', fn ($cf3j_totales) => collect($cf3j_totales)->pluck('importe', 'clave')->all() === [
            'operacion' => '50.00', 'inversion' => '0.00', 'financiacion' => '0.00', 'diferencia' => '50.00', 'inicial' => '1,300.00', 'final' => '1,350.00',
        ])
        ->where('cuadra', true)
        ->where('avisos', ['La gestión 2026 no tiene asiento de apertura: se usaron los saldos al 31 de diciembre de 2025.']));
    verFlujo($this, ['gestion' => 2025])->assertInertia(fn (Assert $page) => $page->has('filas', 2)->where('totales.5.importe', '1,300.00')->where('cuadra', true));
});

test('un asiento que no cuadra se avisa', function () {
    asientoFlujo($this, '2026-02-01', [['1010101001', 100, 0], ['3010101001', 0, 90]]);

    verFlujo($this)->assertInertia(fn (Assert $page) => $page->where('cuadra', false)->where('totales.5.importe', '90.00'));
});

test('el Excel tiene la estructura de iContab, con valores sin fórmulas', function () {
    ejemploFlujoIcontab($this);
    $cf3j_respuesta = $this->actingAs($this->contador)->get(route('reportes.flujo_efectivo.exportar', ['formato' => 'xlsx', 'hasta' => '2026-12-31']))
        ->assertOk()->assertDownload('flujo-de-efectivo-2026-12-31.xlsx');
    $cf3j_archivo = tempnam(sys_get_temp_dir(), 'flujo');
    file_put_contents($cf3j_archivo, $cf3j_respuesta->streamedContent());
    $cf3j_libro = IOFactory::createReader('Xlsx')->load($cf3j_archivo);
    unlink($cf3j_archivo);
    $cf3j_hoja = $cf3j_libro->getActiveSheet();

    expect($cf3j_libro->getSheetCount())->toBe(1)->and($cf3j_hoja->getTitle())->toBe('FlujoEfectivo')
        ->and($cf3j_hoja->getCell('A1')->getValue())->toBe(config('empresa.nombre'))
        ->and($cf3j_hoja->getCell('C4')->getValue())->toBe('ESTADO DE FLUJO DE EFECTIVO')
        ->and($cf3j_hoja->getCell('C6')->getValue())->toBe('Al 31 de Diciembre de 2026')
        ->and($cf3j_hoja->getCell('C7')->getValue())->toBe('(Expresado en Bolivianos)')
        // Las mismas celdas llenas y vacías, el mismo orden y los mismos signos que en iContab
        ->and($cf3j_hoja->rangeToArray('A10:G24', null, false, false))->toEqual([
            [null, null, null, null, 'GESTIÓN', 'GESTIÓN', null],
            ['CUENTA', 'VARIACION', 'DETALLE DE LA CUENTA', 'CLASIFICACIÓN', 'ANTERIOR', 'ACTUAL', 'VARIACIÓN'],
            [3010401001, 'AUMENTO', 'UTILIDAD DE LA GESTION', 'OPERACION', null, 316.7, 316.7],
            [1010601001, 'AUMENTO', 'IVA CREDITO FISCAL', 'OPERACION', null, 9.6, -9.6],
            [1010606001, 'DISMINUCION', 'IUE POR COMPENSAR', 'OPERACION', null, -8.84, 8.84],
            [2010401001, 'AUMENTO', 'IVA DEBITO FISCAL', 'OPERACION', null, 41.6, 41.6],
            [2010404001, 'AUMENTO', 'IMPUESTO A LAS TRANSACCIONES POR PAGAR', 'OPERACION', null, 9.6, 9.6],
            [3010205001, 'DISMINUCION', 'AJUSTE DE RESERVAS POR CONTINGENCIAS', 'FINANCIACION', null, -120, -120],
            [null, null, null, null, null, null, null],
            [null, null, 'TOTAL EFECTIVO EN ACTIVIDADES DE OPERACIÓN', null, 367.14, null, null],
            [null, null, 'TOTAL EFECTIVO EN ACTIVIDADES DE INVERSIÓN', null, 0, null, null],
            [null, null, 'TOTAL EFECTIVO EN ACTIVIDADES DE FINANCIACIÓN', null, -120, null, null],
            [null, null, 'DIFERENCIA DE EFECTIVO DE LA GESTIÓN', null, 247.14, null, null],
            [null, null, 'SALDO DISPONIBLE DE EFECTIVO AL INICIO DE GESTIÓN', null, 0, null, null],
            [null, null, 'SALDO DISPONIBLE DE EFECTIVO  AL FINAL DE LA GESTIÓN', null, 247.14, null, null],
        ])
        ->and($cf3j_hoja->getHighestRow())->toBe(24)
        ->and($cf3j_hoja->getStyle('E24')->getFont()->getBold())->toBeTrue()
        ->and($cf3j_hoja->getStyle('C12')->getFont()->getBold())->toBeFalse();
    foreach ($cf3j_hoja->getCoordinates() as $cf3j_celda) {
        expect($cf3j_hoja->getCell($cf3j_celda)->getDataType())->not->toBe('f');
    }

    // La hoja del SIAT es la misma, sin los códigos de cuenta
    $cf3j_estado = new HojaFlujoEfectivo(new FlujoEfectivo(Periodo::alCorte('2026-12-31')), false);
    $cf3j_siat = (new Spreadsheet)->getActiveSheet();
    $cf3j_estado->escribir($cf3j_siat);
    expect($cf3j_estado->nombreSiat())->toBe('EFE')
        ->and($cf3j_siat->rangeToArray('B1:G24'))->toEqual($cf3j_hoja->rangeToArray('B1:G24'))
        ->and(array_filter(array_merge(...$cf3j_siat->rangeToArray('A4:A24'))))->toBe([]);
});

test('el PDF se descarga en carta vertical, con y sin movimientos', function () {
    $this->actingAs($this->contador);
    $this->get(route('reportes.flujo_efectivo.exportar', 'pdf'))->assertOk();
    $this->get(route('reportes.flujo_efectivo.exportar', 'xlsx'))->assertOk();
    ejemploFlujoIcontab($this);
    $cf3j_pdf = $this->get(route('reportes.flujo_efectivo.exportar', 'pdf'))->assertDownload('flujo-de-efectivo-2026-07-10.pdf')->getContent();
    expect(substr($cf3j_pdf, 0, 4))->toBe('%PDF')->and($cf3j_pdf)->toContain('612.000 792.000');
    $this->get('/reportes/flujo-de-efectivo/exportar/csv')->assertNotFound();
});

test('el estado exige su permiso, y descargarlo también el de exportar', function () {
    $cf3j_rol = Role::create(['name' => 'CONSULTA']);
    $this->actingAs(Usuario::factory()->create()->assignRole($cf3j_rol));

    $this->get(route('reportes.flujo_efectivo'))->assertForbidden();
    $cf3j_rol->givePermissionTo('reportes.flujo_efectivo');
    $this->get(route('reportes.flujo_efectivo'))->assertOk();
    $this->get(route('reportes.flujo_efectivo.exportar', 'pdf'))->assertForbidden();
});
