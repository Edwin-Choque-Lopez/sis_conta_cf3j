<?php

namespace App\Exports;

use App\Exports\Concerns\ExportaEstado;
use App\Exports\Hojas\HojaFlujoEfectivo;
use App\Reportes\FlujoEfectivo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Exporta el flujo de efectivo a Excel (estructura de iContab) y a PDF con firmas, en carta vertical
class FlujoEfectivoExportador
{
    use ExportaEstado;

    // Ancho de las columnas CUENTA, VARIACION, DETALLE, CLASIFICACIÓN, ANTERIOR, ACTUAL y VARIACIÓN en el PDF, en %
    public const ANCHOS = [11, 13, 28, 14, 11.5, 11.5, 11];

    // Alto de los seis totales y las firmas en el PDF, en puntos
    private const ALTO_TOTALES = 215;

    public function __construct(private readonly FlujoEfectivo $flujo) {}

    // Libro de Excel con una sola hoja
    public function excel(): StreamedResponse
    {
        return $this->excelEstado(new HojaFlujoEfectivo($this->flujo), $this->nombreArchivo('xlsx'));
    }

    // PDF vertical tamaño carta, con los totales y las firmas al final
    public function pdf(): Response
    {
        $this->prepararReporteLargo();

        $cf3j_ancho = self::ANCHO_HOJA * self::ANCHOS[2] / 100 - self::RELLENO;
        $cf3j_pdf = Pdf::loadView('pdf.flujo-efectivo', [
            'cf3j_titulo' => HojaFlujoEfectivo::TITULO,
            'cf3j_subtitulo' => $this->flujo->periodo->textoCorte(),
            'cf3j_hojas' => $this->repartir($this->flujo->filas(), fn (array $cf3j_fila) => $this->altoTexto($cf3j_fila['nombre'], $cf3j_ancho), fn () => true, self::ALTO_TOTALES),
            'cf3j_nombresTotales' => HojaFlujoEfectivo::TOTALES,
            'cf3j_totales' => $this->flujo->totales(),
            'cf3j_sinClasificar' => HojaFlujoEfectivo::SIN_CLASIFICAR,
            'cf3j_anchos' => self::ANCHOS,
            'cf3j_empresa' => config('empresa'),
            'cf3j_logo' => $this->logoBase64(),
        ])->setPaper(self::PAPEL, 'portrait');

        $this->dibujarLibro($cf3j_pdf, 'portrait');

        return $cf3j_pdf->download($this->nombreArchivo('pdf'));
    }

    // Nombre del archivo: flujo-de-efectivo-2026-12-31.pdf
    private function nombreArchivo(string $cf3j_extension): string
    {
        return 'flujo-de-efectivo-'.$this->flujo->periodo->hasta->toDateString().'.'.$cf3j_extension;
    }
}
