<?php

// Balance general y base de los estados financieros: saldos iniciales, resultado, nivel 6, notas, estructura de iContab, permisos, Excel y PDF

use App\Exports\Hojas\HojaBalanceGeneral;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Entidad;
use App\Models\Usuario;
use App\Reportes\BalanceGeneral;
use App\Reportes\Periodo;
use Database\Seeders\PlanCuentasSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class, PlanCuentasSeeder::class]);
    $this->contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    $this->travelTo(Carbon::parse('2026-07-10 10:00:00'));
    $this->entidad = Entidad::factory()->create();
});

// Guarda un asiento con líneas [código, debe, haber]
function asientoGeneral($cf3j_prueba, string $cf3j_fecha, array $cf3j_lineas, array $cf3j_cambios = []): Comprobante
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

// Apertura, venta de servicios (nivel 6), sueldos con aporte por pagar (nivel 6), vehículo y depreciación: utilidad de 5,900
function ejemploGeneral($cf3j_prueba): void
{
    asientoGeneral($cf3j_prueba, '2026-01-01', [['1010101001', 10000, 0], ['1010102001', 40000, 0], ['3010101001', 0, 50000]], ['clase_asiento' => 'APERTURA']);
    asientoGeneral($cf3j_prueba, '2026-02-01', [['1010102001', 12000, 0], ['4010102101', 0, 12000]]);
    asientoGeneral($cf3j_prueba, '2026-03-01', [['5020101001', 5000, 0], ['1010102001', 0, 4500], ['2010301101', 0, 500]]);
    asientoGeneral($cf3j_prueba, '2026-04-01', [['1020303001', 20000, 0], ['1010102001', 0, 20000]]);
    asientoGeneral($cf3j_prueba, '2026-07-10', [['5020401001', 1100, 0], ['1020401001', 0, 1100]], ['clase_asiento' => 'AJUSTE']);
}

// Página del balance
function verGeneral($cf3j_prueba, array $cf3j_filtros = [])
{
    return $cf3j_prueba->actingAs($cf3j_prueba->contador)->get(route('reportes.balance_general', $cf3j_filtros))->assertOk();
}

// Importe de cada código en la página: ['101' => '1,000.00']
function importesGeneral($cf3j_filas): array
{
    return collect($cf3j_filas)->mapWithKeys(fn ($cf3j_fila) => ['c'.$cf3j_fila['codigo'] => $cf3j_fila['importe']])->all();
}

// Hoja del Excel descargado
function excelGeneral($cf3j_prueba, array $cf3j_filtros = []): Worksheet
{
    $cf3j_respuesta = $cf3j_prueba->actingAs($cf3j_prueba->contador)->get(route('reportes.balance_general.exportar', ['formato' => 'xlsx', ...$cf3j_filtros]))->assertOk();
    $cf3j_archivo = tempnam(sys_get_temp_dir(), 'general');
    file_put_contents($cf3j_archivo, $cf3j_respuesta->streamedContent());
    $cf3j_libro = IOFactory::createReader('Xlsx')->load($cf3j_archivo);
    unlink($cf3j_archivo);
    expect($cf3j_libro->getSheetCount())->toBe(1);

    return $cf3j_libro->getActiveSheet();
}

test('muestra los niveles 1 a 4 y las cuentas de movimiento, con la utilidad en su cuenta', function () {
    ejemploGeneral($this);

    verGeneral($this)->assertInertia(fn (Assert $page) => $page->component('reportes/BalanceGeneral')
        ->where('descripcion', 'Al 10 de Julio de 2026')
        ->where('filas', fn ($cf3j_filas) => importesGeneral($cf3j_filas) === [
            'c1' => '56,400.00', 'c101' => '37,500.00', 'c10101' => '37,500.00',
            'c1010101' => '10,000.00', 'c1010101001' => '10,000.00', 'c1010102' => '27,500.00', 'c1010102001' => '27,500.00',
            'c102' => '18,900.00', 'c10203' => '20,000.00', 'c1020303' => '20,000.00', 'c1020303001' => '20,000.00',
            // La depreciación acumulada resta en el activo
            'c10204' => '-1,100.00', 'c1020401' => '-1,100.00', 'c1020401001' => '-1,100.00',
            // La cuenta 2010301101 es de nivel 6: su padre de bloque 2010301100 no aparece
            'c2' => '500.00', 'c201' => '500.00', 'c20103' => '500.00', 'c2010301' => '500.00', 'c2010301101' => '500.00',
            'c3' => '55,900.00', 'c301' => '55,900.00', 'c30101' => '50,000.00', 'c3010101' => '50,000.00', 'c3010101001' => '50,000.00',
            'c30104' => '5,900.00', 'c3010401' => '5,900.00', 'c3010401001' => '5,900.00',
        ])
        ->where('totales', ['activo' => '56,400.00', 'pasivo_patrimonio' => '56,400.00'])
        ->where('cuadra', true)
        ->where('avisos', []));
});

test('cada total es la suma de sus cuentas de movimiento, también con varios bloques de nivel 6', function () {
    // Todas las cuentas de movimiento de activo, pasivo y patrimonio con un importe distinto, contra la caja
    $cf3j_cuentas = Cuenta::where('acepta_movimiento', true)->where('codigo_cuenta', '!=', '1010101001')->get()->filter(fn (Cuenta $cf3j_cuenta) => $cf3j_cuenta->llevaFlujo());
    $cf3j_lineas = $cf3j_cuentas->values()->map(fn (Cuenta $cf3j_cuenta, int $cf3j_indice) => $cf3j_indice % 2
        ? [$cf3j_cuenta->codigo_cuenta, "{$cf3j_indice}.37", 0] : [$cf3j_cuenta->codigo_cuenta, 0, "{$cf3j_indice}.11"])->all();
    $cf3j_centavos = fn ($cf3j_columna) => (int) round(array_sum(array_column($cf3j_lineas, $cf3j_columna)) * 100);
    $cf3j_lineas[] = ['1010101001', number_format($cf3j_centavos(2) / 100, 2, '.', ''), 0];
    $cf3j_lineas[] = ['1010101001', 0, number_format($cf3j_centavos(1) / 100, 2, '.', '')];
    asientoGeneral($this, '2026-02-01', $cf3j_lineas);

    $cf3j_balance = new BalanceGeneral(Periodo::alCorte());
    $cf3j_filas = collect($cf3j_balance->filas());
    expect($cf3j_balance->cuadra())->toBeTrue()
        ->and($cf3j_filas->pluck('codigo')->duplicates()->all())->toBe([])
        ->and($cf3j_filas->contains(fn ($cf3j_fila) => $cf3j_fila['codigo'] === '2010301100'))->toBeFalse()
        ->and($cf3j_filas->where('movimiento', true)->contains(fn ($cf3j_fila) => $cf3j_fila['codigo'] === '2010301101'))->toBeTrue();

    // Cada nivel suma lo mismo que las cuentas de movimiento de su clase
    foreach (['1', '2', '3'] as $cf3j_clase) {
        $cf3j_deClase = $cf3j_filas->filter(fn ($cf3j_fila) => $cf3j_fila['codigo'][0] === $cf3j_clase);
        foreach ([1, 2, 3, 4] as $cf3j_nivel) {
            $cf3j_menores = $cf3j_deClase->where('nivel', '<', $cf3j_nivel)->where('movimiento', true);
            expect($cf3j_deClase->where('nivel', $cf3j_nivel)->sum('importe') + $cf3j_menores->sum('importe'))
                ->toBe($cf3j_deClase->where('movimiento', true)->sum('importe'));
        }
    }
});

test('sin asiento de apertura arrastra los saldos y el resultado de la gestión anterior', function () {
    asientoGeneral($this, '2024-06-01', [['1010101001', 1000, 0], ['3010101001', 0, 1000]]);
    asientoGeneral($this, '2025-06-01', [['1010101001', 300, 0], ['4010102001', 0, 300]]);
    // El cierre no suma: el resultado de 2025 ya pasa solo a su cuenta
    asientoGeneral($this, '2025-12-31', [['4010102001', 300, 0], ['3010401001', 0, 300]], ['clase_asiento' => 'CIERRE']);
    asientoGeneral($this, '2026-02-01', [['1010101001', 50, 0], ['4010102001', 0, 50]]);

    verGeneral($this)->assertInertia(fn (Assert $page) => $page
        ->where('filas', fn ($cf3j_filas) => importesGeneral($cf3j_filas)['c1010101001'] === '1,350.00' && importesGeneral($cf3j_filas)['c3010401001'] === '350.00')
        ->where('cuadra', true)
        ->where('avisos', ['La gestión 2026 no tiene asiento de apertura: se usaron los saldos al 31 de diciembre de 2025.']));

    // El traspaso a resultados acumulados deja en la cuenta solo la utilidad del año
    asientoGeneral($this, '2026-03-01', [['3010401001', 300, 0], ['3010301001', 0, 300]]);
    verGeneral($this)->assertInertia(fn (Assert $page) => $page
        ->where('filas', fn ($cf3j_filas) => importesGeneral($cf3j_filas)['c3010301001'] === '300.00' && importesGeneral($cf3j_filas)['c3010401001'] === '50.00'));

    // Con apertura mandan sus saldos y no se suma dos veces la gestión anterior
    asientoGeneral($this, '2026-01-01', [['1010101001', 1300, 0], ['3010101001', 0, 1000], ['3010401001', 0, 300]], ['clase_asiento' => 'APERTURA']);
    verGeneral($this)->assertInertia(fn (Assert $page) => $page
        ->where('filas', fn ($cf3j_filas) => importesGeneral($cf3j_filas)['c1010101001'] === '1,350.00')->where('cuadra', true)->where('avisos', []));
});

test('no suman los anulados, el cierre ni lo posterior al corte; una pérdida resta en el patrimonio', function () {
    $cf3j_gasto = [['5020101001', 100, 0], ['1010101001', 0, 100]];
    asientoGeneral($this, '2026-02-01', $cf3j_gasto);
    asientoGeneral($this, '2026-02-01', $cf3j_gasto, ['estado' => 'ANULADO']);
    asientoGeneral($this, '2026-02-01', $cf3j_gasto, ['clase_asiento' => 'CIERRE']);
    asientoGeneral($this, '2026-08-01', $cf3j_gasto);

    verGeneral($this)->assertInertia(fn (Assert $page) => $page
        ->where('filas', fn ($cf3j_filas) => importesGeneral($cf3j_filas)['c1'] === '-100.00' && importesGeneral($cf3j_filas)['c3010401001'] === '-100.00')
        ->where('totales', ['activo' => '-100.00', 'pasivo_patrimonio' => '-100.00']));
});

test('una cuenta desactivada con saldo sigue en el balance y una sin saldo no sale', function () {
    ejemploGeneral($this);
    asientoGeneral($this, '2026-05-01', [['1010101002', 70, 0], ['1010101001', 0, 70]]);
    asientoGeneral($this, '2026-05-02', [['1010101001', 70, 0], ['1010101002', 0, 70]]);
    Cuenta::where('codigo_cuenta', '1010102001')->update(['estado' => false]);

    verGeneral($this)->assertInertia(fn (Assert $page) => $page->where('cuadra', true)
        ->where('filas', fn ($cf3j_filas) => isset(importesGeneral($cf3j_filas)['c1010102001']) && ! isset(importesGeneral($cf3j_filas)['c1010101002'])));
});

test('un asiento que no cuadra se avisa', function () {
    asientoGeneral($this, '2026-02-01', [['1010101001', 100, 0], ['3010101001', 0, 90]]);

    verGeneral($this)->assertInertia(fn (Assert $page) => $page->where('cuadra', false)->where('totales', ['activo' => '100.00', 'pasivo_patrimonio' => '90.00']));
});

test('el corte es hoy en la gestión en curso y el 31 de diciembre en la anterior', function () {
    foreach ([[[], '2026-07-10', false], [['gestion' => 2026], '2026-07-10', false], [['gestion' => 2025], '2025-12-31', true], [['gestion' => 2020], '2026-07-10', false],
        [['hasta' => '2026-12-31'], '2026-12-31', true], [['hasta' => '2025-06-30', 'gestion' => 2026], '2025-06-30', false], [['hasta' => '2020-01-01'], '2025-01-01', false],
        [['hasta' => ['x'], 'gestion' => ['x']], '2026-07-10', false]] as [$cf3j_filtros, $cf3j_hasta, $cf3j_anual]) {
        verGeneral($this, $cf3j_filtros)->assertInertia(fn (Assert $page) => $page
            ->where('corte.hasta', $cf3j_hasta)->where('corte.desde', substr($cf3j_hasta, 0, 4).'-01-01')->where('corte.gestion', (int) substr($cf3j_hasta, 0, 4))->where('corte.anual', $cf3j_anual));
    }
});

test('el Excel tiene la estructura de iContab, con valores sin fórmulas', function () {
    ejemploGeneral($this);
    $cf3j_hoja = excelGeneral($this, ['hasta' => '2026-12-31']);

    // Encabezado y títulos en las mismas celdas
    expect($cf3j_hoja->getTitle())->toBe('BalanceGeneral');
    foreach (['A1' => config('empresa.nombre'), 'A2' => 'NIT: '.config('empresa.nit'), 'A3' => 'ORURO - BOLIVIA', 'B4' => 'BALANCE GENERAL', 'B5' => null,
        'B6' => 'Al 31 de Diciembre de 2026', 'B7' => '(Expresado en Bolivianos)', 'B10' => null, 'A11' => 'CUENTA', 'B11' => 'NOMBRE DE LA CUENTA', 'C11' => 'NOTA', 'D11' => 'BOLIVIANOS',
        // Sangría de cuatro espacios por nivel y nota solo en el nivel 4
        'B12' => 'ACTIVO', 'C12' => null, 'B13' => '    ACTIVO CORRIENTE', 'C13' => null, 'B14' => '        EFECTIVO Y EQUIVALENTES DE EFECTIVO',
        'B15' => '            CAJA', 'C15' => 'NOTA 5', 'C16' => null, 'C17' => 'NOTA 6', 'C21' => 'NOTA 7',
        // Una fila en blanco y los totales
        'B39' => null, 'B40' => 'TOTAL ACTIVO', 'B41' => 'TOTAL PASIVO + PATRIMONIO NETO'] as $cf3j_celda => $cf3j_valor) {
        expect($cf3j_hoja->getCell($cf3j_celda)->getValue())->toBe($cf3j_valor, $cf3j_celda);
    }
    expect($cf3j_hoja->getCell('B16')->getValue())->toStartWith(str_repeat(' ', 16).'CAJA')
        ->and($cf3j_hoja->getCell('A16')->getValue())->toEqual(1010101001)
        ->and($cf3j_hoja->getCell('A16')->getDataType())->toBe('n')
        ->and($cf3j_hoja->getCell('D40')->getValue())->toEqual(56400)
        ->and($cf3j_hoja->getCell('D41')->getValue())->toEqual(56400)
        ->and($cf3j_hoja->getCell('D41')->getFormattedValue())->toBe('56,400.00')
        ->and($cf3j_hoja->getStyle('B12')->getFont()->getUnderline())->toBe('single')
        ->and($cf3j_hoja->getStyle('B14')->getFont()->getColor()->getRGB())->toBe('0000FF')
        ->and($cf3j_hoja->getHighestRow())->toBe(41);
    foreach ($cf3j_hoja->getCoordinates() as $cf3j_celda) {
        expect($cf3j_hoja->getCell($cf3j_celda)->getDataType())->not->toBe('f');
    }
});

test('la hoja para el SIAT es la misma, sin códigos de cuenta ni colores', function () {
    ejemploGeneral($this);
    $cf3j_balance = new BalanceGeneral(Periodo::alCorte('2026-12-31'));
    [$cf3j_separada, $cf3j_siat] = array_map(function (bool $cf3j_conCodigos) use ($cf3j_balance) {
        $cf3j_hoja = (new Spreadsheet)->getActiveSheet();
        (new HojaBalanceGeneral($cf3j_balance, $cf3j_conCodigos))->escribir($cf3j_hoja);

        return $cf3j_hoja;
    }, [true, false]);

    expect((new HojaBalanceGeneral($cf3j_balance, false))->nombreSiat())->toBe('BG')
        ->and($cf3j_siat->rangeToArray('B1:D41'))->toBe($cf3j_separada->rangeToArray('B1:D41'))
        ->and(array_filter(array_merge(...$cf3j_siat->rangeToArray('A4:A41'))))->toBe([])
        ->and($cf3j_siat->getStyle('B14')->getFont()->getColor()->getRGB())->toBe('000000');
});

test('el PDF se descarga en carta vertical, con y sin movimientos', function () {
    $this->actingAs($this->contador);
    $this->get(route('reportes.balance_general.exportar', 'pdf'))->assertOk();
    ejemploGeneral($this);
    $cf3j_pdf = $this->get(route('reportes.balance_general.exportar', ['formato' => 'pdf', 'hasta' => '2026-12-31']))->assertDownload('balance-general-2026-12-31.pdf');
    expect(substr($cf3j_pdf->getContent(), 0, 4))->toBe('%PDF')->and($cf3j_pdf->getContent())->toContain('612.000 792.000');
    $this->get('/reportes/balance-general/exportar/csv')->assertNotFound();
});

test('el balance exige su permiso, y descargarlo también el de exportar', function () {
    $cf3j_rol = Role::create(['name' => 'CONSULTA']);
    $this->actingAs(Usuario::factory()->create()->assignRole($cf3j_rol));

    $this->get(route('reportes.balance_general'))->assertForbidden();
    $cf3j_rol->givePermissionTo('reportes.balance_general');
    $this->get(route('reportes.balance_general'))->assertOk();
    $this->get(route('reportes.balance_general.exportar', 'pdf'))->assertForbidden();
});
