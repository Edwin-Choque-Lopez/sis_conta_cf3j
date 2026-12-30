<?php

namespace App\Http\Controllers;

use App\Exports\ArchivoSiatExportador;
use App\Exports\BalanceGeneralExportador;
use App\Exports\EstadoCuentaExportador;
use App\Exports\EstadoResultadosExportador;
use App\Exports\EvolucionPatrimonioExportador;
use App\Exports\FlujoEfectivoExportador;
use App\Exports\Hojas\HojaFlujoEfectivo;
use App\Exports\LibroDiarioExportador;
use App\Exports\LibroMayorExportador;
use App\Exports\SumasYSaldosExportador;
use App\Http\Controllers\Concerns\PaginaListados;
use App\Http\Requests\CuentasEstadoCuentaRequest;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\CuentaEstadoCuenta;
use App\Models\Gestion;
use App\Reportes\BalanceGeneral;
use App\Reportes\EstadoCuenta;
use App\Reportes\EstadoResultados;
use App\Reportes\EstadosFinancieros;
use App\Reportes\EvolucionPatrimonio;
use App\Reportes\FlujoEfectivo;
use App\Reportes\LibroDiario;
use App\Reportes\LibroMayor;
use App\Reportes\Periodo;
use App\Reportes\SumasYSaldos;
use App\Support\Montos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;

// Reportes contables: solo leen los comprobantes; cada uno se ve en pantalla y se exporta a Excel y PDF
class ReporteController extends Controller implements HasMiddleware
{
    use PaginaListados;

    // Permisos de Spatie requeridos por cada acción (exportar exige también el del propio reporte)
    public static function middleware(): array
    {
        return [
            new Middleware('permission:reportes.libro_diario', only: ['libroDiario', 'exportarLibroDiario']),
            new Middleware('permission:reportes.libro_mayor', only: ['libroMayor', 'exportarLibroMayor']),
            new Middleware('permission:reportes.balance_comprobacion', only: ['sumasYSaldos', 'exportarSumasYSaldos']),
            new Middleware('permission:reportes.balance_general', only: ['balanceGeneral', 'exportarBalanceGeneral']),
            new Middleware('permission:reportes.estado_resultados', only: ['estadoResultados', 'exportarEstadoResultados']),
            new Middleware('permission:reportes.evolucion_patrimonio', only: ['evolucionPatrimonio', 'exportarEvolucionPatrimonio']),
            new Middleware('permission:reportes.flujo_efectivo', only: ['flujoEfectivo', 'exportarFlujoEfectivo']),
            new Middleware('permission:reportes.archivo_siat', only: ['archivoSiat', 'exportarArchivoSiat']),
            new Middleware('permission:reportes.estado_cuenta', only: ['estadoCuenta', 'exportarEstadoCuenta', 'guardarCuentasEstadoCuenta']),
            new Middleware('permission:reportes.estado_cuenta_cuentas', only: ['guardarCuentasEstadoCuenta']),
            new Middleware('permission:reportes.exportar', only: ['exportarLibroDiario', 'exportarLibroMayor', 'exportarSumasYSaldos', 'exportarBalanceGeneral', 'exportarEstadoResultados', 'exportarEvolucionPatrimonio', 'exportarFlujoEfectivo', 'exportarArchivoSiat', 'exportarEstadoCuenta']),
        ];
    }

    // Libro Diario en pantalla, paginado por asientos; los totales son de todo el período
    public function libroDiario(Request $cf3j_peticion): Response
    {
        $cf3j_diario = $this->diario($cf3j_peticion);
        $cf3j_totales = $cf3j_diario->totales();

        $cf3j_asientos = $cf3j_diario->consulta()
            ->paginate($this->porPagina($cf3j_peticion))
            ->withQueryString()
            ->through(function (Comprobante $cf3j_comprobante) use ($cf3j_diario) {
                $cf3j_asiento = $cf3j_diario->asiento($cf3j_comprobante);

                return [
                    ...$cf3j_asiento,
                    'fecha' => $cf3j_asiento['fecha']->format('d/m/Y'),
                    'debe' => Montos::mostrar($cf3j_asiento['debe']),
                    'haber' => Montos::mostrar($cf3j_asiento['haber']),
                    // El monto cero queda en blanco: cada línea va al debe o al haber
                    'lineas' => array_map(fn (array $cf3j_linea) => [
                        ...$cf3j_linea,
                        'debe' => $cf3j_linea['debe'] > 0 ? Montos::mostrar($cf3j_linea['debe']) : '',
                        'haber' => $cf3j_linea['haber'] > 0 ? Montos::mostrar($cf3j_linea['haber']) : '',
                    ], $cf3j_asiento['lineas']),
                ];
            });

        return Inertia::render('reportes/LibroDiario', [
            'asientos' => $cf3j_asientos,
            'totales' => [
                ...$cf3j_totales,
                'debe' => Montos::mostrar($cf3j_totales['debe']),
                'haber' => Montos::mostrar($cf3j_totales['haber']),
                'cuadra' => $cf3j_totales['debe'] === $cf3j_totales['haber'],
            ],
            'descripcion' => $cf3j_diario->descripcion(),
            'aviso' => $cf3j_diario->avisoExcluidos(),
            'filtros' => [
                'desde' => $cf3j_diario->periodo->desde->toDateString(),
                'hasta' => $cf3j_diario->periodo->hasta->toDateString(),
                'tipo' => $cf3j_diario->tipo ?? '',
                'anulados' => $cf3j_diario->conAnulados,
                'por_pagina' => $this->porPaginaElegido($cf3j_peticion),
            ],
            ...$this->limitesFechas(),
            'tipos' => Comprobante::TIPOS,
        ]);
    }

    // Descarga el Libro Diario con los mismos filtros de la pantalla
    public function exportarLibroDiario(Request $cf3j_peticion, string $formato): RespuestaHttp
    {
        $cf3j_exportador = new LibroDiarioExportador($this->diario($cf3j_peticion));

        if ($cf3j_error = $formato === 'pdf' ? $cf3j_exportador->errorPdf() : $cf3j_exportador->errorExcel()) {
            Inertia::flash('error', $cf3j_error);

            return to_route('reportes.libro_diario', $cf3j_peticion->query());
        }

        return $formato === 'pdf' ? $cf3j_exportador->pdf() : $cf3j_exportador->excel();
    }

    // Libro Mayor en pantalla: el detalle de una cuenta, paginado, o el resumen de varias; los totales son de todo el período
    public function libroMayor(Request $cf3j_peticion): Response
    {
        $cf3j_mayor = $this->mayor($cf3j_peticion);
        $cf3j_cuentas = $cf3j_mayor->cuentas();
        $cf3j_mostrar = fn (array $cf3j_fila) => [...$cf3j_fila, ...array_map(Montos::mostrar(...), array_intersect_key($cf3j_fila, array_flip(['anterior', 'debe', 'haber', 'saldo'])))];

        return Inertia::render('reportes/LibroMayor', [
            'cuentas' => $cf3j_cuentas->map($cf3j_mostrar),
            'movimientos' => $cf3j_mayor->esDeUnaCuenta() ? $this->movimientosPaginados($cf3j_peticion, $cf3j_mayor, $cf3j_cuentas->first(), $cf3j_mostrar) : null,
            'totales' => [
                'debe' => Montos::mostrar($cf3j_cuentas->sum('debe')),
                'haber' => Montos::mostrar($cf3j_cuentas->sum('haber')),
            ],
            'fechaAnterior' => $cf3j_mayor->fechaAnterior()->format('d/m/Y'),
            'descripcion' => $cf3j_mayor->periodo->textoLargo(),
            'aviso' => $cf3j_mayor->avisoExcluidos(),
            'filtros' => [
                'cuenta' => $cf3j_mayor->cuenta?->id,
                'desde' => $cf3j_mayor->periodo->desde->toDateString(),
                'hasta' => $cf3j_mayor->periodo->hasta->toDateString(),
                'por_pagina' => $this->porPaginaElegido($cf3j_peticion),
            ],
            ...$this->limitesFechas(),
            // Todas las cuentas, también las desactivadas (pueden tener movimientos); las que agrupan incluyen a sus subcuentas
            'opcionesCuentas' => Cuenta::query()->withExists('hijas')->orderBy('codigo_cuenta')->get()
                ->map(fn (Cuenta $cf3j_cuenta) => [
                    'id' => $cf3j_cuenta->id,
                    'codigo' => $cf3j_cuenta->codigo_cuenta,
                    'nombre' => $cf3j_cuenta->nombre_cuenta,
                    'agrupa' => (bool) $cf3j_cuenta->hijas_exists,
                ]),
        ]);
    }

    // Descarga el Libro Mayor con los mismos filtros de la pantalla
    public function exportarLibroMayor(Request $cf3j_peticion, string $formato): RespuestaHttp
    {
        $cf3j_exportador = new LibroMayorExportador($this->mayor($cf3j_peticion));

        if ($cf3j_error = $formato === 'pdf' ? $cf3j_exportador->errorPdf() : $cf3j_exportador->errorExcel()) {
            Inertia::flash('error', $cf3j_error);

            return to_route('reportes.libro_mayor', $cf3j_peticion->query());
        }

        return $formato === 'pdf' ? $cf3j_exportador->pdf() : $cf3j_exportador->excel();
    }

    // Balance de comprobación de sumas y saldos en pantalla, siempre desde el 1 de enero
    public function sumasYSaldos(Request $cf3j_peticion): Response
    {
        $cf3j_balance = $this->balanceSumasYSaldos($cf3j_peticion);
        $cf3j_totales = $cf3j_balance->totales();
        $cf3j_mostrar = fn (array $cf3j_fila) => [...$cf3j_fila, ...array_map(SumasYSaldos::mostrar(...), array_intersect_key($cf3j_fila, array_flip(SumasYSaldos::IMPORTES)))];

        return Inertia::render('reportes/SumasYSaldos', [
            'cuentas' => $cf3j_balance->cuentas()->map($cf3j_mostrar),
            'totales' => $cf3j_mostrar($cf3j_totales),
            'cuadra' => $cf3j_totales['debe'] === $cf3j_totales['haber'] && $cf3j_totales['deudor'] === $cf3j_totales['acreedor'],
            'descripcion' => $cf3j_balance->periodo->textoLargo(),
            'avisos' => $cf3j_balance->avisos(),
            'filtros' => ['hasta' => $cf3j_balance->periodo->hasta->toDateString()],
            'desde' => $cf3j_balance->periodo->desde->toDateString(),
            ...$this->limitesFechas(),
        ]);
    }

    // Descarga el balance de sumas y saldos con la misma fecha de la pantalla
    public function exportarSumasYSaldos(Request $cf3j_peticion, string $formato): RespuestaHttp
    {
        $cf3j_exportador = new SumasYSaldosExportador($this->balanceSumasYSaldos($cf3j_peticion));

        return $formato === 'pdf' ? $cf3j_exportador->pdf() : $cf3j_exportador->excel();
    }

    // Balance general en pantalla a una fecha de corte
    public function balanceGeneral(Request $cf3j_peticion): Response
    {
        $cf3j_balance = new BalanceGeneral($this->corte($cf3j_peticion));

        return Inertia::render('reportes/BalanceGeneral', [
            'filas' => array_map(fn (array $cf3j_fila) => [...$cf3j_fila, 'importe' => Montos::mostrar($cf3j_fila['importe'])], $cf3j_balance->filas()),
            'totales' => array_map(Montos::mostrar(...), $cf3j_balance->totales()),
            'cuadra' => $cf3j_balance->cuadra(),
            'avisos' => $cf3j_balance->avisos(),
            // Su saldo incluye el resultado calculado, que no está en el Libro Mayor
            'cuentaResultadoId' => $cf3j_balance->saldos->cuentaResultado()?->id,
            ...$this->datosCorte($cf3j_balance->periodo),
        ]);
    }

    // Descarga el balance general con la misma fecha de la pantalla
    public function exportarBalanceGeneral(Request $cf3j_peticion, string $formato): RespuestaHttp
    {
        $cf3j_exportador = new BalanceGeneralExportador(new BalanceGeneral($this->corte($cf3j_peticion)));

        return $formato === 'pdf' ? $cf3j_exportador->pdf() : $cf3j_exportador->excel();
    }

    // Estado de resultados en pantalla a una fecha de corte
    public function estadoResultados(Request $cf3j_peticion): Response
    {
        $cf3j_estado = new EstadoResultados($this->corte($cf3j_peticion));
        $cf3j_totales = $cf3j_estado->totales();

        return Inertia::render('reportes/EstadoResultados', [
            'filas' => array_map(fn (array $cf3j_fila) => [...$cf3j_fila, 'importe' => Montos::mostrar($cf3j_fila['importe'])], $cf3j_estado->filas()),
            'totales' => array_map(Montos::mostrar(...), $cf3j_totales),
            'esPerdida' => $cf3j_totales['resultado'] < 0,
            'avisos' => $cf3j_estado->avisos(),
            ...$this->datosCorte($cf3j_estado->periodo),
            'descripcion' => $cf3j_estado->periodo->textoTerminado(),
        ]);
    }

    // Descarga el estado de resultados con la misma fecha de la pantalla
    public function exportarEstadoResultados(Request $cf3j_peticion, string $formato): RespuestaHttp
    {
        $cf3j_exportador = new EstadoResultadosExportador(new EstadoResultados($this->corte($cf3j_peticion)));

        return $formato === 'pdf' ? $cf3j_exportador->pdf() : $cf3j_exportador->excel();
    }

    // Evolución del patrimonio en pantalla a una fecha de corte
    public function evolucionPatrimonio(Request $cf3j_peticion): Response
    {
        $cf3j_evolucion = new EvolucionPatrimonio($this->corte($cf3j_peticion));

        return Inertia::render('reportes/EvolucionPatrimonio', [
            'columnas' => $cf3j_evolucion->columnas(),
            'filas' => array_map(function (array $cf3j_fila) {
                // El cero queda en blanco, salvo en los saldos finales
                $cf3j_mostrar = fn (int $cf3j_importe) => $cf3j_importe !== 0 || $cf3j_fila['tipo'] === 'final' ? Montos::mostrar($cf3j_importe) : '';

                return [...$cf3j_fila, 'importes' => array_map($cf3j_mostrar, array_values($cf3j_fila['importes'])), 'total' => $cf3j_mostrar($cf3j_fila['total'])];
            }, $cf3j_evolucion->filas()),
            'avisos' => $cf3j_evolucion->avisos(),
            ...$this->datosCorte($cf3j_evolucion->periodo),
        ]);
    }

    // Descarga la evolución del patrimonio con la misma fecha de la pantalla
    public function exportarEvolucionPatrimonio(Request $cf3j_peticion, string $formato): RespuestaHttp
    {
        $cf3j_exportador = new EvolucionPatrimonioExportador(new EvolucionPatrimonio($this->corte($cf3j_peticion)));

        return $formato === 'pdf' ? $cf3j_exportador->pdf() : $cf3j_exportador->excel();
    }

    // Flujo de efectivo en pantalla a una fecha de corte
    public function flujoEfectivo(Request $cf3j_peticion): Response
    {
        $cf3j_flujo = new FlujoEfectivo($this->corte($cf3j_peticion));
        $cf3j_totales = $cf3j_flujo->totales();

        return Inertia::render('reportes/FlujoEfectivo', [
            'filas' => array_map(fn (array $cf3j_fila) => [
                ...$cf3j_fila,
                'anterior' => $cf3j_fila['anterior'] !== 0 ? Montos::mostrar($cf3j_fila['anterior']) : '',
                'actual' => Montos::mostrar($cf3j_fila['actual']),
                'efecto' => Montos::mostrar($cf3j_fila['efecto']),
            ], $cf3j_flujo->filas()),
            'totales' => collect(HojaFlujoEfectivo::TOTALES)
                ->map(fn (string $cf3j_nombre, string $cf3j_clave) => ['clave' => $cf3j_clave, 'nombre' => $cf3j_nombre, 'importe' => Montos::mostrar($cf3j_totales[$cf3j_clave])])->values(),
            'clasificaciones' => Cuenta::FLUJOS_EFECTIVO,
            'cuadra' => $cf3j_flujo->cuadra(),
            'avisos' => $cf3j_flujo->avisos(),
            ...$this->datosCorte($cf3j_flujo->periodo),
        ]);
    }

    // Descarga el flujo de efectivo con la misma fecha de la pantalla
    public function exportarFlujoEfectivo(Request $cf3j_peticion, string $formato): RespuestaHttp
    {
        $cf3j_exportador = new FlujoEfectivoExportador(new FlujoEfectivo($this->corte($cf3j_peticion)));

        return $formato === 'pdf' ? $cf3j_exportador->pdf() : $cf3j_exportador->excel();
    }

    // Archivo para el SIAT: controles de los cuatro estados de una gestión antes de descargarlo
    public function archivoSiat(Request $cf3j_peticion): Response
    {
        $cf3j_estados = $this->estadosFinancieros($cf3j_peticion);

        return Inertia::render('reportes/ArchivoSiat', [
            'gestion' => $cf3j_estados->gestion,
            'gestiones' => $this->gestionesVisibles(),
            'archivo' => (new ArchivoSiatExportador($cf3j_estados))->nombreArchivo(),
            'controles' => array_map(fn (array $cf3j_control) => [
                ...$cf3j_control,
                'importe' => Montos::mostrar($cf3j_control['importe']),
                'comparado' => Montos::mostrar($cf3j_control['comparado']),
            ], $cf3j_estados->controles()),
            'avisos' => $cf3j_estados->avisos(),
        ]);
    }

    // Descarga el Excel con las cuatro hojas de la gestión elegida
    public function exportarArchivoSiat(Request $cf3j_peticion): RespuestaHttp
    {
        return (new ArchivoSiatExportador($this->estadosFinancieros($cf3j_peticion)))->excel();
    }

    // Los cuatro estados de la gestión de la dirección (?gestion=)
    private function estadosFinancieros(Request $cf3j_peticion): EstadosFinancieros
    {
        return new EstadosFinancieros(EstadosFinancieros::gestionElegida($this->textoFiltro($cf3j_peticion, 'gestion')));
    }

    // Fecha de corte de un estado financiero según la dirección (?hasta= o ?gestion=)
    private function corte(Request $cf3j_peticion): Periodo
    {
        return Periodo::alCorte($this->textoFiltro($cf3j_peticion, 'hasta'), $this->textoFiltro($cf3j_peticion, 'gestion'));
    }

    // Lo que necesita en pantalla el filtro de gestión y fecha de corte (FiltroCorte.vue)
    private function datosCorte(Periodo $cf3j_periodo): array
    {
        return [
            'descripcion' => $cf3j_periodo->textoCorte(),
            'corte' => [
                'gestion' => $cf3j_periodo->gestion,
                'desde' => $cf3j_periodo->desde->toDateString(),
                'hasta' => $cf3j_periodo->hasta->toDateString(),
                'anual' => $cf3j_periodo->esAnual(),
                'gestiones' => $this->gestionesVisibles(),
            ],
        ];
    }

    // Gestiones que se pueden elegir y si están cerradas
    private function gestionesVisibles(): array
    {
        return array_map(fn (int $cf3j_anio) => ['anio' => $cf3j_anio, 'cerrada' => Gestion::estaCerrada($cf3j_anio)], Gestion::aniosVisibles());
    }

    // Balance de sumas y saldos hasta la fecha de la dirección (por defecto, hoy)
    private function balanceSumasYSaldos(Request $cf3j_peticion): SumasYSaldos
    {
        return new SumasYSaldos(Periodo::desdeInicioDeGestion($this->textoFiltro($cf3j_peticion, 'hasta')));
    }

    // Una página de movimientos de la cuenta; el saldo sigue desde las páginas anteriores
    private function movimientosPaginados(Request $cf3j_peticion, LibroMayor $cf3j_mayor, array $cf3j_cuenta, callable $cf3j_mostrar): LengthAwarePaginator
    {
        $cf3j_pagina = $cf3j_mayor->consulta($cf3j_cuenta['id'])->paginate($this->porPagina($cf3j_peticion))->withQueryString();
        $cf3j_previas = ($cf3j_pagina->currentPage() - 1) * $cf3j_pagina->perPage();
        $cf3j_saldo = $cf3j_cuenta['anterior'];

        if ($cf3j_previas > 0) {
            foreach ($cf3j_mayor->consulta($cf3j_cuenta['id'])->without(['comprobante'])->limit($cf3j_previas)->get() as $cf3j_linea) {
                $cf3j_saldo += $cf3j_mayor->saldo($cf3j_cuenta['deudora'], Montos::aCentavos($cf3j_linea->debe), Montos::aCentavos($cf3j_linea->haber));
            }
        }

        return $cf3j_pagina->setCollection($cf3j_mayor->conSaldo($cf3j_pagina->getCollection(), $cf3j_cuenta['deudora'], $cf3j_saldo)
            ->map(fn (array $cf3j_movimiento) => [...$cf3j_mostrar($cf3j_movimiento), 'fecha' => $cf3j_movimiento['fecha']->format('d/m/Y')])
            ->collect());
    }

    // Libro Mayor según los filtros de la dirección; una cuenta que no existe equivale a todas
    private function mayor(Request $cf3j_peticion): LibroMayor
    {
        $cf3j_cuentaId = $this->textoFiltro($cf3j_peticion, 'cuenta');

        return new LibroMayor($this->periodo($cf3j_peticion), ctype_digit($cf3j_cuentaId) ? Cuenta::find((int) $cf3j_cuentaId) : null);
    }

    // Período de las fechas de la dirección (por defecto, el mes actual)
    private function periodo(Request $cf3j_peticion): Periodo
    {
        return Periodo::desdeFiltros($this->textoFiltro($cf3j_peticion, 'desde'), $this->textoFiltro($cf3j_peticion, 'hasta'));
    }

    // Límites de los campos de fecha: la gestión anterior y la en curso
    private function limitesFechas(): array
    {
        return [
            'fechaMinima' => Periodo::fechaMinima()->toDateString(),
            'fechaMaxima' => Periodo::fechaMaxima()->toDateString(),
        ];
    }

    // Estado de Cuenta en pantalla: lo que se debe a la empresa al cierre de un mes, por cuenta
    public function estadoCuenta(Request $cf3j_peticion): Response
    {
        $cf3j_estado = $this->estadoDeCuenta($cf3j_peticion);
        $cf3j_corte = $cf3j_estado->periodo->hasta;

        return Inertia::render('reportes/EstadoCuenta', [
            'bloques' => $cf3j_estado->bloques()->map(fn (array $cf3j_bloque) => [
                ...$cf3j_bloque,
                'filas' => $cf3j_bloque['filas']->map(fn (array $cf3j_fila) => [...$cf3j_fila, 'saldo' => Montos::mostrar($cf3j_fila['saldo'])]),
                'total' => Montos::mostrar($cf3j_bloque['total']),
                'mayor' => Montos::mostrar($cf3j_bloque['mayor']),
                'diferencia' => $cf3j_bloque['diferencia'] === 0 ? null : Montos::mostrar($cf3j_bloque['diferencia']),
            ]),
            'descripcion' => $cf3j_estado->periodo->textoCorte(),
            'avisos' => $cf3j_estado->avisos(),
            'sinEnlazar' => $cf3j_estado->sinEnlazar(),
            'filtros' => ['gestion' => $cf3j_corte->year, 'mes' => $cf3j_corte->month, 'cuentas' => $cf3j_estado->cuentas->pluck('id')],
            'gestiones' => $this->gestionesVisibles(),
            // En la gestión en curso, solo los meses transcurridos
            'meses' => array_slice(Comprobante::MESES, 0, $cf3j_corte->year === Gestion::anioActual() ? now()->month : 12, true),
            'desde' => $cf3j_estado->periodo->desde->toDateString(),
            'hasta' => $cf3j_corte->toDateString(),
            // Las de la lista del reporte; y todas las que se pueden elegir, con las que ya estaban
            'cuentas' => $this->opcionesCuentas(CuentaEstadoCuenta::cuentas()),
            'elegibles' => $this->opcionesCuentas(CuentaEstadoCuenta::elegibles()->get()->merge(CuentaEstadoCuenta::cuentas())->sortBy('codigo_cuenta')->values()),
        ]);
    }

    // Descarga el Estado de Cuenta con el mismo mes y las mismas cuentas de la pantalla
    public function exportarEstadoCuenta(Request $cf3j_peticion, string $formato): RespuestaHttp
    {
        $cf3j_exportador = new EstadoCuentaExportador($this->estadoDeCuenta($cf3j_peticion));

        if ($formato === 'pdf' && ($cf3j_error = $cf3j_exportador->errorPdf())) {
            Inertia::flash('error', $cf3j_error);

            return to_route('reportes.estado_cuenta', $cf3j_peticion->query());
        }

        return $formato === 'pdf' ? $cf3j_exportador->pdf() : $cf3j_exportador->excel();
    }

    // Guarda las cuentas del Estado de Cuenta; quitar una no borra sus deudas
    public function guardarCuentasEstadoCuenta(CuentasEstadoCuentaRequest $cf3j_peticion): RedirectResponse
    {
        DB::transaction(function () use ($cf3j_peticion) {
            CuentaEstadoCuenta::query()->delete();
            CuentaEstadoCuenta::query()->insert(array_map(fn ($cf3j_id) => ['cuenta_id' => (int) $cf3j_id], $cf3j_peticion->validated('cuentas')));
        });
        Inertia::flash('success', 'Cuentas del Estado de Cuenta actualizadas.');

        // Sin ?cuentas=, para que salgan todas las de la lista nueva
        return to_route('reportes.estado_cuenta', array_filter($cf3j_peticion->only(['gestion', 'mes']), is_scalar(...)));
    }

    // Estado de Cuenta según la dirección: ?gestion=, ?mes= y ?cuentas=1,2 (por defecto, el mes actual y toda la lista)
    private function estadoDeCuenta(Request $cf3j_peticion): EstadoCuenta
    {
        $cf3j_anio = (int) $this->textoFiltro($cf3j_peticion, 'gestion');
        $cf3j_anio = Gestion::esVisible($cf3j_anio) ? $cf3j_anio : Gestion::anioActual();
        $cf3j_ultimoMes = $cf3j_anio === Gestion::anioActual() ? now()->month : 12;
        $cf3j_mes = (int) $this->textoFiltro($cf3j_peticion, 'mes');
        $cf3j_mes = $cf3j_mes >= 1 && $cf3j_mes <= $cf3j_ultimoMes ? $cf3j_mes : $cf3j_ultimoMes;

        $cf3j_lista = CuentaEstadoCuenta::cuentas();
        $cf3j_elegidas = $cf3j_lista->only(array_map(intval(...), explode(',', $this->textoFiltro($cf3j_peticion, 'cuentas'))));

        return new EstadoCuenta(
            Periodo::alCorte(Carbon::create($cf3j_anio, $cf3j_mes, 1)->endOfMonth()->toDateString()),
            ($cf3j_elegidas->isEmpty() ? $cf3j_lista : $cf3j_elegidas)->values(),
        );
    }

    // Cuentas como opciones de la pantalla
    private function opcionesCuentas(Collection $cf3j_cuentas): Collection
    {
        return $cf3j_cuentas->map(fn (Cuenta $cf3j_cuenta) => ['id' => $cf3j_cuenta->id, 'codigo' => $cf3j_cuenta->codigo_cuenta, 'nombre' => $cf3j_cuenta->nombre_cuenta]);
    }

    // Libro Diario según los filtros de la dirección
    private function diario(Request $cf3j_peticion): LibroDiario
    {
        $cf3j_tipo = $this->textoFiltro($cf3j_peticion, 'tipo');

        return new LibroDiario(
            $this->periodo($cf3j_peticion),
            array_key_exists($cf3j_tipo, Comprobante::TIPOS) ? $cf3j_tipo : null,
            $this->textoFiltro($cf3j_peticion, 'anulados') === '1',
        );
    }
}
