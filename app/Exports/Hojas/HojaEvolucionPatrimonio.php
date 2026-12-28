<?php

namespace App\Exports\Hojas;

use App\Reportes\EvolucionPatrimonio;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// Hoja de la evolución del patrimonio: detalle, una columna por cuenta y el total; no lleva códigos de cuenta
class HojaEvolucionPatrimonio extends HojaEstado
{
    public const TITULO = 'ESTADO DE EVOLUCIÓN DEL PATRIMONIO';

    // Fila de los títulos de columna
    private const FILA_TITULOS = 10;

    // Ancho de las columnas de importes y alto de cada renglón de su título
    private const ANCHO_IMPORTE = 16.7;

    private const ALTO_RENGLON = 13;

    public function __construct(private readonly EvolucionPatrimonio $evolucion, bool $cf3j_conCodigos = true)
    {
        parent::__construct($cf3j_conCodigos);
    }

    public function nombreSiat(): string
    {
        return 'EEP';
    }

    public function nombre(): string
    {
        return 'EvolucionPatrimonio';
    }

    public function escribir(Worksheet $cf3j_hoja): void
    {
        $this->encabezado($cf3j_hoja, 'B', self::TITULO, $this->evolucion->periodo->textoCorte());

        // Títulos en varios renglones: la fila crece con el nombre más largo
        $cf3j_titulos = ['DETALLE', ...array_column($this->evolucion->columnas(), 'nombre'), 'TOTAL PATRIMONIO'];
        $cf3j_celdas = array_map(fn (int $cf3j_indice) => Coordinate::stringFromColumnIndex($cf3j_indice + 1).self::FILA_TITULOS, array_keys($cf3j_titulos));
        $this->titulos($cf3j_hoja, array_combine($cf3j_celdas, $cf3j_titulos));
        $cf3j_hoja->getStyle($cf3j_celdas[0].':'.end($cf3j_celdas))->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER);
        $cf3j_renglones = max(array_map(fn (string $cf3j_titulo) => substr_count(wordwrap($cf3j_titulo, 13, "\n", true), "\n") + 1, $cf3j_titulos));
        $cf3j_hoja->getRowDimension(self::FILA_TITULOS)->setRowHeight(self::ALTO_RENGLON * max(3, $cf3j_renglones));

        $cf3j_numero = self::FILA_TITULOS;
        foreach ($this->evolucion->filas() as $cf3j_fila) {
            $cf3j_numero++;
            $this->texto($cf3j_hoja, "A{$cf3j_numero}", $cf3j_fila['nombre']);
            foreach ([...array_values($cf3j_fila['importes']), $cf3j_fila['total']] as $cf3j_indice => $cf3j_importe) {
                // El cero queda en blanco, salvo en los saldos finales
                if ($cf3j_importe !== 0 || $cf3j_fila['tipo'] === 'final') {
                    $this->importe($cf3j_hoja, Coordinate::stringFromColumnIndex($cf3j_indice + 2).$cf3j_numero, $cf3j_importe);
                }
            }
        }
        $cf3j_ultima = Coordinate::stringFromColumnIndex(count($cf3j_titulos));
        $cf3j_hoja->getStyle("A{$cf3j_numero}:{$cf3j_ultima}{$cf3j_numero}")->getFont()->setBold(true);

        $cf3j_anchos = ['A' => max(32.7, ...array_map(fn (array $cf3j_fila) => mb_strlen($cf3j_fila['nombre']) * 1.15 + 2, $this->evolucion->filas()))];
        for ($cf3j_columna = 2; $cf3j_columna <= count($cf3j_titulos); $cf3j_columna++) {
            $cf3j_anchos[Coordinate::stringFromColumnIndex($cf3j_columna)] = self::ANCHO_IMPORTE;
        }
        $this->medidas($cf3j_hoja, $cf3j_anchos, self::FILA_TITULOS, PageSetup::ORIENTATION_LANDSCAPE);
    }
}
