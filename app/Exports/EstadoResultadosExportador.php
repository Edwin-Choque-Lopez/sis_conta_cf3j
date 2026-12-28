<?php

namespace App\Exports;

use App\Exports\Concerns\FormatoReporte;
use App\Reportes\EstadoResultados;
use App\Support\Montos;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Exporta el estado de resultados a Excel (valores sin fórmulas) y a PDF con firmas, en carta vertical
class EstadoResultadosExportador
{
    use FormatoReporte;

    // Título del reporte
    public const TITULO = 'ESTADO DE RESULTADOS';

    // Orientación del PDF y del Excel
    public const ORIENTACION = 'portrait';

    // Columnas => ancho en el Excel
    public const COLUMNAS = ['Código' => 14, 'Cuenta' => 62, 'Parcial Bs.' => 18, 'Total Bs.' => 18];

    // Fila de los títulos de columna en el Excel
    public const FILA_TITULOS = 5;

    // Negativos entre paréntesis y cero como guion
    private const FORMATO_MONTO = '#,##0.00;(#,##0.00);"-"';

    // Ancho de cada columna en el PDF, en %
    public const ANCHOS_PDF = [14, 52, 17, 17];

    // Medidas del PDF en puntos: ancho y alto útiles de la hoja (sin encabezado ni títulos), avisos, firmas, rellenos, letra y renglón
    private const ANCHO_HOJA = 552;

    private const ALTO_HOJA = 610;

    private const ALTO_AVISO = 32;

    private const ALTO_FIRMAS = 90;

    private const RELLENO = 8;

    private const RELLENO_VERTICAL = 3.2;

    private const RELLENO_TITULO = 7.5;

    private const LETRA = 8.25;

    private const RENGLON = 9.1;

    public function __construct(private readonly EstadoResultados $estado) {}

    // Libro de Excel: los importes son números, sin fórmulas
    public function excel(): StreamedResponse
    {
        $cf3j_libro = new Spreadsheet;
        $cf3j_hoja = $cf3j_libro->getActiveSheet()->setTitle('Estado de resultados');

        $this->encabezadoExcel($cf3j_hoja, self::TITULO.' — '.$this->estado->periodo->textoLargo().' — (Expresado en Bolivianos)');
        if ($cf3j_avisos = $this->estado->avisos()) {
            $this->notaExcel($cf3j_hoja, implode(' ', $cf3j_avisos));
        }
        $this->titulosExcel($cf3j_hoja, array_keys(self::COLUMNAS), self::FILA_TITULOS, 'D');

        $cf3j_primera = $cf3j_numero = self::FILA_TITULOS + 1;
        foreach ($this->estado->filas() as $cf3j_fila) {
            // Los códigos y nombres van como texto: nada se vuelve fórmula
            $cf3j_hoja->setCellValueExplicit("A{$cf3j_numero}", $cf3j_fila['codigo'], DataType::TYPE_STRING);
            $cf3j_hoja->setCellValueExplicit("B{$cf3j_numero}", $cf3j_fila['nombre'], DataType::TYPE_STRING);
            foreach (['C' => 'parcial', 'D' => 'total'] as $cf3j_columna => $cf3j_clave) {
                if ($cf3j_fila[$cf3j_clave] !== null) {
                    $cf3j_hoja->setCellValueExplicit("{$cf3j_columna}{$cf3j_numero}", Montos::desdeCentavos($cf3j_fila[$cf3j_clave]), DataType::TYPE_NUMERIC);
                }
            }

            if ($cf3j_fila['tipo'] !== 'cuenta') {
                $cf3j_hoja->getStyle("A{$cf3j_numero}:D{$cf3j_numero}")->getFont()->setBold(true);
            }
            if ($cf3j_fila['tipo'] === 'resultado') {
                $cf3j_bordes = $cf3j_hoja->getStyle("A{$cf3j_numero}:D{$cf3j_numero}")->getBorders();
                $cf3j_bordes->getTop()->setBorderStyle(Border::BORDER_THIN);
                $cf3j_bordes->getBottom()->setBorderStyle($cf3j_fila['clave'] === 'neta' ? Border::BORDER_DOUBLE : Border::BORDER_THIN);
            }
            $cf3j_numero++;
        }

        $cf3j_ultima = $cf3j_numero - 1;
        $cf3j_hoja->getStyle("A{$cf3j_primera}:D{$cf3j_ultima}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
        $cf3j_hoja->getStyle("B{$cf3j_primera}:B{$cf3j_ultima}")->getAlignment()->setWrapText(true);
        $cf3j_hoja->getStyle("C{$cf3j_primera}:D{$cf3j_ultima}")->getNumberFormat()->setFormatCode(self::FORMATO_MONTO);
        $cf3j_hoja->getStyle('C'.self::FILA_TITULOS.":D{$cf3j_ultima}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        foreach (array_values(self::COLUMNAS) as $cf3j_indice => $cf3j_ancho) {
            $cf3j_hoja->getColumnDimensionByColumn($cf3j_indice + 1)->setWidth($cf3j_ancho);
        }
        $cf3j_hoja->freezePane('A'.$cf3j_primera);
        $this->impresionExcel($cf3j_hoja, PageSetup::ORIENTATION_PORTRAIT, self::FILA_TITULOS);

        return $this->descargarExcel($cf3j_libro, $this->nombreArchivo('xlsx'));
    }

    // PDF vertical tamaño carta, con las firmas después del resultado
    public function pdf(): Response
    {
        $this->prepararPdfLargo();

        $cf3j_avisos = $this->estado->avisos();
        $cf3j_pdf = Pdf::loadView('pdf.estado-resultados', [
            'cf3j_estado' => $this->estado,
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

    // Reparte las filas en hojas (una tabla larga agota la memoria de DomPDF); la última deja lugar para las firmas
    private function hojas(int $cf3j_cantidadAvisos): array
    {
        $cf3j_hojas = [[]];
        $cf3j_usado = $cf3j_cantidadAvisos * self::ALTO_AVISO;

        foreach ($this->estado->filas() as $cf3j_fila) {
            $cf3j_alto = $this->altoFila($cf3j_fila);
            // Un rubro no queda solo al pie de la hoja: necesita lugar para su primera cuenta
            $cf3j_necesario = $cf3j_alto + ($cf3j_fila['tipo'] === 'rubro' ? 2 * self::RENGLON + self::RELLENO_VERTICAL : 0);

            if (end($cf3j_hojas) && $cf3j_usado + $cf3j_necesario > self::ALTO_HOJA) {
                $cf3j_hojas[] = [];
                $cf3j_usado = 0;
            }
            $cf3j_hojas[array_key_last($cf3j_hojas)][] = $cf3j_fila;
            $cf3j_usado += $cf3j_alto;
        }

        // Si las firmas no caben, pasan a otra hoja con las últimas filas, nunca solas
        if ($cf3j_usado + self::ALTO_FIRMAS > self::ALTO_HOJA) {
            $cf3j_hojas[] = array_splice($cf3j_hojas[array_key_last($cf3j_hojas)], -3);
        }

        return $cf3j_hojas;
    }

    // Alto de una fila en el PDF; el nombre de un rubro o resultado ocupa también la columna del código y va en negrilla
    private function altoFila(array $cf3j_fila): float
    {
        $cf3j_esCuenta = $cf3j_fila['tipo'] === 'cuenta';
        $cf3j_ancho = self::ANCHO_HOJA * ($cf3j_esCuenta ? self::ANCHOS_PDF[1] : self::ANCHOS_PDF[0] + self::ANCHOS_PDF[1] + self::ANCHOS_PDF[2]) / 100 - self::RELLENO;

        return $this->renglones($cf3j_fila['nombre'], $cf3j_ancho, self::LETRA) * self::RENGLON
            + ($cf3j_esCuenta ? self::RELLENO_VERTICAL : self::RELLENO_TITULO);
    }

    // Nombre del archivo: estado-de-resultados-2026-01-01-a-2026-12-31.pdf
    private function nombreArchivo(string $cf3j_extension): string
    {
        return 'estado-de-resultados-'.$this->estado->periodo->paraArchivo().'.'.$cf3j_extension;
    }
}
