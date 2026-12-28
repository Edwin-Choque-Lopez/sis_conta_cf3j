<?php

// Estado de resultados: rubros, resultados, qué asientos suman, niveles, fechas, permisos, Excel y PDF

use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Entidad;
use App\Models\Usuario;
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

// Un movimiento en cada rubro del estado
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

// Total de cada rubro y resultado: clave => importe
function totalesResultados($cf3j_filas): array
{
    return collect($cf3j_filas)->where('tipo', '!=', 'cuenta')->pluck('total', 'clave')->all();
}

test('cada cuenta va en su rubro y los resultados se calculan en orden', function () {
    ejemploResultados($this);

    verResultados($this)->assertInertia(fn (Assert $page) => $page->component('reportes/EstadoResultados')
        ->where('descripcion', 'Del 1 de Enero de 2026 al 10 de Julio de 2026')
        ->where('filas', fn ($cf3j_filas) => totalesResultados($cf3j_filas) === [
            'ingresos' => '50,000.00', 'devoluciones' => '1,000.00', 'ingresos_netos' => '49,000.00',
            'costos' => '9,000.00', 'bruta' => '40,000.00',
            'administracion' => '15,000.00', 'comercializacion' => '2,000.00', 'operativa' => '23,000.00',
            'otros_ingresos' => '1,500.00', 'financieros' => '100.50', 'ajustes_ingreso' => '50.75', 'ajustes_egreso' => '200.25', 'antes_impuestos' => '24,250.00',
            'iue' => '5,000.00', 'neta' => '19,250.00',
        ])
        ->where('esPerdida', false)
        ->where('avisos', []));
});

test('la utilidad es igual a las clases 4 y 5 de sumas y saldos', function () {
    ejemploResultados($this);
    $cf3j_periodo = Periodo::desdeInicioDeGestion();
    $cf3j_deResultados = (new SumasYSaldos($cf3j_periodo))->cuentas()->whereIn('clase', ['4', '5']);

    foreach (array_keys(EstadoResultados::NIVELES) as $cf3j_nivel) {
        expect((new EstadoResultados($cf3j_periodo, $cf3j_nivel))->resultado())
            ->toBe($cf3j_deResultados->sum('acreedor') - $cf3j_deResultados->sum('deudor'))->toBe(1925000);
    }
});

test('el nivel agrupa las cuentas y uno que no existe vuelve al quinto', function () {
    ejemploResultados($this);
    $cf3j_ingresos = fn ($cf3j_filas) => collect($cf3j_filas)->where('tipo', 'cuenta')->where('clave', 'ingresos')->pluck('parcial', 'codigo')->all();

    foreach ([
        '4' => ['4010102' => '50,000.00'],
        '5' => ['4010102100' => '30,000.00', '4010102600' => '20,000.00'],
        '6' => ['4010102101' => '20,000.00', '4010102102' => '10,000.00', '4010102601' => '20,000.00'],
    ] as $cf3j_nivel => $cf3j_esperadas) {
        verResultados($this, ['nivel' => $cf3j_nivel])->assertInertia(fn (Assert $page) => $page->where('filtros.nivel', $cf3j_nivel)
            ->where('filas', fn ($cf3j_filas) => $cf3j_ingresos($cf3j_filas) === $cf3j_esperadas));
    }
    foreach (['3', 'x', ['6']] as $cf3j_nivel) {
        verResultados($this, ['nivel' => $cf3j_nivel])->assertInertia(fn (Assert $page) => $page->where('filtros.nivel', 5));
    }
});

test('una pérdida cambia los títulos y va entre paréntesis', function () {
    asientoResultado($this, '2026-02-01', [['5020101001', '1500.50', 0], ['1010102001', 0, '1500.50']]);

    verResultados($this)->assertInertia(fn (Assert $page) => $page->where('esPerdida', true)
        ->where('filas', fn ($cf3j_filas) => collect($cf3j_filas)->last()['nombre'] === 'PÉRDIDA NETA DEL PERÍODO'
            && totalesResultados($cf3j_filas) === ['ingresos_netos' => '-', 'bruta' => '-', 'administracion' => '1,500.50', 'operativa' => '(1,500.50)', 'antes_impuestos' => '(1,500.50)', 'neta' => '(1,500.50)']));
});

test('no suman el cierre, los anulados, los dólares ni las fechas de fuera', function () {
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

    verResultados($this, ['desde' => '2026-02-01', 'hasta' => '2026-02-28'])->assertInertia(fn (Assert $page) => $page
        ->where('filas', fn ($cf3j_filas) => collect($cf3j_filas)->last()['total'] === '7.00')
        ->where('avisos', ['No incluye 1 comprobante en dólares: '.$cf3j_dolares->numeroFormateado().'.']));
});

test('avisa si un asiento de cierre se registró con otra clase', function () {
    asientoResultado($this, '2026-02-01', [['1010101001', 100, 0], ['4010102001', 0, 100]]);
    $cf3j_cierre = asientoResultado($this, '2026-02-02', [['4010102001', 100, 0], ['3010401001', 0, 100]]);

    verResultados($this)->assertInertia(fn (Assert $page) => $page->has('avisos', 1)
        ->where('avisos.0', fn (string $cf3j_aviso) => str_contains($cf3j_aviso, $cf3j_cierre->numeroFormateado())));
});

test('un grupo nuevo de ingresos o egresos sale en otros', function () {
    foreach ([['4', '405', '4010102001'], ['5', '507', '5020101001']] as [$cf3j_raiz, $cf3j_codigo]) {
        Cuenta::create(['codigo_cuenta' => $cf3j_codigo, 'nombre_cuenta' => "GRUPO {$cf3j_codigo}", 'nivel' => 2, 'cuenta_padre_id' => Cuenta::where('codigo_cuenta', $cf3j_raiz)->value('id'), 'acepta_movimiento' => true, 'estado' => true]);
    }
    asientoResultado($this, '2026-02-01', [['507', 40, 0], ['1010101001', 60, 0], ['405', 0, 100]]);

    verResultados($this)->assertInertia(fn (Assert $page) => $page->where('filas', function ($cf3j_filas) {
        $cf3j_totales = totalesResultados($cf3j_filas);

        return $cf3j_totales['otros_ingresos'] === '100.00' && $cf3j_totales['otros_egresos'] === '40.00' && $cf3j_totales['neta'] === '60.00';
    }));
});

test('por defecto va del 1 de enero a hoy y las fechas se limitan a una gestión visible', function () {
    foreach ([
        [[], '2026-01-01', '2026-07-10'],
        [['desde' => 'x', 'hasta' => '2026-05-01'], '2026-01-01', '2026-07-10'],
        [['desde' => ['x']], '2026-01-01', '2026-07-10'],
        [['desde' => '2026-04-05', 'hasta' => '2026-05-13'], '2026-04-05', '2026-05-13'],
        [['desde' => '2025-04-05', 'hasta' => '2026-05-13'], '2026-01-01', '2026-05-13'],
    ] as [$cf3j_filtros, $cf3j_desde, $cf3j_hasta]) {
        verResultados($this, $cf3j_filtros)->assertInertia(fn (Assert $page) => $page
            ->where('filtros.desde', $cf3j_desde)->where('filtros.hasta', $cf3j_hasta));
    }
});

test('el Excel lleva valores sin fórmulas', function () {
    ejemploResultados($this);
    $cf3j_respuesta = $this->actingAs($this->contador)->get(route('reportes.estado_resultados.exportar', 'xlsx'))
        ->assertOk()->assertDownload('estado-de-resultados-2026-01-01-a-2026-07-10.xlsx');
    $cf3j_archivo = tempnam(sys_get_temp_dir(), 'resultados');
    file_put_contents($cf3j_archivo, $cf3j_respuesta->streamedContent());
    $cf3j_hoja = IOFactory::createReader('Xlsx')->load($cf3j_archivo)->getActiveSheet();
    unlink($cf3j_archivo);

    $cf3j_ultima = $cf3j_hoja->getHighestDataRow();
    expect($cf3j_hoja->getCell('B6')->getValue())->toBe('INGRESOS OPERATIVOS')
        ->and($cf3j_hoja->getCell('A7')->getDataType())->toBe('s')
        ->and($cf3j_hoja->getCell('C7')->getValue())->toEqual(30000)
        ->and($cf3j_hoja->getCell("B{$cf3j_ultima}")->getValue())->toBe('UTILIDAD NETA DEL PERÍODO')
        ->and($cf3j_hoja->getCell("D{$cf3j_ultima}")->getValue())->toEqual(19250)
        ->and($cf3j_hoja->getPageSetup()->getOrientation())->toBe('portrait');
    foreach ($cf3j_hoja->getCoordinates() as $cf3j_celda) {
        expect($cf3j_hoja->getCell($cf3j_celda)->getDataType())->not->toBe('f');
    }
});

test('el PDF se descarga en carta vertical, con y sin movimientos', function () {
    $this->actingAs($this->contador);
    $this->get(route('reportes.estado_resultados.exportar', 'pdf'))->assertOk();
    ejemploResultados($this);
    $cf3j_pdf = $this->get(route('reportes.estado_resultados.exportar', ['formato' => 'pdf', 'nivel' => 6]))
        ->assertDownload('estado-de-resultados-2026-01-01-a-2026-07-10.pdf')->getContent();
    expect(substr($cf3j_pdf, 0, 4))->toBe('%PDF')->and($cf3j_pdf)->toContain('/MediaBox [0.000 0.000 612.000 792.000]');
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
