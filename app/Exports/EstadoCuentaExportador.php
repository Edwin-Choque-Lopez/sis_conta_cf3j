<?php

namespace App\Exports;

use App\Exports\Concerns\FormatoReporte;
use App\Reportes\EstadoCuenta;
use App\Support\Montos;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Exporta el Estado de Cuenta a Excel y PDF con el diseño de la hoja de la empresa: una tabla por cuenta con saldo
class EstadoCuentaExportador
{
    use FormatoReporte;

    public const TITULO = 'ESTADO DE CUENTA';

    public const COLUMNAS = ['Nº DOCUMENTO', 'NOMBRE', 'DETALLE', 'SALDO A COBRAR', 'OBSERVACIONES'];

    public const ORIENTACION = 'portrait';

    // Deudas que admite el PDF: cada cuenta es una sola tabla y DomPDF gasta mucha memoria
    public const MAX_FILAS_PDF = 1000;

    // Ancho de cada columna en el Excel
    private const ANCHOS_EXCEL = ['A' => 16, 'B' => 34, 'C' => 60, 'D' => 18, 'E' => 34];

    public function __construct(private readonly EstadoCuenta $estado) {}

    // Motivo por el que no se puede generar el PDF; null si se puede
    public function errorPdf(): ?string
    {
        return $this->estado->cantidadFilas() <= self::MAX_FILAS_PDF ? null
            : 'El reporte tiene más de '.number_format(self::MAX_FILAS_PDF).' deudas y no cabe en un PDF: elija menos cuentas o descargue el Excel.';
    }

    // Libro de Excel: los saldos son números
    public function excel(): StreamedResponse
    {
        $cf3j_libro = new Spreadsheet;
        $cf3j_hoja = $cf3j_libro->getActiveSheet()->setTitle('Estado de cuenta');
        $this->encabezadoExcel($cf3j_hoja, self::TITULO.' — '.$this->estado->periodo->textoCorte().' — (Expresado en Bolivianos)');

        $cf3j_fila = 5;
        foreach ($this->estado->conSaldo() as $cf3j_bloque) {
            foreach ([self::TITULO, $cf3j_bloque['nombre'], $this->corte()] as $cf3j_texto) {
                $cf3j_hoja->setCellValueExplicit("A{$cf3j_fila}", $cf3j_texto, DataType::TYPE_STRING);
                $cf3j_hoja->mergeCells("A{$cf3j_fila}:E{$cf3j_fila}");
                $cf3j_hoja->getStyle("A{$cf3j_fila}")->applyFromArray(['font' => ['bold' => true], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);
                $cf3j_fila++;
            }

            $cf3j_inicio = $cf3j_fila;
            $cf3j_hoja->fromArray(self::COLUMNAS, null, "A{$cf3j_fila}");
            $cf3j_hoja->getStyle("A{$cf3j_fila}:E{$cf3j_fila}")->applyFromArray(['font' => ['bold' => true], 'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER]]);
            $cf3j_fila++;

            foreach ($cf3j_bloque['filas'] as $cf3j_deuda) {
                // Los textos se guardan como texto explícito: nada se vuelve fórmula
                foreach (['A' => 'documento', 'B' => 'nombre', 'C' => 'detalle', 'E' => 'observaciones'] as $cf3j_columna => $cf3j_clave) {
                    $cf3j_hoja->setCellValueExplicit("{$cf3j_columna}{$cf3j_fila}", $cf3j_deuda[$cf3j_clave], DataType::TYPE_STRING);
                }
                $cf3j_hoja->setCellValueExplicit("D{$cf3j_fila}", Montos::desdeCentavos($cf3j_deuda['saldo']), DataType::TYPE_NUMERIC);
                $cf3j_fila++;
            }

            $cf3j_hoja->setCellValue("A{$cf3j_fila}", 'TOTAL');
            $cf3j_hoja->mergeCells("A{$cf3j_fila}:C{$cf3j_fila}");
            $cf3j_hoja->setCellValueExplicit("D{$cf3j_fila}", Montos::desdeCentavos($cf3j_bloque['total']), DataType::TYPE_NUMERIC);
            $cf3j_hoja->getStyle("A{$cf3j_fila}:E{$cf3j_fila}")->getFont()->setBold(true);
            $cf3j_hoja->getStyle("A{$cf3j_fila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $cf3j_hoja->getStyle("A{$cf3j_inicio}:E{$cf3j_fila}")->applyFromArray([
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
            ]);
            $cf3j_hoja->getStyle('D'.($cf3j_inicio + 1).":D{$cf3j_fila}")->getNumberFormat()->setFormatCode('#,##0.00');
            $cf3j_fila += 3;
        }

        if ($this->estado->conSaldo()->isEmpty()) {
            $cf3j_hoja->setCellValue("A{$cf3j_fila}", 'No hay deudas por cobrar a esta fecha.');
        }

        foreach (self::ANCHOS_EXCEL as $cf3j_columna => $cf3j_ancho) {
            $cf3j_hoja->getColumnDimension($cf3j_columna)->setWidth($cf3j_ancho);
        }
        $this->impresionExcel($cf3j_hoja, PageSetup::ORIENTATION_PORTRAIT);

        return $this->descargarExcel($cf3j_libro, $this->nombreArchivo('xlsx'));
    }

    // PDF vertical tamaño carta
    public function pdf(): Response
    {
        $this->prepararReporteLargo();

        $cf3j_pdf = Pdf::loadView('pdf.estado-cuenta', [
            'cf3j_bloques' => $this->estado->conSaldo(),
            'cf3j_titulo' => self::TITULO,
            'cf3j_corte' => $this->corte(),
            'cf3j_columnas' => self::COLUMNAS,
            'cf3j_empresa' => config('empresa'),
            'cf3j_logo' => $this->logoBase64(),
        ])->setPaper(self::PAPEL, self::ORIENTACION);

        $this->dibujarLibro($cf3j_pdf, self::ORIENTACION);

        return $cf3j_pdf->download($this->nombreArchivo('pdf'));
    }

    // Fecha como en la hoja de la empresa: "al 31 de Marzo de 2025"
    private function corte(): string
    {
        return lcfirst($this->estado->periodo->textoCorte());
    }

    private function nombreArchivo(string $cf3j_extension): string
    {
        return 'estado-de-cuenta-'.$this->estado->periodo->hasta->format('Y-m').'.'.$cf3j_extension;
    }
}
