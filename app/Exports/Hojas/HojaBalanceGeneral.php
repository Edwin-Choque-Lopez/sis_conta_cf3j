<?php

namespace App\Exports\Hojas;

use App\Reportes\BalanceGeneral;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// Hoja del balance general: cuenta, nombre, nota y bolivianos, con los totales al pie
class HojaBalanceGeneral extends HojaEstado
{
    public const TITULO = 'BALANCE GENERAL';

    // Fila de los títulos de columna
    private const FILA_TITULOS = 11;

    public function __construct(private readonly BalanceGeneral $balance, bool $cf3j_conCodigos = true)
    {
        parent::__construct($cf3j_conCodigos);
    }

    public function nombreSiat(): string
    {
        return 'BG';
    }

    public function nombre(): string
    {
        return 'BalanceGeneral';
    }

    public function escribir(Worksheet $cf3j_hoja): void
    {
        $this->encabezado($cf3j_hoja, 'B', self::TITULO, $this->balance->periodo->textoCorte());
        $this->titulos($cf3j_hoja, [
            ...($this->conCodigos ? ['A'.self::FILA_TITULOS => 'CUENTA'] : []),
            'B'.self::FILA_TITULOS => 'NOMBRE DE LA CUENTA',
            'C'.self::FILA_TITULOS => 'NOTA',
            'D'.self::FILA_TITULOS => 'BOLIVIANOS',
        ]);

        $cf3j_siguiente = $this->arbol($cf3j_hoja, self::FILA_TITULOS + 1, $this->balance->filas(), 'D', 'C');

        // Una fila en blanco y los dos totales
        $cf3j_totales = $this->balance->totales();
        $this->total($cf3j_hoja, $cf3j_siguiente + 1, 'TOTAL ACTIVO', 'D', $cf3j_totales['activo']);
        $this->total($cf3j_hoja, $cf3j_siguiente + 2, 'TOTAL PASIVO + PATRIMONIO NETO', 'D', $cf3j_totales['pasivo_patrimonio']);

        $this->medidas($cf3j_hoja, ['A' => 11.7, 'B' => $this->anchoNombres($this->balance->filas(), 50.7), 'C' => 9.7, 'D' => 16.7, 'E' => 13.7], self::FILA_TITULOS);
    }
}
