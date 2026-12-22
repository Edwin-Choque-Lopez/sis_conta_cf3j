<?php

namespace App\Http\Controllers;

use App\Exports\LibroDiarioExportador;
use App\Http\Controllers\Concerns\PaginaListados;
use App\Models\Comprobante;
use App\Reportes\LibroDiario;
use App\Reportes\Periodo;
use App\Support\Montos;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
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
            new Middleware('permission:reportes.libro_diario', only: ['index', 'libroDiario', 'exportarLibroDiario']),
            new Middleware('permission:reportes.exportar', only: ['exportarLibroDiario']),
        ];
    }

    // Lista de reportes disponibles
    public function index(): Response
    {
        return Inertia::render('reportes/Index');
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
            // Límites de las fechas: la gestión anterior y la en curso
            'fechaMinima' => Periodo::fechaMinima()->toDateString(),
            'fechaMaxima' => Periodo::fechaMaxima()->toDateString(),
            'tipos' => Comprobante::TIPOS,
        ]);
    }

    // Descarga el Libro Diario con los mismos filtros de la pantalla
    public function exportarLibroDiario(Request $cf3j_peticion, string $formato): RespuestaHttp
    {
        $cf3j_exportador = new LibroDiarioExportador($this->diario($cf3j_peticion));

        if ($formato === 'pdf' && $cf3j_error = $cf3j_exportador->errorPdf()) {
            Inertia::flash('error', $cf3j_error);

            return to_route('reportes.libro_diario', $cf3j_peticion->query());
        }

        return $formato === 'pdf' ? $cf3j_exportador->pdf() : $cf3j_exportador->excel();
    }

    // Libro Diario según los filtros de la dirección
    private function diario(Request $cf3j_peticion): LibroDiario
    {
        $cf3j_tipo = $this->textoFiltro($cf3j_peticion, 'tipo');

        return new LibroDiario(
            Periodo::desdeFiltros(
                $this->textoFiltro($cf3j_peticion, 'desde'),
                $this->textoFiltro($cf3j_peticion, 'hasta'),
            ),
            array_key_exists($cf3j_tipo, Comprobante::TIPOS) ? $cf3j_tipo : null,
            $this->textoFiltro($cf3j_peticion, 'anulados') === '1',
        );
    }
}
