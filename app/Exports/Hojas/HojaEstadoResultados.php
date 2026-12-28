<?php

namespace App\Exports\Hojas;

use App\Reportes\EstadoResultados;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// Hoja del estado de resultados: cuenta, nombre y bolivianos, con los totales al pie
class HojaEstadoResultados extends HojaEstado
{
    public const TITULO = 'ESTADO DE RESULTADOS';

    // Totales del pie, en orden: clave de EstadoResultados::totales() => nombre
    public const TOTALES = ['ingresos' => 'TOTAL INGRESOS', 'gastos' => 'TOTAL GASTOS', 'resultado' => 'RESULTADO DE LA GESTIÓN'];

    // Fila de los títulos de columna
    private const FILA_TITULOS = 11;

    public function __construct(private readonly EstadoResultados $estado, bool $cf3j_conCodigos = true)
    {
        parent::__construct($cf3j_conCodigos);
    }

    public function nombreSiat(): string
    {
        return 'ER';
    }

    public function nombre(): string
    {
        return 'EstadoResultados';
    }

    public function escribir(Worksheet $cf3j_hoja): void
    {
        $this->encabezado($cf3j_hoja, 'B', self::TITULO, $this->estado->periodo->textoTerminado());
        $this->titulos($cf3j_hoja, [
            ...($this->conCodigos ? ['A'.self::FILA_TITULOS => 'CUENTA'] : []),
            'B'.self::FILA_TITULOS => 'NOMBRE DE LA CUENTA',
            'C'.self::FILA_TITULOS => 'BOLIVIANOS',
        ]);

        // Los totales van después de una fila en blanco
        $cf3j_numero = $this->arbol($cf3j_hoja, self::FILA_TITULOS + 1, $this->estado->filas(), 'C');
        $cf3j_totales = $this->estado->totales();
        foreach (self::TOTALES as $cf3j_clave => $cf3j_nombre) {
            $this->total($cf3j_hoja, ++$cf3j_numero, $cf3j_nombre, 'C', $cf3j_totales[$cf3j_clave]);
        }

        $this->medidas($cf3j_hoja, ['A' => 11.7, 'B' => $this->anchoNombres($this->estado->filas(), 50.7), 'C' => 16.7, 'D' => 13.7], self::FILA_TITULOS);
    }
}
