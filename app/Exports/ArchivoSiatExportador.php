<?php

namespace App\Exports;

use App\Exports\Concerns\FormatoReporte;
use App\Exports\Hojas\HojaBalanceGeneral;
use App\Exports\Hojas\HojaEstadoResultados;
use App\Exports\Hojas\HojaEvolucionPatrimonio;
use App\Exports\Hojas\HojaFlujoEfectivo;
use App\Reportes\EstadosFinancieros;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Archivo único de los estados financieros para el SIAT: las hojas BG, ER, EEP y EFE, sin códigos de cuenta, colores ni fórmulas
class ArchivoSiatExportador
{
    use FormatoReporte;

    public function __construct(private readonly EstadosFinancieros $estados) {}

    // Libro de Excel con las cuatro hojas; se abre en la primera
    public function excel(): StreamedResponse
    {
        $cf3j_libro = new Spreadsheet;
        $cf3j_libro->removeSheetByIndex(0);

        foreach ($this->hojas() as $cf3j_estado) {
            $cf3j_estado->escribir($cf3j_libro->createSheet()->setTitle($cf3j_estado->nombreSiat()));
        }
        $cf3j_libro->setActiveSheetIndex(0);

        return $this->descargarExcel($cf3j_libro, $this->nombreArchivo());
    }

    // Nombre que pide el SIAT: SIAT-ESTADOSFINANCIEROS-NIT-AAAA-12.xlsx
    public function nombreArchivo(): string
    {
        return 'SIAT-ESTADOSFINANCIEROS-'.config('empresa.nit').'-'.$this->estados->periodo->hasta->format('Y-m').'.xlsx';
    }

    // Hojas en el orden del SIAT
    private function hojas(): array
    {
        return [
            new HojaBalanceGeneral($this->estados->balance, false),
            new HojaEstadoResultados($this->estados->resultados, false),
            new HojaEvolucionPatrimonio($this->estados->evolucion, false),
            new HojaFlujoEfectivo($this->estados->flujo, false),
        ];
    }
}
