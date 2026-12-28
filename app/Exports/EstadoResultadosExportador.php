<?php

namespace App\Exports;

use App\Exports\Concerns\ExportaEstado;
use App\Exports\Hojas\HojaEstadoResultados;
use App\Reportes\EstadoResultados;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Exporta el estado de resultados a Excel (estructura de iContab) y a PDF con firmas
class EstadoResultadosExportador
{
    use ExportaEstado;

    public function __construct(private readonly EstadoResultados $estado) {}

    // Libro de Excel con una sola hoja
    public function excel(): StreamedResponse
    {
        return $this->excelEstado(new HojaEstadoResultados($this->estado), $this->nombreArchivo('xlsx'));
    }

    // PDF vertical tamaño carta: la clase va en la columna TOTAL y el resto en SALDO
    public function pdf(): Response
    {
        $cf3j_totales = $this->estado->totales();

        return $this->pdfArbol(
            HojaEstadoResultados::TITULO,
            $this->estado->periodo->textoTerminado(),
            $this->estado->filas(),
            array_combine(HojaEstadoResultados::TOTALES, array_map(fn (string $cf3j_clave) => $cf3j_totales[$cf3j_clave], array_keys(HojaEstadoResultados::TOTALES))),
            $this->nombreArchivo('pdf'),
        );
    }

    // Nombre del archivo: estado-de-resultados-2026-12-31.pdf
    private function nombreArchivo(string $cf3j_extension): string
    {
        return 'estado-de-resultados-'.$this->estado->periodo->hasta->toDateString().'.'.$cf3j_extension;
    }
}
