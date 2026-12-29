<?php

namespace App\Exports\Concerns;

use Barryvdh\DomPDF\PDF as DocumentoPdf;
use Dompdf\FontMetrics;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Formato común de los reportes en Excel y PDF: encabezado de la empresa, títulos de columna, papel carta y número de página
trait FormatoReporte
{
    // Papel de todos los reportes del sistema (la orientación la elige cada reporte)
    public const PAPEL = 'letter';

    // Color principal de los encabezados
    public const COLOR_PRINCIPAL = '1D4ED8';

    // Líneas de comprobantes que admite el Excel de un libro: medido, unos 60 s y 500 MB (los límites son 180 s y 1 GB)
    public const MAX_LINEAS_EXCEL = 50000;

    // Medidas de la letra de DomPDF
    private ?FontMetrics $medidas = null;

    // Filas 1 a 3 del Excel: empresa, NIT con ciudad y título del reporte
    protected function encabezadoExcel(Worksheet $cf3j_hoja, string $cf3j_titulo): void
    {
        $cf3j_hoja->setCellValue('A1', config('empresa.nombre'));
        $cf3j_hoja->setCellValue('A2', 'NIT: '.config('empresa.nit').'   ·   '.config('empresa.ciudad'));
        $cf3j_hoja->setCellValue('A3', $cf3j_titulo.' — generado el '.now()->format('d/m/Y H:i'));
        $cf3j_hoja->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $cf3j_hoja->getStyle('A3')->getFont()->setBold(true);
    }

    // Nota en cursiva y gris debajo del título (fila 4)
    protected function notaExcel(Worksheet $cf3j_hoja, string $cf3j_nota): void
    {
        $cf3j_hoja->setCellValue('A4', $cf3j_nota);
        $cf3j_hoja->getStyle('A4')->getFont()->setItalic(true)->getColor()->setRGB('6B7280');
    }

    // Fila de títulos de columna en blanco sobre el color principal
    protected function titulosExcel(Worksheet $cf3j_hoja, array $cf3j_columnas, int $cf3j_fila, string $cf3j_ultimaColumna): void
    {
        $cf3j_hoja->fromArray($cf3j_columnas, null, "A{$cf3j_fila}");
        $cf3j_hoja->getStyle("A{$cf3j_fila}:{$cf3j_ultimaColumna}{$cf3j_fila}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::COLOR_PRINCIPAL]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
    }

    // Impresión del Excel: carta, al ancho de la página y, si se indica su fila, con los títulos de columna en cada hoja
    protected function impresionExcel(Worksheet $cf3j_hoja, string $cf3j_orientacion, ?int $cf3j_filaTitulos = null): void
    {
        $cf3j_hoja->getPageSetup()
            ->setPaperSize(PageSetup::PAPERSIZE_LETTER)
            ->setOrientation($cf3j_orientacion)
            ->setFitToWidth(1)
            ->setFitToHeight(0);

        if ($cf3j_filaTitulos !== null) {
            $cf3j_hoja->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd($cf3j_filaTitulos, $cf3j_filaTitulos);
        }
    }

    // Descarga el libro como archivo .xlsx
    protected function descargarExcel(Spreadsheet $cf3j_libro, string $cf3j_nombreArchivo): StreamedResponse
    {
        return response()->streamDownload(
            fn () => (new Xlsx($cf3j_libro))->save('php://output'),
            $cf3j_nombreArchivo,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    // Dibuja el PDF y escribe "Página X de Y" abajo a la derecha de cada hoja carta
    protected function numerarPaginas(DocumentoPdf $cf3j_pdf, string $cf3j_orientacion): void
    {
        [$cf3j_horizontal, $cf3j_vertical] = $cf3j_orientacion === 'landscape' ? [700, 585] : [520, 765];

        $cf3j_pdf->render();
        $cf3j_pdf->getDomPDF()->getCanvas()->page_text($cf3j_horizontal, $cf3j_vertical, 'Página {PAGE_NUM} de {PAGE_COUNT}', null, 7, [0.4, 0.4, 0.4]);
    }

    // DomPDF y PhpSpreadsheet arman todo el documento en memoria: un libro largo no cabe en los 128 MB ni en los 30 s que PHP da por defecto
    protected function prepararReporteLargo(): void
    {
        ini_set('memory_limit', '1G');
        set_time_limit(180);
        gc_disable(); // el recolector recorre todo el documento una y otra vez: sin él tarda la mitad
    }

    // Dibuja el PDF de un libro y escribe arriba a la derecha de cada hoja la página y la fecha de generación
    protected function dibujarLibro(DocumentoPdf $cf3j_pdf, string $cf3j_orientacion): void
    {
        $cf3j_horizontal = $cf3j_orientacion === 'landscape' ? 650 : 470;

        $cf3j_pdf->render();
        $cf3j_lienzo = $cf3j_pdf->getDomPDF()->getCanvas();
        $cf3j_lienzo->page_text($cf3j_horizontal, 26, 'Página {PAGE_NUM} de {PAGE_COUNT}', null, 9, [0, 0, 0]);
        $cf3j_lienzo->page_text($cf3j_horizontal, 38, 'Fecha: '.now()->format('d/m/Y H:i'), null, 9, [0, 0, 0]);
        gc_enable();
    }

    // Renglones que ocupa un texto en una columna del PDF, cortando por palabras (ancho y letra en puntos)
    protected function renglones(?string $cf3j_texto, float $cf3j_ancho, float $cf3j_tamano): int
    {
        $this->medidas ??= app('dompdf')->getFontMetrics();
        $cf3j_letra = $this->medidas->getFont('Helvetica');
        $cf3j_renglones = 1;
        $cf3j_usado = 0.0;

        foreach (explode(' ', (string) $cf3j_texto) as $cf3j_palabra) {
            $cf3j_largo = $this->medidas->getTextWidth($cf3j_palabra.' ', $cf3j_letra, $cf3j_tamano);
            if ($cf3j_usado > 0 && $cf3j_usado + $cf3j_largo > $cf3j_ancho) {
                $cf3j_renglones++;
                $cf3j_usado = 0.0;
            }
            $cf3j_usado += $cf3j_largo;
        }

        return $cf3j_renglones;
    }

    // Logo incrustado en el PDF (DomPDF no necesita acceder a archivos externos)
    protected function logoBase64(): ?string
    {
        $cf3j_ruta = public_path(config('empresa.logo'));

        return is_file($cf3j_ruta) ? 'data:image/png;base64,'.base64_encode(file_get_contents($cf3j_ruta)) : null;
    }
}
