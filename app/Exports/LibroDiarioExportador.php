<?php

namespace App\Exports;

use App\Exports\Concerns\FormatoReporte;
use App\Models\Comprobante;
use App\Reportes\LibroDiario;
use App\Support\Montos;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Calculation\Calculation;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Exporta el Libro Diario a Excel (una fila por línea, para filtrar) y a PDF (agrupado por asiento, para imprimir)
class LibroDiarioExportador
{
    use FormatoReporte;

    // Orientación del PDF
    public const ORIENTACION = 'portrait';

    // Columnas del Excel => ancho
    public const COLUMNAS = [
        'Fecha' => 11, 'Nro. Doc.' => 11, 'Tipo' => 11, 'Clase' => 10, 'Razón social' => 30, 'Glosa' => 45,
        'Cuenta' => 13, 'Nombre de la cuenta' => 38, 'Detalle' => 35, 'Debe Bs.' => 16, 'Haber Bs.' => 16, 'Estado' => 10,
    ];

    // Fila de los títulos de columna en el Excel
    public const FILA_TITULOS = 5;

    // Importes con coma de miles y dos decimales; el cero queda en blanco
    private const FORMATO_MONTO = '#,##0.00;-#,##0.00;';

    // Filas que admite el PDF (seis por asiento más sus líneas); con más se agota la memoria
    public const MAX_FILAS_PDF = 9000;

    public function __construct(private readonly LibroDiario $diario) {}

    // Libro de Excel: importes como números y el total como fórmula que solo suma los vigentes
    public function excel(): StreamedResponse
    {
        $this->prepararReporteLargo();
        $cf3j_libro = new Spreadsheet;
        $cf3j_hoja = $cf3j_libro->getActiveSheet()->setTitle('Libro diario');

        $this->encabezadoExcel($cf3j_hoja, 'LIBRO DIARIO — '.$this->diario->descripcion().' — En bolivianos');
        if ($cf3j_aviso = $this->diario->avisoExcluidos()) {
            $this->notaExcel($cf3j_hoja, $cf3j_aviso);
        }
        $this->titulosExcel($cf3j_hoja, array_keys(self::COLUMNAS), self::FILA_TITULOS, 'L');

        $cf3j_primeraFila = self::FILA_TITULOS + 1;
        $cf3j_fila = $cf3j_primeraFila;

        // Línea más oscura donde empieza cada asiento: el estilo se crea una vez y se repite por su número (crearlo en cada asiento era lo más lento)
        $cf3j_hoja->getStyle("A{$cf3j_fila}:L{$cf3j_fila}")->getBorders()->getTop()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('6B7280');
        $cf3j_estiloInicio = $cf3j_hoja->getCell("A{$cf3j_fila}")->getXfIndex();

        foreach ($this->diario->asientos() as $cf3j_asiento) {
            foreach (range('A', 'L') as $cf3j_columna) {
                $cf3j_hoja->getCell("{$cf3j_columna}{$cf3j_fila}")->setXfIndex($cf3j_estiloInicio);
            }

            $cf3j_inicioAsiento = $cf3j_fila;

            foreach ($cf3j_asiento['lineas'] as $cf3j_linea) {
                $cf3j_hoja->setCellValue("A{$cf3j_fila}", Date::PHPToExcel($cf3j_asiento['fecha']->format('Y-m-d')));

                // Los textos se guardan como texto explícito: nada se vuelve fórmula
                foreach ([
                    'B' => $cf3j_asiento['numero'],
                    'C' => mb_convert_case($cf3j_asiento['tipo_comprobante'], MB_CASE_TITLE),
                    'D' => $cf3j_asiento['clase'] ?? Comprobante::CLASES_ASIENTO[Comprobante::CLASE_NORMAL],
                    'E' => $cf3j_asiento['destinatario'],
                    'F' => $cf3j_asiento['glosa'],
                    'G' => $cf3j_linea['codigo'],
                    'H' => $cf3j_linea['cuenta'],
                    'I' => $cf3j_linea['glosa'],
                    'L' => $cf3j_asiento['anulado'] ? 'Anulado' : 'Vigente',
                ] as $cf3j_columna => $cf3j_texto) {
                    $cf3j_hoja->setCellValueExplicit("{$cf3j_columna}{$cf3j_fila}", (string) $cf3j_texto, DataType::TYPE_STRING);
                }

                $cf3j_hoja->setCellValueExplicit("J{$cf3j_fila}", Montos::desdeCentavos($cf3j_linea['debe']), DataType::TYPE_NUMERIC);
                $cf3j_hoja->setCellValueExplicit("K{$cf3j_fila}", Montos::desdeCentavos($cf3j_linea['haber']), DataType::TYPE_NUMERIC);
                $cf3j_fila++;
            }

            // Los anulados van en gris y con sus importes tachados
            if ($cf3j_asiento['anulado']) {
                $cf3j_hoja->getStyle("A{$cf3j_inicioAsiento}:L".($cf3j_fila - 1))->getFont()->getColor()->setRGB('9CA3AF');
                $cf3j_hoja->getStyle("J{$cf3j_inicioAsiento}:K".($cf3j_fila - 1))->getFont()->setStrikethrough(true);
            }
        }

        $cf3j_ultimaFila = max($cf3j_fila - 1, $cf3j_primeraFila);
        $cf3j_filaTotal = $cf3j_ultimaFila + 1;

        // Totales generales: solo las filas «Vigente»
        $cf3j_hoja->setCellValue("I{$cf3j_filaTotal}", 'TOTAL GENERAL');
        foreach (['J', 'K'] as $cf3j_columna) {
            $cf3j_hoja->setCellValue("{$cf3j_columna}{$cf3j_filaTotal}",
                "=SUMIFS({$cf3j_columna}{$cf3j_primeraFila}:{$cf3j_columna}{$cf3j_ultimaFila},L{$cf3j_primeraFila}:L{$cf3j_ultimaFila},\"Vigente\")");
        }
        // El resultado de las fórmulas ya se conoce: sin esto la librería las calcula fila por fila y un año tarda el doble
        $cf3j_totales = $this->diario->totales();
        $cf3j_calculo = Calculation::getInstance($cf3j_libro);
        foreach (['J' => 'debe', 'K' => 'haber'] as $cf3j_columna => $cf3j_clave) {
            $cf3j_calculo->saveValueToCache($cf3j_hoja->getTitle()."!{$cf3j_columna}{$cf3j_filaTotal}", (float) Montos::desdeCentavos($cf3j_totales[$cf3j_clave]));
        }

        $cf3j_hoja->getStyle("A{$cf3j_filaTotal}:L{$cf3j_filaTotal}")->applyFromArray([
            'font' => ['bold' => true],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM], 'bottom' => ['borderStyle' => Border::BORDER_DOUBLE]],
        ]);

        // Formatos, anchos, filtros y títulos fijos al desplazarse
        $cf3j_hoja->getStyle("A{$cf3j_primeraFila}:A{$cf3j_ultimaFila}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $cf3j_hoja->getStyle("J{$cf3j_primeraFila}:K{$cf3j_ultimaFila}")->getNumberFormat()->setFormatCode(self::FORMATO_MONTO);
        $cf3j_hoja->getStyle("J{$cf3j_filaTotal}:K{$cf3j_filaTotal}")->getNumberFormat()->setFormatCode('#,##0.00');
        $cf3j_hoja->getStyle("A{$cf3j_primeraFila}:L{$cf3j_ultimaFila}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
        $cf3j_hoja->getStyle("E{$cf3j_primeraFila}:I{$cf3j_ultimaFila}")->getAlignment()->setWrapText(true);
        $cf3j_hoja->getStyle('J'.self::FILA_TITULOS.':K'.self::FILA_TITULOS)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $cf3j_hoja->getStyle("A{$cf3j_primeraFila}:A{$cf3j_ultimaFila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $cf3j_hoja->getStyle('L'.self::FILA_TITULOS.":L{$cf3j_ultimaFila}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        foreach (array_values(self::COLUMNAS) as $cf3j_indice => $cf3j_ancho) {
            $cf3j_hoja->getColumnDimensionByColumn($cf3j_indice + 1)->setWidth($cf3j_ancho);
        }
        $cf3j_hoja->setAutoFilter('A'.self::FILA_TITULOS.":L{$cf3j_ultimaFila}");
        $cf3j_hoja->freezePane('A'.$cf3j_primeraFila);
        $this->impresionExcel($cf3j_hoja, PageSetup::ORIENTATION_LANDSCAPE, self::FILA_TITULOS);

        return $this->descargarExcel($cf3j_libro, $this->nombreArchivo('xlsx'));
    }

    // Aviso si hay demasiadas líneas para un solo Excel; null si caben
    public function errorExcel(): ?string
    {
        return $this->diario->cantidadLineas() <= self::MAX_LINEAS_EXCEL ? null
            : 'El período tiene demasiadas líneas para un solo Excel: elija fechas más cercanas.';
    }

    // Aviso si el período es demasiado largo para un solo PDF; null si cabe
    public function errorPdf(): ?string
    {
        return $this->diario->cantidadFilas() <= self::MAX_FILAS_PDF ? null
            : 'El período tiene demasiados asientos para un solo PDF: elija fechas más cercanas o use el Excel.';
    }

    // PDF vertical tamaño carta: cada comprobante con su cabecera, sus líneas y su total
    public function pdf(): Response
    {
        $this->prepararReporteLargo();

        $cf3j_pdf = Pdf::loadView('pdf.libro-diario', [
            'cf3j_asientos' => $this->diario->asientos(),
            'cf3j_totales' => $this->diario->totales(),
            'cf3j_descripcion' => $this->diario->descripcion(),
            'cf3j_aviso' => $this->diario->avisoExcluidos(),
            'cf3j_empresa' => config('empresa'),
            'cf3j_logo' => $this->logoBase64(),
        ])->setPaper(self::PAPEL, self::ORIENTACION);

        $this->dibujarLibro($cf3j_pdf, self::ORIENTACION);

        return $cf3j_pdf->download($this->nombreArchivo('pdf'));
    }

    // Nombre del archivo: libro-diario-2026-04-05-a-2026-05-13.pdf, con «-ingresos» si se filtró el tipo
    private function nombreArchivo(string $cf3j_extension): string
    {
        return 'libro-diario-'.$this->diario->periodo->paraArchivo()
            .($this->diario->tipo ? '-'.mb_strtolower($this->diario->tipo).'s' : '').'.'.$cf3j_extension;
    }
}
