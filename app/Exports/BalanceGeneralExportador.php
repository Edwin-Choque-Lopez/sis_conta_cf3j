<?php

namespace App\Exports;

use App\Exports\Concerns\ExportaEstado;
use App\Exports\Hojas\HojaBalanceGeneral;
use App\Reportes\BalanceGeneral;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Exporta el balance general a Excel (estructura de iContab) y a PDF con firmas
class BalanceGeneralExportador
{
    use ExportaEstado;

    public function __construct(private readonly BalanceGeneral $balance) {}

    // Libro de Excel con una sola hoja
    public function excel(): StreamedResponse
    {
        return $this->excelEstado(new HojaBalanceGeneral($this->balance), $this->nombreArchivo('xlsx'));
    }

    // PDF vertical tamaño carta: la clase va en la columna TOTAL y el resto en SALDO
    public function pdf(): Response
    {
        $cf3j_totales = $this->balance->totales();

        return $this->pdfArbol(
            HojaBalanceGeneral::TITULO,
            $this->balance->periodo->textoCorte(),
            $this->balance->filas(),
            ['TOTAL ACTIVO' => $cf3j_totales['activo'], 'TOTAL PASIVO + PATRIMONIO NETO' => $cf3j_totales['pasivo_patrimonio']],
            $this->nombreArchivo('pdf'),
        );
    }

    // Nombre del archivo: balance-general-2026-12-31.pdf
    private function nombreArchivo(string $cf3j_extension): string
    {
        return 'balance-general-'.$this->balance->periodo->hasta->toDateString().'.'.$cf3j_extension;
    }
}
