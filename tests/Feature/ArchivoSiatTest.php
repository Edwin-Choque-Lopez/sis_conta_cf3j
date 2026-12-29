<?php

// Archivo para el SIAT: las cuatro hojas, su estructura frente a la de iContab, controles, avisos, gestión elegida y permisos

use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\Entidad;
use App\Models\Gestion;
use App\Models\Usuario;
use App\Reportes\EstadosFinancieros;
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
function asientoSiat($cf3j_prueba, string $cf3j_fecha, array $cf3j_lineas, array $cf3j_cambios = []): Comprobante
{
    static $cf3j_correlativo = 0;
    $cf3j_dia = Carbon::parse($cf3j_fecha);

    $cf3j_comprobante = Comprobante::create([
        'tipo_comprobante' => 'TRASPASO', 'clase_asiento' => 'NORMAL', 'fecha' => $cf3j_fecha, 'gestion' => $cf3j_dia->year, 'mes' => $cf3j_dia->month,
        'numero_correlativo' => ++$cf3j_correlativo, 'entidad_id' => $cf3j_prueba->entidad->id, 'usuario_id' => $cf3j_prueba->contador->id,
        'moneda' => 'BOB', 'glosa_general' => 'Asiento de prueba del archivo', 'estado' => 'VIGENTE', ...$cf3j_cambios,
    ]);
    foreach ($cf3j_lineas as $cf3j_orden => [$cf3j_codigo, $cf3j_debe, $cf3j_haber]) {
        $cf3j_comprobante->detalles()->create(['cuenta_id' => Cuenta::where('codigo_cuenta', $cf3j_codigo)->value('id'), 'orden' => $cf3j_orden + 1, 'debe' => $cf3j_debe, 'haber' => $cf3j_haber]);
    }

    return $cf3j_comprobante;
}

// Gestión 2025: apertura, venta, sueldos con aporte por pagar (nivel 6), vehículo, depreciación, retiro y el asiento de cierre
function ejemploSiat($cf3j_prueba): void
{
    asientoSiat($cf3j_prueba, '2025-01-01', [['1010101001', 10000, 0], ['1010102001', 40000, 0], ['3010101001', 0, 45000], ['3010301001', 0, 5000]], ['clase_asiento' => 'APERTURA']);
    asientoSiat($cf3j_prueba, '2025-02-01', [['1010102001', '12000.55', 0], ['4010102101', 0, '12000.55']]);
    asientoSiat($cf3j_prueba, '2025-03-01', [['5020101001', 5000, 0], ['1010102001', 0, 4500], ['2010301101', 0, 500]]);
    asientoSiat($cf3j_prueba, '2025-04-01', [['1020303001', 20000, 0], ['1010102001', 0, 20000]]);
    asientoSiat($cf3j_prueba, '2025-10-01', [['3010301001', 1500, 0], ['1010102001', 0, 1500]]);
    asientoSiat($cf3j_prueba, '2025-12-31', [['5020401001', 1100, 0], ['1020401001', 0, 1100]], ['clase_asiento' => 'AJUSTE']);
    asientoSiat($cf3j_prueba, '2025-12-31', [['4010102101', '12000.55', 0], ['5020101001', 0, 5000], ['5020401001', 0, 1100], ['3010401001', 0, '5900.55']], ['clase_asiento' => 'CIERRE']);
}

// Página del archivo
function verSiat($cf3j_prueba, array $cf3j_filtros = [])
{
    return $cf3j_prueba->actingAs($cf3j_prueba->contador)->get(route('reportes.archivo_siat', $cf3j_filtros))->assertOk();
}

// Libro descargado
function libroSiat($cf3j_prueba, string $cf3j_ruta, array $cf3j_filtros, string $cf3j_nombre): Spreadsheet
{
    $cf3j_respuesta = $cf3j_prueba->actingAs($cf3j_prueba->contador)->get(route($cf3j_ruta, $cf3j_filtros))->assertOk()->assertDownload($cf3j_nombre);
    $cf3j_archivo = tempnam(sys_get_temp_dir(), 'siat');
    file_put_contents($cf3j_archivo, $cf3j_respuesta->streamedContent());
    $cf3j_libro = IOFactory::createReader('Xlsx')->load($cf3j_archivo);
    unlink($cf3j_archivo);

    return $cf3j_libro;
}

test('el archivo lleva las cuatro hojas del SIAT, sin códigos, colores ni fórmulas', function () {
    ejemploSiat($this);
    $cf3j_libro = libroSiat($this, 'reportes.archivo_siat.exportar', ['gestion' => 2025], 'SIAT-ESTADOSFINANCIEROS-'.config('empresa.nit').'-2025-12.xlsx');

    expect($cf3j_libro->getSheetNames())->toBe(['BG', 'ER', 'EEP', 'EFE'])->and($cf3j_libro->getActiveSheetIndex())->toBe(0);
    // Título, fecha y títulos de columna en las mismas celdas que en el archivo de iContab
    foreach (['BG' => ['B4' => 'BALANCE GENERAL', 'B6' => 'Al 31 de Diciembre de 2025', 'A11' => null, 'B11' => 'NOMBRE DE LA CUENTA', 'C11' => 'NOTA', 'D11' => 'BOLIVIANOS', 'B12' => 'ACTIVO'],
        'ER' => ['B4' => 'ESTADO DE RESULTADOS', 'B6' => 'Por el periodo terminado al 31 de Diciembre de 2025', 'A11' => null, 'B11' => 'NOMBRE DE LA CUENTA', 'C11' => 'BOLIVIANOS', 'B12' => 'INGRESOS'],
        'EEP' => ['B4' => 'ESTADO DE EVOLUCIÓN DEL PATRIMONIO', 'B6' => 'Al 31 de Diciembre de 2025', 'A10' => 'DETALLE', 'A11' => 'SALDOS AL INICIO'],
        'EFE' => ['C4' => 'ESTADO DE FLUJO DE EFECTIVO', 'C6' => 'Al 31 de Diciembre de 2025', 'E10' => 'GESTIÓN', 'A11' => null, 'B11' => 'VARIACION', 'G11' => 'VARIACIÓN', 'C12' => 'UTILIDAD DE LA GESTION'],
    ] as $cf3j_nombre => $cf3j_celdas) {
        $cf3j_hoja = $cf3j_libro->getSheetByName($cf3j_nombre);
        expect($cf3j_hoja->getCell('A1')->getValue())->toBe(config('empresa.nombre'))->and($cf3j_hoja->getCell('A2')->getValue())->toBe('NIT: '.config('empresa.nit'));
        foreach ($cf3j_celdas as $cf3j_celda => $cf3j_valor) {
            expect($cf3j_hoja->getCell($cf3j_celda)->getValue())->toBe($cf3j_valor, "{$cf3j_nombre} {$cf3j_celda}");
        }
        foreach ($cf3j_hoja->getCoordinates() as $cf3j_celda) {
            expect($cf3j_hoja->getCell($cf3j_celda)->getDataType())->not->toBe('f')
                ->and($cf3j_hoja->getStyle($cf3j_celda)->getFont()->getColor()->getRGB())->toBe('000000');
        }
    }
});

test('cada hoja es igual a su reporte separado al 31 de diciembre, sin los códigos', function () {
    ejemploSiat($this);
    $cf3j_libro = libroSiat($this, 'reportes.archivo_siat.exportar', ['gestion' => 2025], 'SIAT-ESTADOSFINANCIEROS-'.config('empresa.nit').'-2025-12.xlsx');

    foreach (['BG' => ['balance_general', 'balance-general'], 'ER' => ['estado_resultados', 'estado-de-resultados'], 'EEP' => ['evolucion_patrimonio', 'evolucion-del-patrimonio'], 'EFE' => ['flujo_efectivo', 'flujo-de-efectivo']] as $cf3j_nombre => [$cf3j_ruta, $cf3j_archivo]) {
        $cf3j_separada = libroSiat($this, "reportes.{$cf3j_ruta}.exportar", ['formato' => 'xlsx', 'hasta' => '2025-12-31'], "{$cf3j_archivo}-2025-12-31.xlsx")->getActiveSheet();
        $cf3j_rango = 'B1:'.$cf3j_separada->getHighestColumn().$cf3j_separada->getHighestRow();
        expect($cf3j_libro->getSheetByName($cf3j_nombre)->rangeToArray($cf3j_rango))->toBe($cf3j_separada->rangeToArray($cf3j_rango));
    }
});

test('los controles relacionan los cuatro estados', function () {
    ejemploSiat($this);
    Gestion::delAnio(2025)->update(['estado' => Gestion::ESTADO_CERRADA]);

    verSiat($this)->assertInertia(fn (Assert $page) => $page->component('reportes/ArchivoSiat')
        ->where('gestion', 2025)
        ->where('archivo', 'SIAT-ESTADOSFINANCIEROS-'.config('empresa.nit').'-2025-12.xlsx')
        ->where('controles', fn ($cf3j_controles) => collect($cf3j_controles)->map(fn ($cf3j_control) => [$cf3j_control['hoja'], $cf3j_control['importe'], $cf3j_control['comparado'], $cf3j_control['cuadra']])->all() === [
            ['BG', '54,900.55', '54,900.55', true], ['ER', '5,900.55', '5,900.55', true], ['EEP', '54,400.55', '54,400.55', true], ['EFE', '36,000.55', '36,000.55', true],
        ])
        ->where('avisos', []));
});

test('avisa si algo no cuadra, pero deja descargar', function () {
    asientoSiat($this, '2025-02-01', [['1010101001', 100, 0], ['3010101001', 0, 90]]);
    verSiat($this)->assertInertia(fn (Assert $page) => $page->where('controles', fn ($cf3j_controles) => collect($cf3j_controles)->pluck('cuadra', 'hoja')->all() === ['BG' => false, 'ER' => true, 'EEP' => true, 'EFE' => false]));
    $this->get(route('reportes.archivo_siat.exportar', ['gestion' => 2025]))->assertOk();

    // Sin la cuenta de la utilidad, el resultado no llega al patrimonio
    asientoSiat($this, '2025-03-01', [['1010101001', 50, 0], ['4010102001', 0, 50]]);
    Cuenta::where('codigo_cuenta', '3010401001')->delete();
    expect(collect((new EstadosFinancieros(2025))->controles())->pluck('cuadra', 'hoja')['ER'])->toBeFalse();
});

test('avisa si la gestión no tiene comprobantes, no terminó o sigue abierta', function () {
    verSiat($this, ['gestion' => 2025])->assertInertia(fn (Assert $page) => $page->where('avisos', ['La gestión 2025 no tiene comprobantes.']));

    foreach (['2025', '2026'] as $cf3j_anio) {
        asientoSiat($this, "{$cf3j_anio}-01-01", [['1010101001', 100, 0], ['3010101001', 0, 100]], ['clase_asiento' => 'APERTURA']);
    }
    verSiat($this, ['gestion' => 2025])->assertInertia(fn (Assert $page) => $page->where('avisos', ['La gestión 2025 sigue abierta: sus comprobantes todavía pueden cambiar.']));
    verSiat($this, ['gestion' => 2026])->assertInertia(fn (Assert $page) => $page
        ->where('avisos', ['La gestión 2026 termina el 31 de diciembre: el archivo todavía no tiene todos sus movimientos.'])
        ->where('gestiones', fn ($cf3j_gestiones) => collect($cf3j_gestiones)->pluck('anio')->sort()->values()->all() === [2025, 2026]));
});

test('por defecto es la gestión anterior o, si no tiene comprobantes, la actual', function () {
    foreach ([[], ['gestion' => 2020], ['gestion' => 'x'], ['gestion' => ['x']]] as $cf3j_filtros) {
        verSiat($this, $cf3j_filtros)->assertInertia(fn (Assert $page) => $page->where('gestion', 2026));
    }
    asientoSiat($this, '2025-02-01', [['1010101001', 100, 0], ['3010101001', 0, 100]]);
    foreach ([[], ['gestion' => 2020]] as $cf3j_filtros) {
        verSiat($this, $cf3j_filtros)->assertInertia(fn (Assert $page) => $page->where('gestion', 2025));
    }
    verSiat($this, ['gestion' => 2026])->assertInertia(fn (Assert $page) => $page->where('gestion', 2026));
});

test('el archivo exige su permiso, y descargarlo también el de exportar', function () {
    $cf3j_rol = Role::create(['name' => 'CONSULTA']);
    $this->actingAs(Usuario::factory()->create()->assignRole($cf3j_rol));

    $this->get(route('reportes.archivo_siat'))->assertForbidden();
    $cf3j_rol->givePermissionTo('reportes.archivo_siat');
    $this->get(route('reportes.archivo_siat'))->assertOk();
    $this->get(route('reportes.archivo_siat.exportar'))->assertForbidden();
});
