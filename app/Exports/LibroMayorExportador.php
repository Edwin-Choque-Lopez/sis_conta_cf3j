<?php

namespace App\Exports;

use App\Exports\Concerns\FormatoReporte;
use App\Reportes\LibroMayor;
use App\Support\Montos;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\FontMetrics;
use Generator;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Exporta el Libro Mayor a Excel y PDF con el diseño de la empresa: un bloque por cuenta con saldo anterior, movimientos y totales
class LibroMayorExportador
{
    use FormatoReporte;

    // Orientación del PDF y del Excel
    public const ORIENTACION = 'landscape';

    // Columnas => ancho en el Excel
    public const COLUMNAS = [
        'FECHA' => 11, 'N° Doc.' => 11, 'RAZÓN SOCIAL' => 30, 'GLOSA' => 45, 'REFERENCIA' => 35,
        'N° CHEQUE' => 13, 'T.C.' => 8, 'DEBE' => 15, 'HABER' => 15, 'SALDO' => 15,
    ];

    // Ancho de cada columna en el PDF, en % (mismo orden que COLUMNAS)
    public const ANCHOS_PDF = [5.8, 5.5, 14, 31.1, 13.8, 6.5, 3.4, 6.5, 6.5, 6.9];

    // Medidas del PDF en puntos: ancho y alto útiles de la hoja (sin encabezado, títulos ni totales), rellenos de celda, letra y renglón
    private const ANCHO_HOJA = 750;

    private const ALTO_HOJA = 460;

    private const ALTO_AVISO = 32;

    private const RELLENO = 5;

    private const RELLENO_VERTICAL = 2.4;

    private const LETRA = 7.5;

    private const RENGLON = 8.25;

    // Filas que admite el PDF (cinco por cuenta más sus movimientos); con más se agota la memoria
    public const MAX_FILAS_PDF = 4000;

    // Medidas de la letra de DomPDF
    private ?FontMetrics $medidas = null;

    public function __construct(private readonly LibroMayor $mayor) {}

    // Libro de Excel: importes como números y totales como fórmulas
    public function excel(): StreamedResponse
    {
        $cf3j_libro = new Spreadsheet;
        $cf3j_hoja = $cf3j_libro->getActiveSheet()->setTitle('Libro mayor');

        $this->encabezadoExcel($cf3j_hoja, 'LIBRO MAYOR — '.$this->mayor->periodo->textoLargo().' — (Expresado en Bolivianos)');
        if ($cf3j_aviso = $this->mayor->avisoExcluidos()) {
            $this->notaExcel($cf3j_hoja, $cf3j_aviso);
        }

        $cf3j_fila = 6;
        foreach ($this->mayor->cuentas() as $cf3j_cuenta) {
            $cf3j_hoja->setCellValue("A{$cf3j_fila}", 'Cuenta:');
            $cf3j_hoja->setCellValueExplicit("C{$cf3j_fila}", $cf3j_cuenta['codigo'], DataType::TYPE_STRING);
            $cf3j_hoja->setCellValue('A'.($cf3j_fila + 1), 'Nombre de Cuenta:');
            $cf3j_hoja->setCellValueExplicit('C'.($cf3j_fila + 1), $cf3j_cuenta['nombre'], DataType::TYPE_STRING);
            $cf3j_hoja->getStyle("A{$cf3j_fila}:C".($cf3j_fila + 1))->getFont()->setBold(true)->setSize(12);

            // Títulos de columna entre dos líneas
            $cf3j_fila += 2;
            $cf3j_hoja->fromArray(array_keys(self::COLUMNAS), null, "A{$cf3j_fila}");
            $cf3j_hoja->getStyle("A{$cf3j_fila}:J{$cf3j_fila}")->applyFromArray([
                'font' => ['bold' => true],
                'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN], 'bottom' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
            $cf3j_hoja->getStyle("G{$cf3j_fila}:J{$cf3j_fila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            // Saldo anterior: el del día previo al período
            $cf3j_primeraFila = ++$cf3j_fila;
            $cf3j_hoja->setCellValue("A{$cf3j_fila}", Date::PHPToExcel($this->mayor->fechaAnterior()->format('Y-m-d')));
            $cf3j_hoja->setCellValue("E{$cf3j_fila}", 'Saldo anterior');
            $cf3j_hoja->setCellValueExplicit("J{$cf3j_fila}", Montos::desdeCentavos($cf3j_cuenta['anterior']), DataType::TYPE_NUMERIC);

            foreach ($this->mayor->movimientos($cf3j_cuenta) as $cf3j_movimiento) {
                $cf3j_fila++;
                $cf3j_hoja->setCellValue("A{$cf3j_fila}", Date::PHPToExcel($cf3j_movimiento['fecha']->format('Y-m-d')));

                // Los textos se guardan como texto explícito: nada se vuelve fórmula
                foreach (['B' => 'numero', 'C' => 'razon_social', 'D' => 'glosa', 'E' => 'referencia', 'F' => 'documento'] as $cf3j_columna => $cf3j_clave) {
                    $cf3j_hoja->setCellValueExplicit("{$cf3j_columna}{$cf3j_fila}", (string) $cf3j_movimiento[$cf3j_clave], DataType::TYPE_STRING);
                }
                if ($cf3j_movimiento['tipo_cambio'] !== '') {
                    $cf3j_hoja->setCellValueExplicit("G{$cf3j_fila}", $cf3j_movimiento['tipo_cambio'], DataType::TYPE_NUMERIC);
                }
                foreach (['H' => 'debe', 'I' => 'haber', 'J' => 'saldo'] as $cf3j_columna => $cf3j_clave) {
                    $cf3j_hoja->setCellValueExplicit("{$cf3j_columna}{$cf3j_fila}", Montos::desdeCentavos($cf3j_movimiento[$cf3j_clave]), DataType::TYPE_NUMERIC);
                }
            }

            // Totales: suma del período y saldo final
            $cf3j_ultimaFila = $cf3j_fila++;
            $cf3j_hoja->setCellValue("E{$cf3j_fila}", 'TOTALES');
            $cf3j_hoja->setCellValue("H{$cf3j_fila}", "=SUM(H{$cf3j_primeraFila}:H{$cf3j_ultimaFila})");
            $cf3j_hoja->setCellValue("I{$cf3j_fila}", "=SUM(I{$cf3j_primeraFila}:I{$cf3j_ultimaFila})");
            $cf3j_hoja->setCellValue("J{$cf3j_fila}", "=J{$cf3j_ultimaFila}");
            $cf3j_hoja->getStyle("A{$cf3j_fila}:J{$cf3j_fila}")->applyFromArray([
                'font' => ['bold' => true],
                'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN], 'bottom' => ['borderStyle' => Border::BORDER_DOUBLE]],
            ]);

            // Formatos del bloque
            $cf3j_hoja->getStyle("A{$cf3j_primeraFila}:A{$cf3j_ultimaFila}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            $cf3j_hoja->getStyle("A{$cf3j_primeraFila}:A{$cf3j_ultimaFila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $cf3j_hoja->getStyle("G{$cf3j_primeraFila}:G{$cf3j_ultimaFila}")->getNumberFormat()->setFormatCode('0.00##');
            $cf3j_hoja->getStyle("H{$cf3j_primeraFila}:J{$cf3j_fila}")->getNumberFormat()->setFormatCode('#,##0.00');
            $cf3j_hoja->getStyle("A{$cf3j_primeraFila}:J{$cf3j_ultimaFila}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
            $cf3j_hoja->getStyle("C{$cf3j_primeraFila}:E{$cf3j_ultimaFila}")->getAlignment()->setWrapText(true);

            // Dos filas en blanco antes de la cuenta siguiente
            $cf3j_fila += 3;
        }

        if ($this->mayor->cuentas()->isEmpty()) {
            $cf3j_hoja->setCellValue('A6', 'No hay cuentas con movimientos en este período.');
        }

        foreach (array_values(self::COLUMNAS) as $cf3j_indice => $cf3j_ancho) {
            $cf3j_hoja->getColumnDimensionByColumn($cf3j_indice + 1)->setWidth($cf3j_ancho);
        }
        $this->impresionExcel($cf3j_hoja, PageSetup::ORIENTATION_LANDSCAPE);

        return $this->descargarExcel($cf3j_libro, $this->nombreArchivo('xlsx'));
    }

    // Aviso si hay demasiados movimientos para un solo PDF; null si cabe
    public function errorPdf(): ?string
    {
        return $this->mayor->cantidadFilas() <= self::MAX_FILAS_PDF ? null
            : 'Hay demasiados movimientos para un solo PDF: elija una cuenta o fechas más cercanas, o use el Excel.';
    }

    // PDF horizontal tamaño carta: cada cuenta empieza en una hoja nueva
    public function pdf(): Response
    {
        $this->prepararPdfLargo();

        $cf3j_aviso = $this->mayor->avisoExcluidos();
        $cf3j_pdf = Pdf::loadView('pdf.libro-mayor', [
            'cf3j_mayor' => $this->mayor,
            'cf3j_hojas' => $this->hojas($cf3j_aviso !== null),
            'cf3j_anchos' => self::ANCHOS_PDF,
            'cf3j_aviso' => $cf3j_aviso,
            'cf3j_empresa' => config('empresa'),
            'cf3j_logo' => $this->logoBase64(),
        ])->setPaper(self::PAPEL, self::ORIENTACION);

        $this->dibujarLibro($cf3j_pdf, self::ORIENTACION);

        return $cf3j_pdf->download($this->nombreArchivo('pdf'));
    }

    // Reparte los movimientos en hojas: con una sola tabla larga, DomPDF la copia en cada salto y se queda sin memoria
    private function hojas(bool $cf3j_conAviso): Generator
    {
        $cf3j_usado = $cf3j_conAviso ? self::ALTO_AVISO : 0; // el aviso ocupa lugar solo en la primera hoja

        foreach ($this->mayor->cuentas() as $cf3j_cuenta) {
            $cf3j_usado += self::RENGLON + self::RELLENO_VERTICAL; // fila del saldo anterior
            $cf3j_movimientos = [];
            $cf3j_esPrimera = true;

            foreach ($this->mayor->movimientos($cf3j_cuenta) as $cf3j_movimiento) {
                $cf3j_alto = $this->altoFila($cf3j_movimiento);

                if ($cf3j_movimientos && $cf3j_usado + $cf3j_alto > self::ALTO_HOJA) {
                    yield ['cuenta' => $cf3j_cuenta, 'movimientos' => $cf3j_movimientos, 'primera' => $cf3j_esPrimera, 'ultima' => false];
                    [$cf3j_movimientos, $cf3j_esPrimera, $cf3j_usado] = [[], false, 0];
                }

                $cf3j_movimientos[] = $cf3j_movimiento;
                $cf3j_usado += $cf3j_alto;
            }

            yield ['cuenta' => $cf3j_cuenta, 'movimientos' => $cf3j_movimientos, 'primera' => $cf3j_esPrimera, 'ultima' => true];
            $cf3j_usado = 0;
        }
    }

    // Alto de un movimiento: el de su texto con más renglones
    private function altoFila(array $cf3j_movimiento): float
    {
        return self::RENGLON * max(
            $this->renglones($cf3j_movimiento['razon_social'], self::ANCHOS_PDF[2]),
            $this->renglones($cf3j_movimiento['glosa'], self::ANCHOS_PDF[3]),
            $this->renglones($cf3j_movimiento['referencia'], self::ANCHOS_PDF[4]),
        ) + self::RELLENO_VERTICAL;
    }

    // Renglones que ocupa un texto en una columna del ancho indicado (en %), cortando por palabras
    private function renglones(?string $cf3j_texto, float $cf3j_porcentaje): int
    {
        $this->medidas ??= app('dompdf')->getFontMetrics();
        $cf3j_letra = $this->medidas->getFont('Helvetica');
        $cf3j_ancho = self::ANCHO_HOJA * $cf3j_porcentaje / 100 - self::RELLENO;
        $cf3j_renglones = 1;
        $cf3j_usado = 0.0;

        foreach (explode(' ', (string) $cf3j_texto) as $cf3j_palabra) {
            $cf3j_largo = $this->medidas->getTextWidth($cf3j_palabra.' ', $cf3j_letra, self::LETRA);
            if ($cf3j_usado > 0 && $cf3j_usado + $cf3j_largo > $cf3j_ancho) {
                $cf3j_renglones++;
                $cf3j_usado = 0.0;
            }
            $cf3j_usado += $cf3j_largo;
        }

        return $cf3j_renglones;
    }

    // Nombre del archivo: libro-mayor-4030112005-2026-01-01-a-2026-12-10.pdf
    private function nombreArchivo(string $cf3j_extension): string
    {
        return 'libro-mayor-'.($this->mayor->cuenta ? $this->mayor->cuenta->codigo_cuenta.'-' : '').$this->mayor->periodo->paraArchivo().'.'.$cf3j_extension;
    }
}
