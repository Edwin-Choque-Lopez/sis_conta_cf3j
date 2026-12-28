<?php

// Evolución del patrimonio: columnas, saldos iniciales, movimientos y finales, control con el balance, estructura de iContab, permisos, Excel y PDF

use App\Exports\Hojas\HojaEvolucionPatrimonio;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Entidad;
use App\Models\Usuario;
use App\Reportes\BalanceGeneral;
use App\Reportes\EvolucionPatrimonio;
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
function asientoPatrimonio($cf3j_prueba, string $cf3j_fecha, array $cf3j_lineas, array $cf3j_cambios = []): Comprobante
{
    static $cf3j_correlativo = 0;
    $cf3j_dia = Carbon::parse($cf3j_fecha);

    $cf3j_comprobante = Comprobante::create([
        'tipo_comprobante' => 'TRASPASO', 'clase_asiento' => 'NORMAL', 'fecha' => $cf3j_fecha, 'gestion' => $cf3j_dia->year, 'mes' => $cf3j_dia->month,
        'numero_correlativo' => ++$cf3j_correlativo, 'entidad_id' => $cf3j_prueba->entidad->id, 'usuario_id' => $cf3j_prueba->contador->id,
        'moneda' => 'BOB', 'glosa_general' => 'Asiento de prueba del patrimonio', 'estado' => 'VIGENTE', ...$cf3j_cambios,
    ]);
    foreach ($cf3j_lineas as $cf3j_orden => [$cf3j_codigo, $cf3j_debe, $cf3j_haber]) {
        $cf3j_comprobante->detalles()->create(['cuenta_id' => Cuenta::where('codigo_cuenta', $cf3j_codigo)->value('id'), 'orden' => $cf3j_orden + 1, 'debe' => $cf3j_debe, 'haber' => $cf3j_haber]);
    }

    return $cf3j_comprobante;
}

// Apertura con utilidad anterior de 300, su traspaso a resultados acumulados, dos reservas, un aporte y una utilidad de 50
function ejemploPatrimonio($cf3j_prueba): void
{
    asientoPatrimonio($cf3j_prueba, '2026-01-01', [['1010101001', 1300, 0], ['3010101001', 0, 1000], ['3010401001', 0, 300]], ['clase_asiento' => 'APERTURA']);
    asientoPatrimonio($cf3j_prueba, '2026-03-01', [['3010401001', 300, 0], ['3010301001', 0, 300]]);
    asientoPatrimonio($cf3j_prueba, '2026-03-02', [['3010301001', 30, 0], ['3010204001', 0, 10], ['3010204002', 0, 20]]);
    asientoPatrimonio($cf3j_prueba, '2026-04-01', [['1010101001', 500, 0], ['3010101001', 0, 500]]);
    asientoPatrimonio($cf3j_prueba, '2026-05-01', [['1010101001', 50, 0], ['4010102001', 0, 50]]);
}

// Página del estado
function verPatrimonio($cf3j_prueba, array $cf3j_filtros = [])
{
    return $cf3j_prueba->actingAs($cf3j_prueba->contador)->get(route('reportes.evolucion_patrimonio', $cf3j_filtros))->assertOk();
}

// Filas de la página: [nombre, ...importes, total]
function filasPatrimonio($cf3j_filas): array
{
    return collect($cf3j_filas)->map(fn ($cf3j_fila) => [$cf3j_fila['nombre'], ...$cf3j_fila['importes'], $cf3j_fila['total']])->all();
}

test('cada cuenta de nivel 4 tiene su columna y su movimiento en el cruce', function () {
    ejemploPatrimonio($this);

    verPatrimonio($this)->assertInertia(fn (Assert $page) => $page->component('reportes/EvolucionPatrimonio')
        ->where('descripcion', 'Al 10 de Julio de 2026')
        ->where('columnas', fn ($cf3j_columnas) => collect($cf3j_columnas)->pluck('nombre', 'codigo')->all() === [
            3010101 => 'CAPITAL', 3010204 => 'OTRAS RESERVAS', 3010301 => 'RESULTADOS ACUMULADOS', 3010401 => 'UTILIDAD DE LA GESTION',
        ])
        ->where('filas', fn ($cf3j_filas) => filasPatrimonio($cf3j_filas) === [
            ['SALDOS AL INICIO', '1,000.00', '', '', '300.00', '1,300.00'],
            ['CAPITAL', '500.00', '', '', '', '500.00'],
            // Las dos reservas se suman en su cuenta de nivel 4
            ['OTRAS RESERVAS', '', '30.00', '', '', '30.00'],
            ['RESULTADOS ACUMULADOS', '', '', '270.00', '', '270.00'],
            // Sale la utilidad anterior (300) y entra la de la gestión (50)
            ['UTILIDAD DE LA GESTION', '', '', '', '-250.00', '-250.00'],
            ['SALDOS AL FINAL DEL PERIODO', '1,500.00', '30.00', '270.00', '50.00', '1,850.00'],
        ])
        ->where('avisos', []));
});

test('el total es el patrimonio del balance general y las filas suman el saldo final', function () {
    // Todas las cuentas de patrimonio con un importe distinto, más una pérdida, contra la caja
    $cf3j_lineas = Cuenta::where('acepta_movimiento', true)->get()->filter(fn (Cuenta $cf3j_cuenta) => $cf3j_cuenta->raiz()->codigo_cuenta === '3')->values()
        ->map(fn (Cuenta $cf3j_cuenta, int $cf3j_indice) => [$cf3j_cuenta->codigo_cuenta, 0, 100 + $cf3j_indice])->all();
    $cf3j_total = array_sum(array_column($cf3j_lineas, 2));
    asientoPatrimonio($this, '2026-01-01', [['1010101001', $cf3j_total, 0], ...$cf3j_lineas], ['clase_asiento' => 'APERTURA']);
    asientoPatrimonio($this, '2026-02-01', [['1010101001', $cf3j_total, 0], ...$cf3j_lineas]);
    asientoPatrimonio($this, '2026-03-01', [['5020101001', '70.35', 0], ['1010101001', 0, '70.35']]);

    $cf3j_periodo = Periodo::alCorte();
    $cf3j_evolucion = new EvolucionPatrimonio($cf3j_periodo);
    $cf3j_filas = collect($cf3j_evolucion->filas());
    expect($cf3j_evolucion->columnas())->toHaveCount(Cuenta::where('nivel', 4)->where('codigo_cuenta', 'like', '3%')->count())
        ->and($cf3j_evolucion->total())->toBe($cf3j_total * 200 - 7035)
        ->and(array_column((new BalanceGeneral($cf3j_periodo))->filas(), 'importe', 'codigo')['3'])->toBe($cf3j_evolucion->total())
        ->and($cf3j_filas->where('tipo', '!=', 'final')->sum('total'))->toBe($cf3j_evolucion->total());
    foreach ($cf3j_evolucion->columnas() as ['id' => $cf3j_id]) {
        expect($cf3j_filas->where('tipo', '!=', 'final')->sum(fn ($cf3j_fila) => $cf3j_fila['importes'][$cf3j_id]))->toBe($cf3j_filas->last()['importes'][$cf3j_id]);
    }
});

test('sin asiento de apertura empieza con los saldos finales de la gestión anterior', function () {
    asientoPatrimonio($this, '2025-06-01', [['1010101001', 1000, 0], ['3010101001', 0, 1000]]);
    asientoPatrimonio($this, '2025-07-01', [['1010101001', 300, 0], ['4010102001', 0, 300]]);
    asientoPatrimonio($this, '2025-12-31', [['4010102001', 300, 0], ['3010401001', 0, 300]], ['clase_asiento' => 'CIERRE']);

    // Una cuenta sin movimiento conserva su columna, sin fila propia
    verPatrimonio($this)->assertInertia(fn (Assert $page) => $page
        ->where('filas', fn ($cf3j_filas) => filasPatrimonio($cf3j_filas) === [
            ['SALDOS AL INICIO', '1,000.00', '300.00', '1,300.00'], ['SALDOS AL FINAL DEL PERIODO', '1,000.00', '300.00', '1,300.00'],
        ])
        ->where('avisos', ['La gestión 2026 no tiene asiento de apertura: se usaron los saldos al 31 de diciembre de 2025.']));
    verPatrimonio($this, ['gestion' => 2025])->assertInertia(fn (Assert $page) => $page
        ->where('filas', fn ($cf3j_filas) => filasPatrimonio($cf3j_filas) === [
            ['SALDOS AL INICIO', '', '', ''], ['CAPITAL', '1,000.00', '', '1,000.00'], ['UTILIDAD DE LA GESTION', '', '300.00', '300.00'], ['SALDOS AL FINAL DEL PERIODO', '1,000.00', '300.00', '1,300.00'],
        ]));
});

test('una cuenta que vuelve a cero muestra su movimiento y su saldo final en cero', function () {
    asientoPatrimonio($this, '2026-01-01', [['1010101001', 100, 0], ['3010204002', 0, 40], ['3010101001', 0, 60]], ['clase_asiento' => 'APERTURA']);
    asientoPatrimonio($this, '2026-02-01', [['3010204002', 40, 0], ['3010101001', 0, 40]]);
    // Ni los anulados ni lo posterior al corte suman, y una cuenta sin saldos no tiene columna
    asientoPatrimonio($this, '2026-02-02', [['3010301001', 40, 0], ['3010101001', 0, 40]], ['estado' => 'ANULADO']);
    asientoPatrimonio($this, '2026-08-01', [['3010301001', 40, 0], ['3010101001', 0, 40]]);

    verPatrimonio($this)->assertInertia(fn (Assert $page) => $page->has('columnas', 2)
        ->where('filas', fn ($cf3j_filas) => filasPatrimonio($cf3j_filas) === [
            ['SALDOS AL INICIO', '60.00', '40.00', '100.00'], ['CAPITAL', '40.00', '', '40.00'], ['OTRAS RESERVAS', '', '-40.00', '-40.00'], ['SALDOS AL FINAL DEL PERIODO', '100.00', '0.00', '100.00'],
        ]));
});

test('el Excel tiene la estructura de iContab, con valores sin fórmulas', function () {
    // El mismo caso del archivo de iContab: un ajuste de reservas de -120 y una utilidad de 316.70
    asientoPatrimonio($this, '2026-02-01', [['3010205001', 120, 0], ['1010101001', 0, 120]]);
    asientoPatrimonio($this, '2026-03-01', [['1010101001', '316.70', 0], ['4010102001', 0, '316.70']]);
    $cf3j_respuesta = $this->actingAs($this->contador)->get(route('reportes.evolucion_patrimonio.exportar', ['formato' => 'xlsx', 'hasta' => '2026-12-31']))
        ->assertOk()->assertDownload('evolucion-del-patrimonio-2026-12-31.xlsx');
    $cf3j_archivo = tempnam(sys_get_temp_dir(), 'patrimonio');
    file_put_contents($cf3j_archivo, $cf3j_respuesta->streamedContent());
    $cf3j_libro = IOFactory::createReader('Xlsx')->load($cf3j_archivo);
    unlink($cf3j_archivo);
    $cf3j_hoja = $cf3j_libro->getActiveSheet();

    expect($cf3j_libro->getSheetCount())->toBe(1)->and($cf3j_hoja->getTitle())->toBe('EvolucionPatrimonio')
        ->and($cf3j_hoja->getCell('A1')->getValue())->toBe(config('empresa.nombre'))
        ->and($cf3j_hoja->getCell('B4')->getValue())->toBe('ESTADO DE EVOLUCIÓN DEL PATRIMONIO')
        ->and($cf3j_hoja->getCell('B6')->getValue())->toBe('Al 31 de Diciembre de 2026')
        ->and($cf3j_hoja->getCell('B7')->getValue())->toBe('(Expresado en Bolivianos)')
        // Las mismas celdas llenas y vacías que en iContab
        ->and($cf3j_hoja->rangeToArray('A10:D14', null, false, false))->toEqual([
            ['DETALLE', 'AJUSTE DE RESERVAS PATRIMONIALES', 'UTILIDAD DE LA GESTION', 'TOTAL PATRIMONIO'],
            ['SALDOS AL INICIO', null, null, null],
            ['AJUSTE DE RESERVAS PATRIMONIALES', -120, null, -120],
            ['UTILIDAD DE LA GESTION', null, 316.7, 316.7],
            ['SALDOS AL FINAL DEL PERIODO', -120, 316.7, 196.7],
        ])
        ->and($cf3j_hoja->getHighestRow())->toBe(14)
        ->and($cf3j_hoja->getStyle('D14')->getFont()->getBold())->toBeTrue()
        ->and($cf3j_hoja->getStyle('A13')->getFont()->getBold())->toBeFalse()
        ->and($cf3j_hoja->getStyle('B12')->getNumberFormat()->getFormatCode())->toBe('#,##0.00')
        ->and($cf3j_hoja->getRowDimension(10)->getRowHeight())->toEqual(39)
        ->and($cf3j_hoja->getPageSetup()->getOrientation())->toBe('landscape');
    foreach ($cf3j_hoja->getCoordinates() as $cf3j_celda) {
        expect($cf3j_hoja->getCell($cf3j_celda)->getDataType())->not->toBe('f');
    }

    // La hoja del SIAT es igual: este estado no lleva códigos ni colores
    $cf3j_estado = new HojaEvolucionPatrimonio(new EvolucionPatrimonio(Periodo::alCorte('2026-12-31')), false);
    $cf3j_siat = (new Spreadsheet)->getActiveSheet();
    $cf3j_estado->escribir($cf3j_siat);
    expect($cf3j_estado->nombreSiat())->toBe('EEP')->and($cf3j_siat->rangeToArray('A1:D14'))->toEqual($cf3j_hoja->rangeToArray('A1:D14'));
});

test('el PDF se descarga en carta horizontal, con y sin movimientos', function () {
    $this->actingAs($this->contador);
    $this->get(route('reportes.evolucion_patrimonio.exportar', 'pdf'))->assertOk();
    $this->get(route('reportes.evolucion_patrimonio.exportar', 'xlsx'))->assertOk();
    ejemploPatrimonio($this);
    $cf3j_pdf = $this->get(route('reportes.evolucion_patrimonio.exportar', 'pdf'))->assertDownload('evolucion-del-patrimonio-2026-07-10.pdf')->getContent();
    expect(substr($cf3j_pdf, 0, 4))->toBe('%PDF')->and($cf3j_pdf)->toContain('792.000 612.000');
    $this->get('/reportes/evolucion-del-patrimonio/exportar/csv')->assertNotFound();
});

test('el estado exige su permiso, y descargarlo también el de exportar', function () {
    $cf3j_rol = Role::create(['name' => 'CONSULTA']);
    $this->actingAs(Usuario::factory()->create()->assignRole($cf3j_rol));

    $this->get(route('reportes.evolucion_patrimonio'))->assertForbidden();
    $cf3j_rol->givePermissionTo('reportes.evolucion_patrimonio');
    $this->get(route('reportes.evolucion_patrimonio'))->assertOk();
    $this->get(route('reportes.evolucion_patrimonio.exportar', 'pdf'))->assertForbidden();
});
