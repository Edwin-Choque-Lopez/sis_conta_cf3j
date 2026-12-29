<?php

namespace App\Exports;

use App\Exports\Concerns\FormatoReporte;
use App\Reportes\SumasYSaldos;
use App\Support\Montos;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Exporta el balance de comprobación de sumas y saldos a Excel (para el SIAT: valores sin fórmulas) y a PDF con firmas
class SumasYSaldosExportador
{
    use FormatoReporte;

    // Título del reporte
    public const TITULO = 'BALANCE DE COMPROBACIÓN DE SUMAS Y SALDOS';

    // Orientación del PDF y del Excel
    public const ORIENTACION = 'landscape';

    // Ancho de cada columna en el Excel
    private const ANCHOS_EXCEL = ['A' => 8, 'B' => 8, 'C' => 11, 'D' => 11, 'E' => 11, 'F' => 48, 'G' => 48, 'H' => 16, 'I' => 16, 'J' => 16, 'K' => 16];

    // Ancho de cada columna en el PDF, en %
    public const ANCHOS_PDF = [4.5, 5, 7, 7, 7, 21, 20.5, 7, 7, 7, 7];

    // Medidas del PDF en puntos: ancho y alto útiles de la hoja (sin encabezado, títulos ni totales), firmas, rellenos, letra y renglón
    private const ANCHO_HOJA = 750;

    private const ALTO_HOJA = 465;

    private const ALTO_AVISO = 22;

    private const ALTO_FIRMAS = 85;

    private const RELLENO = 5;

    private const RELLENO_VERTICAL = 3.2;

    private const LETRA = 7.5;

    private const RENGLON = 8.25;

    public function __construct(private readonly SumasYSaldos $balance) {}

    // Libro de Excel: los importes son números y los totales también (el SIAT rechaza las fórmulas)
    public function excel(): StreamedResponse
    {
        $cf3j_libro = new Spreadsheet;
        $cf3j_hoja = $cf3j_libro->getActiveSheet()->setTitle('Sumas y saldos');

        $this->encabezadoExcel($cf3j_hoja, self::TITULO.' — '.$this->balance->periodo->textoLargo().' — (Expresado en Bolivianos)');
        if ($cf3j_avisos = $this->balance->avisos()) {
            $this->notaExcel($cf3j_hoja, implode(' ', $cf3j_avisos));
        }

        // Dos filas de títulos con celdas combinadas
        $cf3j_hoja->fromArray([
            ['CODIFICACIÓN DE LA CUENTA', null, null, null, null, 'NOMBRE DE LA CUENTA', 'CUENTA PRINCIPAL', 'SUMAS', null, 'SALDOS', null],
            ['CLASE', 'GRUPO', 'SUBGRUPO', 'CUENTA PRINCIPAL', 'CUENTA ANALÍTICA', null, null, 'DEBE', 'HABER', 'DEUDOR', 'ACREEDOR'],
        ], null, 'A6');
        foreach (['A6:E6', 'F6:F7', 'G6:G7', 'H6:I6', 'J6:K6'] as $cf3j_rango) {
            $cf3j_hoja->mergeCells($cf3j_rango);
        }
        $cf3j_hoja->getStyle('A6:K7')->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
        $cf3j_hoja->getRowDimension(7)->setRowHeight(30);

        $cf3j_fila = 8;
        foreach ($this->balance->cuentas() as $cf3j_cuenta) {
            foreach (['A' => 'clase', 'B' => 'grupo', 'C' => 'subgrupo'] as $cf3j_columna => $cf3j_clave) {
                if ($cf3j_cuenta[$cf3j_clave] !== '') {
                    $cf3j_hoja->setCellValueExplicit("{$cf3j_columna}{$cf3j_fila}", $cf3j_cuenta[$cf3j_clave], DataType::TYPE_NUMERIC);
                }
            }
            // Los códigos de tres dígitos van como texto para conservar sus ceros
            foreach (['D' => 'principal', 'E' => 'analitica', 'F' => 'nombre', 'G' => 'cuenta_principal'] as $cf3j_columna => $cf3j_clave) {
                $cf3j_hoja->setCellValueExplicit("{$cf3j_columna}{$cf3j_fila}", $cf3j_cuenta[$cf3j_clave], DataType::TYPE_STRING);
            }
            $this->importesExcel($cf3j_hoja, $cf3j_fila++, $cf3j_cuenta);
        }

        $cf3j_hoja->setCellValue("A{$cf3j_fila}", 'TOTALES');
        $cf3j_hoja->mergeCells("A{$cf3j_fila}:G{$cf3j_fila}");
        $this->importesExcel($cf3j_hoja, $cf3j_fila, $this->balance->totales());
        $cf3j_hoja->getStyle("A{$cf3j_fila}:K{$cf3j_fila}")->getFont()->setBold(true);

        // Formatos: cuadrícula, códigos centrados y cero como guion
        $cf3j_hoja->getStyle("A6:K{$cf3j_fila}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $cf3j_hoja->getStyle("A8:E{$cf3j_fila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $cf3j_hoja->getStyle("A{$cf3j_fila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $cf3j_hoja->getStyle("A8:K{$cf3j_fila}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
        $cf3j_hoja->getStyle("F8:G{$cf3j_fila}")->getAlignment()->setWrapText(true);
        $cf3j_hoja->getStyle("H8:K{$cf3j_fila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $cf3j_hoja->getStyle("H8:K{$cf3j_fila}")->getNumberFormat()->setFormatCode('#,##0.00;-#,##0.00;"-"');

        foreach (self::ANCHOS_EXCEL as $cf3j_columna => $cf3j_ancho) {
            $cf3j_hoja->getColumnDimension($cf3j_columna)->setWidth($cf3j_ancho);
        }
        $cf3j_hoja->freezePane('A8');
        $this->impresionExcel($cf3j_hoja, PageSetup::ORIENTATION_LANDSCAPE);
        $cf3j_hoja->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(6, 7);

        return $this->descargarExcel($cf3j_libro, $this->nombreArchivo('xlsx'));
    }

    // PDF horizontal tamaño carta, con las firmas después de los totales
    public function pdf(): Response
    {
        $this->prepararReporteLargo();

        $cf3j_avisos = $this->balance->avisos();
        $cf3j_pdf = Pdf::loadView('pdf.sumas-y-saldos', [
            'cf3j_balance' => $this->balance,
            'cf3j_titulo' => self::TITULO,
            'cf3j_hojas' => $this->hojas(count($cf3j_avisos)),
            'cf3j_anchos' => self::ANCHOS_PDF,
            'cf3j_avisos' => $cf3j_avisos,
            'cf3j_empresa' => config('empresa'),
            'cf3j_logo' => $this->logoBase64(),
        ])->setPaper(self::PAPEL, self::ORIENTACION);

        $this->dibujarLibro($cf3j_pdf, self::ORIENTACION);

        return $cf3j_pdf->download($this->nombreArchivo('pdf'));
    }

    // Escribe las cuatro columnas de importes de una fila
    private function importesExcel(Worksheet $cf3j_hoja, int $cf3j_fila, array $cf3j_importes): void
    {
        foreach (array_combine(['H', 'I', 'J', 'K'], SumasYSaldos::IMPORTES) as $cf3j_columna => $cf3j_clave) {
            $cf3j_hoja->setCellValueExplicit("{$cf3j_columna}{$cf3j_fila}", Montos::desdeCentavos($cf3j_importes[$cf3j_clave]), DataType::TYPE_NUMERIC);
        }
    }

    // Reparte las cuentas en hojas (una tabla larga agota la memoria de DomPDF); la última deja lugar para las firmas
    private function hojas(int $cf3j_cantidadAvisos): array
    {
        $cf3j_hojas = [[]];
        $cf3j_usado = $cf3j_cantidadAvisos * self::ALTO_AVISO;

        foreach ($this->balance->cuentas() as $cf3j_cuenta) {
            $cf3j_alto = self::RENGLON * max(
                $this->renglones($cf3j_cuenta['nombre'], self::ANCHO_HOJA * self::ANCHOS_PDF[5] / 100 - self::RELLENO, self::LETRA),
                $this->renglones($cf3j_cuenta['cuenta_principal'], self::ANCHO_HOJA * self::ANCHOS_PDF[6] / 100 - self::RELLENO, self::LETRA),
            ) + self::RELLENO_VERTICAL;

            if (end($cf3j_hojas) && $cf3j_usado + $cf3j_alto > self::ALTO_HOJA) {
                $cf3j_hojas[] = [];
                $cf3j_usado = 0;
            }
            $cf3j_hojas[array_key_last($cf3j_hojas)][] = $cf3j_cuenta;
            $cf3j_usado += $cf3j_alto;
        }

        // Si las firmas no caben, pasan a otra hoja con las últimas cuentas y los totales, nunca solas
        if ($cf3j_usado + self::ALTO_FIRMAS > self::ALTO_HOJA) {
            $cf3j_hojas[] = array_splice($cf3j_hojas[array_key_last($cf3j_hojas)], -3);
        }

        return $cf3j_hojas;
    }

    // Nombre que pide el SIAT: SIAT-SUMASYSALDOS-NIT-AAAA-MM
    private function nombreArchivo(string $cf3j_extension): string
    {
        return 'SIAT-SUMASYSALDOS-'.config('empresa.nit').'-'.$this->balance->periodo->hasta->format('Y-m').'.'.$cf3j_extension;
    }
}
