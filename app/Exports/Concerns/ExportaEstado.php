<?php

namespace App\Exports\Concerns;

use App\Exports\Hojas\HojaEstado;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Lo común al exportar un estado financiero: el Excel de una hoja y el PDF del árbol de cuentas, en carta vertical
trait ExportaEstado
{
    use FormatoReporte;

    // Ancho de las columnas CUENTA, NOMBRE DE CUENTA, SALDO y TOTAL en el PDF, en %
    public const ANCHOS_PDF = [13, 53, 17, 17];

    // Medidas del PDF en puntos: ancho y alto útiles de la hoja (sin encabezado ni títulos), pie con totales y firmas, rellenos, letra y renglón
    private const ANCHO_HOJA = 552;

    private const ALTO_HOJA = 610;

    private const ALTO_PIE = 150;

    private const RELLENO = 8;

    private const RELLENO_VERTICAL = 2.3;

    private const LETRA = 8.25;

    private const RENGLON = 9.1;

    // Sangría de cada nivel en el PDF, en puntos
    private const SANGRIA_PDF = 9;

    // Descarga un libro de Excel con una sola hoja
    protected function excelEstado(HojaEstado $cf3j_estado, string $cf3j_nombreArchivo): StreamedResponse
    {
        $cf3j_libro = new Spreadsheet;
        $cf3j_estado->escribir($cf3j_libro->getActiveSheet()->setTitle($cf3j_estado->nombre()));

        return $this->descargarExcel($cf3j_libro, $cf3j_nombreArchivo);
    }

    // PDF del árbol de cuentas con sus totales (nombre => centavos) y las firmas
    protected function pdfArbol(string $cf3j_titulo, string $cf3j_subtitulo, array $cf3j_filas, array $cf3j_totales, string $cf3j_nombreArchivo): Response
    {
        $this->prepararReporteLargo();

        $cf3j_pdf = Pdf::loadView('pdf.estado-arbol', [
            'cf3j_titulo' => $cf3j_titulo,
            'cf3j_subtitulo' => $cf3j_subtitulo,
            'cf3j_hojas' => $this->repartir($cf3j_filas, $this->altoCuenta(...), fn (array $cf3j_fila) => $cf3j_fila['movimiento'], self::ALTO_PIE),
            'cf3j_totales' => $cf3j_totales,
            'cf3j_anchos' => self::ANCHOS_PDF,
            'cf3j_sangria' => self::SANGRIA_PDF,
            'cf3j_empresa' => config('empresa'),
            'cf3j_logo' => $this->logoBase64(),
        ])->setPaper(self::PAPEL, 'portrait');

        $this->dibujarLibro($cf3j_pdf, 'portrait');

        return $cf3j_pdf->download($cf3j_nombreArchivo);
    }

    // Reparte las filas en hojas (una tabla larga agota la memoria de DomPDF); la última deja lugar para los totales y las firmas
    protected function repartir(array $cf3j_filas, callable $cf3j_altoFila, callable $cf3j_cierraRama, int $cf3j_altoPie): array
    {
        $cf3j_hojas = [[]];
        $cf3j_usado = 0;

        foreach ($cf3j_filas as $cf3j_indice => $cf3j_fila) {
            // Una cuenta que agrupa no queda sola al pie de la hoja: se cuenta el alto de su rama hasta la primera cuenta de movimiento
            $cf3j_necesario = 0;
            for ($cf3j_actual = $cf3j_indice; $cf3j_actual < count($cf3j_filas); $cf3j_actual++) {
                $cf3j_necesario += $cf3j_altoFila($cf3j_filas[$cf3j_actual]);
                if ($cf3j_cierraRama($cf3j_filas[$cf3j_actual])) {
                    break;
                }
            }

            if (end($cf3j_hojas) && $cf3j_usado + $cf3j_necesario > self::ALTO_HOJA) {
                $cf3j_hojas[] = [];
                $cf3j_usado = 0;
            }
            $cf3j_hojas[array_key_last($cf3j_hojas)][] = $cf3j_fila;
            $cf3j_usado += $cf3j_altoFila($cf3j_fila);
        }

        // Si el pie no cabe, pasa a otra hoja con las últimas filas, nunca solo
        if ($cf3j_usado + $cf3j_altoPie > self::ALTO_HOJA) {
            $cf3j_hojas[] = array_splice($cf3j_hojas[array_key_last($cf3j_hojas)], -3);
        }

        return $cf3j_hojas;
    }

    // Alto de una fila en el PDF según los renglones de su texto en un ancho
    protected function altoTexto(string $cf3j_texto, float $cf3j_ancho): float
    {
        return $this->renglones($cf3j_texto, $cf3j_ancho, self::LETRA) * self::RENGLON + self::RELLENO_VERTICAL;
    }

    // Alto de una cuenta del árbol: el nombre pierde ancho con su sangría
    private function altoCuenta(array $cf3j_fila): float
    {
        return $this->altoTexto($cf3j_fila['nombre'], self::ANCHO_HOJA * self::ANCHOS_PDF[1] / 100 - self::RELLENO - self::SANGRIA_PDF * ($cf3j_fila['nivel'] - 1));
    }
}
