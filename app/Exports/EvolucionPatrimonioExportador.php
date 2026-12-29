<?php

namespace App\Exports;

use App\Exports\Concerns\ExportaEstado;
use App\Exports\Hojas\HojaEvolucionPatrimonio;
use App\Reportes\EvolucionPatrimonio;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Exporta la evolución del patrimonio a Excel (estructura de iContab) y a PDF con firmas, en carta horizontal
class EvolucionPatrimonioExportador
{
    use ExportaEstado;

    // Ancho de la columna DETALLE en el PDF, en %; el resto se reparte entre las cuentas y el total
    private const ANCHO_DETALLE = 22;

    // Con más columnas de importes que estas, el PDF usa una letra más chica
    private const COLUMNAS_COMODAS = 9;

    public function __construct(private readonly EvolucionPatrimonio $evolucion) {}

    // Libro de Excel con una sola hoja
    public function excel(): StreamedResponse
    {
        return $this->excelEstado(new HojaEvolucionPatrimonio($this->evolucion), $this->nombreArchivo('xlsx'));
    }

    // PDF horizontal tamaño carta, con las firmas después de la tabla
    public function pdf(): Response
    {
        $this->prepararReporteLargo();

        $cf3j_cantidad = count($this->evolucion->columnas()) + 1;
        $cf3j_pdf = Pdf::loadView('pdf.evolucion-patrimonio', [
            'cf3j_evolucion' => $this->evolucion,
            'cf3j_titulo' => HojaEvolucionPatrimonio::TITULO,
            'cf3j_subtitulo' => $this->evolucion->periodo->textoCorte(),
            'cf3j_anchoDetalle' => self::ANCHO_DETALLE,
            'cf3j_anchoImporte' => (100 - self::ANCHO_DETALLE) / $cf3j_cantidad,
            'cf3j_letra' => $cf3j_cantidad <= self::COLUMNAS_COMODAS ? 10 : 7.5,
            'cf3j_empresa' => config('empresa'),
            'cf3j_logo' => $this->logoBase64(),
        ])->setPaper(self::PAPEL, 'landscape');

        $this->dibujarLibro($cf3j_pdf, 'landscape');

        return $cf3j_pdf->download($this->nombreArchivo('pdf'));
    }

    // Nombre del archivo: evolucion-del-patrimonio-2026-12-31.pdf
    private function nombreArchivo(string $cf3j_extension): string
    {
        return 'evolucion-del-patrimonio-'.$this->evolucion->periodo->hasta->toDateString().'.'.$cf3j_extension;
    }
}
