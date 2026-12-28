<?php

// Estado de resultados: árbol de ingresos y egresos, totales, qué asientos suman, corte, estructura de iContab, permisos, Excel y PDF

use App\Exports\Hojas\HojaEstadoResultados;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Entidad;
use App\Models\Usuario;
use App\Reportes\BalanceGeneral;
use App\Reportes\EstadoResultados;
use App\Reportes\Periodo;
use App\Reportes\SumasYSaldos;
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
function asientoResultado($cf3j_prueba, string $cf3j_fecha, array $cf3j_lineas, array $cf3j_cambios = []): Comprobante
{
    static $cf3j_correlativo = 0;
    $cf3j_dia = Carbon::parse($cf3j_fecha);

    $cf3j_comprobante = Comprobante::create([
        'tipo_comprobante' => 'TRASPASO', 'clase_asiento' => 'NORMAL', 'fecha' => $cf3j_fecha, 'gestion' => $cf3j_dia->year, 'mes' => $cf3j_dia->month,
        'numero_correlativo' => ++$cf3j_correlativo, 'entidad_id' => $cf3j_prueba->entidad->id, 'usuario_id' => $cf3j_prueba->contador->id,
        'moneda' => 'BOB', 'glosa_general' => 'Asiento de prueba de resultados', 'estado' => 'VIGENTE', ...$cf3j_cambios,
    ]);
    foreach ($cf3j_lineas as $cf3j_orden => [$cf3j_codigo, $cf3j_debe, $cf3j_haber]) {
        $cf3j_comprobante->detalles()->create(['cuenta_id' => Cuenta::where('codigo_cuenta', $cf3j_codigo)->value('id'), 'orden' => $cf3j_orden + 1, 'debe' => $cf3j_debe, 'haber' => $cf3j_haber]);
    }

    return $cf3j_comprobante;
}

// Un movimiento en cada grupo de ingresos y egresos: utilidad de 19,250
function ejemploResultados($cf3j_prueba): void
{
    asientoResultado($cf3j_prueba, '2026-01-01', [['1010102001', 5000, 0], ['3010101001', 0, 5000]], ['clase_asiento' => 'APERTURA']);
    asientoResultado($cf3j_prueba, '2026-02-01', [['1010102001', 50000, 0], ['4010102101', 0, 20000], ['4010102102', 0, 10000], ['4010102601', 0, 20000]]);
    asientoResultado($cf3j_prueba, '2026-02-10', [['5010301002', 1000, 0], ['5010102101', 9000, 0], ['1010102001', 0, 10000]]);
    asientoResultado($cf3j_prueba, '2026-03-01', [['5020101001', 12000, 0], ['5020504001', 3000, 0], ['5030304001', 2000, 0], ['1010102001', 0, 17000]]);
    asientoResultado($cf3j_prueba, '2026-04-01', [['1010102001', 1500, 0], ['4030112001', 0, 1500]]);
    asientoResultado($cf3j_prueba, '2026-05-01', [['5040106001', '100.50', 0], ['5060103001', '200.25', 0], ['1010102001', 0, '300.75']]);
    asientoResultado($cf3j_prueba, '2026-06-01', [['1010102001', '50.75', 0], ['4040103001', 0, '50.75']]);
    asientoResultado($cf3j_prueba, '2026-07-10', [['5020503001', 5000, 0], ['2010406001', 0, 5000]], ['clase_asiento' => 'AJUSTE']);
}

// Página del estado de resultados
function verResultados($cf3j_prueba, array $cf3j_filtros = [])
{
    return $cf3j_prueba->actingAs($cf3j_prueba->contador)->get(route('reportes.estado_resultados', $cf3j_filtros))->assertOk();
}

// Importe de cada código en la página: ['c401' => '1,000.00']
function importesResultados($cf3j_filas): array
{
    return collect($cf3j_filas)->mapWithKeys(fn ($cf3j_fila) => ['c'.$cf3j_fila['codigo'] => $cf3j_fila['importe']])->all();
}

test('muestra el árbol de ingresos y egresos, con el nivel 6 bajo su cuenta de nivel 4', function () {
    asientoResultado($this, '2026-02-01', [['1010102001', 30000, 0], ['4010102101', 0, 20000], ['4010102102', 0, 10000]]);
    asientoResultado($this, '2026-03-01', [['5020101001', '12000.50', 0], ['1010102001', 0, '12000.50']]);

    verResultados($this)->assertInertia(fn (Assert $page) => $page->component('reportes/EstadoResultados')
        ->where('descripcion', 'Por el periodo terminado al 10 de Julio de 2026')
        ->where('filas', fn ($cf3j_filas) => importesResultados($cf3j_filas) === [
            'c4' => '30,000.00', 'c401' => '30,000.00', 'c40101' => '30,000.00', 'c4010102' => '30,000.00', 'c4010102101' => '20,000.00', 'c4010102102' => '10,000.00',
            'c5' => '12,000.50', 'c502' => '12,000.50', 'c50201' => '12,000.50', 'c5020101' => '12,000.50', 'c5020101001' => '12,000.50',
        ] && collect($cf3j_filas)->firstWhere('codigo', '4010102101')['nivel'] === 5)
        ->where('totales', ['ingresos' => '30,000.00', 'gastos' => '12,000.50', 'resultado' => '17,999.50'])
        ->where('esPerdida', false)
        ->where('avisos', []));
});

test('el resultado es igual al de sumas y saldos y al que muestra el balance general', function () {
    ejemploResultados($this);
    $cf3j_periodo = Periodo::alCorte();
    $cf3j_deResultados = (new SumasYSaldos($cf3j_periodo))->cuentas()->whereIn('clase', ['4', '5']);
    $cf3j_estado = new EstadoResultados($cf3j_periodo);

    expect($cf3j_estado->totales())->toBe(['ingresos' => 5155075, 'gastos' => 3230075, 'resultado' => 1925000])
        ->and($cf3j_deResultados->sum('acreedor') - $cf3j_deResultados->sum('deudor'))->toBe(1925000)
        ->and(array_column((new BalanceGeneral($cf3j_periodo))->filas(), 'importe', 'codigo')['3010401001'])->toBe(1925000)
        // Los totales son la suma de las cuentas de movimiento
        ->and(collect($cf3j_estado->filas())->where('movimiento', true)->sum(fn ($cf3j_fila) => $cf3j_fila['codigo'][0] === '4' ? $cf3j_fila['importe'] : -$cf3j_fila['importe']))->toBe(1925000);
});

test('una pérdida es un resultado negativo', function () {
    asientoResultado($this, '2026-02-01', [['5020101001', '1500.50', 0], ['1010102001', 0, '1500.50']]);

    verResultados($this)->assertInertia(fn (Assert $page) => $page->where('esPerdida', true)
        ->where('totales', ['ingresos' => '0.00', 'gastos' => '1,500.50', 'resultado' => '-1,500.50']));
});

test('no suman el cierre, los anulados, los dólares, la otra gestión ni lo posterior al corte', function () {
    $cf3j_lineas = [['1010101001', 100, 0], ['4010102001', 0, 100]];
    asientoResultado($this, '2025-12-31', $cf3j_lineas);
    asientoResultado($this, '2026-01-31', $cf3j_lineas);
    asientoResultado($this, '2026-03-01', $cf3j_lineas);
    asientoResultado($this, '2026-02-01', $cf3j_lineas, ['estado' => 'ANULADO']);
    asientoResultado($this, '2026-02-01', [['4010102001', 100, 0], ['3010401001', 0, 100]], ['clase_asiento' => 'CIERRE']);
    $cf3j_dolares = asientoResultado($this, '2026-02-01', $cf3j_lineas, ['moneda' => 'USD', 'tipo_cambio' => '6.96']);
    // En dólares, pero sin ingresos ni egresos: no hace falta avisar
    asientoResultado($this, '2026-02-01', [['1010101001', 100, 0], ['1010102001', 0, 100]], ['moneda' => 'USD', 'tipo_cambio' => '6.96']);
    asientoResultado($this, '2026-02-28', [['1010101001', 7, 0], ['4010102001', 0, 7]]);

    verResultados($this, ['hasta' => '2026-02-28'])->assertInertia(fn (Assert $page) => $page
        ->where('totales.resultado', '107.00')
        ->where('avisos', ['No incluye 1 comprobante en dólares: '.$cf3j_dolares->numeroFormateado().'.']));
    // La gestión anterior se ve completa, con lo suyo
    verResultados($this, ['gestion' => 2025])->assertInertia(fn (Assert $page) => $page
        ->where('descripcion', 'Por el periodo terminado al 31 de Diciembre de 2025')->where('totales.resultado', '100.00')->where('avisos', []));
});

test('avisa si un asiento de cierre se registró con otra clase', function () {
    asientoResultado($this, '2026-02-01', [['1010101001', 100, 0], ['4010102001', 0, 100]]);
    $cf3j_cierre = asientoResultado($this, '2026-02-02', [['4010102001', 100, 0], ['3010401001', 0, 100]]);
    // El traspaso a resultados acumulados no usa ingresos ni egresos: no es un cierre
    asientoResultado($this, '2026-02-03', [['3010401001', 100, 0], ['3010301001', 0, 100]]);

    verResultados($this)->assertInertia(fn (Assert $page) => $page
        ->where('avisos', ['Parecen asientos de cierre, pero no tienen la clase «Cierre» y cambian este resultado: '.$cf3j_cierre->numeroFormateado().'.']));
});

test('un grupo nuevo de ingresos o egresos también suma', function () {
    foreach ([['4', '405'], ['5', '507']] as [$cf3j_raiz, $cf3j_codigo]) {
        Cuenta::create(['codigo_cuenta' => $cf3j_codigo, 'nombre_cuenta' => "GRUPO {$cf3j_codigo}", 'nivel' => 2, 'cuenta_padre_id' => Cuenta::where('codigo_cuenta', $cf3j_raiz)->value('id'), 'acepta_movimiento' => true, 'estado' => true]);
    }
    asientoResultado($this, '2026-02-01', [['507', 40, 0], ['1010101001', 60, 0], ['405', 0, 100]]);

    verResultados($this)->assertInertia(fn (Assert $page) => $page
        ->where('filas', fn ($cf3j_filas) => importesResultados($cf3j_filas) === ['c4' => '100.00', 'c405' => '100.00', 'c5' => '40.00', 'c507' => '40.00'])
        ->where('totales.resultado', '60.00'));
});

test('el corte es hoy por defecto y una fecha no válida se corrige', function () {
    foreach ([[[], '2026-07-10'], [['hasta' => '2026-05-13'], '2026-05-13'], [['hasta' => ['x']], '2026-07-10'], [['hasta' => '2020-01-01'], '2025-01-01']] as [$cf3j_filtros, $cf3j_hasta]) {
        verResultados($this, $cf3j_filtros)->assertInertia(fn (Assert $page) => $page
            ->where('corte.hasta', $cf3j_hasta)->where('corte.desde', substr($cf3j_hasta, 0, 4).'-01-01'));
    }
});

test('el Excel tiene la estructura de iContab, con valores sin fórmulas', function () {
    asientoResultado($this, '2026-02-01', [['1010102001', 30000, 0], ['4010102101', 0, 30000]]);
    asientoResultado($this, '2026-03-01', [['5020101001', 12000, 0], ['1010102001', 0, 12000]]);
    $cf3j_respuesta = $this->actingAs($this->contador)->get(route('reportes.estado_resultados.exportar', ['formato' => 'xlsx', 'hasta' => '2026-12-31']))
        ->assertOk()->assertDownload('estado-de-resultados-2026-12-31.xlsx');
    $cf3j_archivo = tempnam(sys_get_temp_dir(), 'resultados');
    file_put_contents($cf3j_archivo, $cf3j_respuesta->streamedContent());
    $cf3j_libro = IOFactory::createReader('Xlsx')->load($cf3j_archivo);
    unlink($cf3j_archivo);
    $cf3j_hoja = $cf3j_libro->getActiveSheet();

    expect($cf3j_libro->getSheetCount())->toBe(1)->and($cf3j_hoja->getTitle())->toBe('EstadoResultados');
    foreach (['A1' => config('empresa.nombre'), 'A2' => 'NIT: '.config('empresa.nit'), 'B4' => 'ESTADO DE RESULTADOS', 'B5' => null,
        'B6' => 'Por el periodo terminado al 31 de Diciembre de 2026', 'B7' => '(Expresado en Bolivianos)', 'B10' => null,
        'A11' => 'CUENTA', 'B11' => 'NOMBRE DE LA CUENTA', 'C11' => 'BOLIVIANOS', 'D11' => null,
        'B12' => 'INGRESOS', 'B17' => 'EGRESOS', 'B22' => null,
        'B23' => 'TOTAL INGRESOS', 'B24' => 'TOTAL GASTOS', 'B25' => 'RESULTADO DE LA GESTIÓN'] as $cf3j_celda => $cf3j_valor) {
        expect($cf3j_hoja->getCell($cf3j_celda)->getValue())->toBe($cf3j_valor, $cf3j_celda);
    }
    foreach (['A16' => 4010102101, 'C16' => 30000, 'C17' => 12000, 'C23' => 30000, 'C24' => 12000, 'C25' => 18000] as $cf3j_celda => $cf3j_valor) {
        expect($cf3j_hoja->getCell($cf3j_celda)->getValue())->toEqual($cf3j_valor, $cf3j_celda);
    }
    expect($cf3j_hoja->getHighestRow())->toBe(25)->and($cf3j_hoja->getStyle('B25')->getFont()->getBold())->toBeTrue();
    foreach ($cf3j_hoja->getCoordinates() as $cf3j_celda) {
        expect($cf3j_hoja->getCell($cf3j_celda)->getDataType())->not->toBe('f');
    }
});

test('la hoja para el SIAT es la misma, sin códigos de cuenta ni colores', function () {
    ejemploResultados($this);
    $cf3j_estado = new EstadoResultados(Periodo::alCorte('2026-12-31'));
    [$cf3j_separada, $cf3j_siat] = array_map(function (bool $cf3j_conCodigos) use ($cf3j_estado) {
        $cf3j_hoja = (new Spreadsheet)->getActiveSheet();
        (new HojaEstadoResultados($cf3j_estado, $cf3j_conCodigos))->escribir($cf3j_hoja);

        return $cf3j_hoja;
    }, [true, false]);
    $cf3j_ultima = $cf3j_separada->getHighestRow();

    expect((new HojaEstadoResultados($cf3j_estado, false))->nombreSiat())->toBe('ER')
        ->and($cf3j_siat->rangeToArray("B1:C{$cf3j_ultima}"))->toBe($cf3j_separada->rangeToArray("B1:C{$cf3j_ultima}"))
        ->and(array_filter(array_merge(...$cf3j_siat->rangeToArray("A4:A{$cf3j_ultima}"))))->toBe([])
        ->and($cf3j_siat->getStyle('B14')->getFont()->getColor()->getRGB())->toBe('000000');
});

test('el PDF se descarga en carta vertical, con y sin movimientos', function () {
    $this->actingAs($this->contador);
    $this->get(route('reportes.estado_resultados.exportar', 'pdf'))->assertOk();
    ejemploResultados($this);
    $cf3j_pdf = $this->get(route('reportes.estado_resultados.exportar', 'pdf'))->assertDownload('estado-de-resultados-2026-07-10.pdf')->getContent();
    expect(substr($cf3j_pdf, 0, 4))->toBe('%PDF')->and($cf3j_pdf)->toContain('612.000 792.000');
    $this->get('/reportes/estado-de-resultados/exportar/csv')->assertNotFound();
});

test('el estado exige su permiso, y descargarlo también el de exportar', function () {
    $cf3j_rol = Role::create(['name' => 'CONSULTA']);
    $this->actingAs(Usuario::factory()->create()->assignRole($cf3j_rol));

    $this->get(route('reportes.estado_resultados'))->assertForbidden();
    $cf3j_rol->givePermissionTo('reportes.estado_resultados');
    $this->get(route('reportes.estado_resultados'))->assertOk();
    $this->get(route('reportes.estado_resultados.exportar', 'pdf'))->assertForbidden();
});
