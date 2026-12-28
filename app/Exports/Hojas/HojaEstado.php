<?php

namespace App\Exports\Hojas;

use App\Support\Montos;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// Hoja de Excel de un estado financiero con la estructura de iContab. La misma hoja sirve para el archivo separado (con los códigos
// de cuenta y colores por nivel) y para el del SIAT (sin códigos y todo en negro). Los importes son números, nunca fórmulas
abstract class HojaEstado
{
    // Formato de los importes: los negativos con signo menos, como en iContab
    protected const FORMATO_IMPORTE = '#,##0.00';

    // Espacios de sangría por cada nivel de cuenta
    private const SANGRIA = 4;

    // Color de las cuentas de nivel 3 y 4 en el archivo separado
    private const AZUL = '0000FF';

    public function __construct(protected readonly bool $conCodigos = true) {}

    // Nombre de la hoja dentro del archivo del SIAT
    abstract public function nombreSiat(): string;

    // Nombre de la hoja en el archivo separado
    abstract public function nombre(): string;

    // Escribe el estado completo en la hoja
    abstract public function escribir(Worksheet $cf3j_hoja): void;

    // Filas 1 a 7: empresa a la izquierda y, en la columna indicada, título, fecha y moneda
    protected function encabezado(Worksheet $cf3j_hoja, string $cf3j_columna, string $cf3j_titulo, string $cf3j_fecha): void
    {
        $this->texto($cf3j_hoja, 'A1', config('empresa.nombre'));
        $this->texto($cf3j_hoja, 'A2', 'NIT: '.config('empresa.nit'));
        $this->texto($cf3j_hoja, 'A3', mb_strtoupper(config('empresa.ciudad')));
        $this->texto($cf3j_hoja, "{$cf3j_columna}4", $cf3j_titulo);
        $this->texto($cf3j_hoja, "{$cf3j_columna}6", $cf3j_fecha);
        $this->texto($cf3j_hoja, "{$cf3j_columna}7", '(Expresado en Bolivianos)');

        $cf3j_hoja->getStyle("{$cf3j_columna}4:{$cf3j_columna}7")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $cf3j_hoja->getStyle("{$cf3j_columna}4")->getFont()->setBold(true)->setSize(16)->setUnderline(Font::UNDERLINE_SINGLE);
        $cf3j_hoja->getRowDimension(4)->setRowHeight(21);
    }

    // Títulos de columna en negrilla y centrados: ['B11' => 'NOMBRE DE LA CUENTA']
    protected function titulos(Worksheet $cf3j_hoja, array $cf3j_titulos): void
    {
        foreach ($cf3j_titulos as $cf3j_celda => $cf3j_texto) {
            $this->texto($cf3j_hoja, $cf3j_celda, $cf3j_texto);
            $cf3j_hoja->getStyle($cf3j_celda)->getFont()->setBold(true);
            $cf3j_hoja->getStyle($cf3j_celda)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
    }

    // Árbol de cuentas desde la fila indicada: código en A, nombre con sangría en B e importe (y nota) en su columna; devuelve la fila siguiente
    protected function arbol(Worksheet $cf3j_hoja, int $cf3j_numero, array $cf3j_filas, string $cf3j_columnaImporte, ?string $cf3j_columnaNota = null): int
    {
        foreach ($cf3j_filas as $cf3j_fila) {
            if ($this->conCodigos) {
                $cf3j_hoja->setCellValueExplicit("A{$cf3j_numero}", $cf3j_fila['codigo'], DataType::TYPE_NUMERIC);
                $cf3j_hoja->getStyle("A{$cf3j_numero}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            }
            $this->texto($cf3j_hoja, "B{$cf3j_numero}", str_repeat(' ', self::SANGRIA * ($cf3j_fila['nivel'] - 1)).$cf3j_fila['nombre']);
            if ($cf3j_columnaNota !== null && $cf3j_fila['nota'] !== '') {
                $this->texto($cf3j_hoja, "{$cf3j_columnaNota}{$cf3j_numero}", $cf3j_fila['nota']);
            }
            $this->importe($cf3j_hoja, "{$cf3j_columnaImporte}{$cf3j_numero}", $cf3j_fila['importe']);

            // Nivel 1 en negrilla y subrayado; 2 y 3 en negrilla; 3 y 4 en azul solo en el archivo separado
            $cf3j_letra = $cf3j_hoja->getStyle("A{$cf3j_numero}:{$cf3j_columnaImporte}{$cf3j_numero}")->getFont();
            $cf3j_letra->setBold($cf3j_fila['nivel'] <= 3);
            $cf3j_letra->setUnderline($cf3j_fila['nivel'] === 1 ? Font::UNDERLINE_SINGLE : Font::UNDERLINE_NONE);
            if ($this->conCodigos && in_array($cf3j_fila['nivel'], [3, 4], true)) {
                $cf3j_letra->getColor()->setRGB(self::AZUL);
            }
            $cf3j_numero++;
        }

        return $cf3j_numero;
    }

    // Fila de un total en negrilla: nombre (en B si no se indica) e importe en su columna
    protected function total(Worksheet $cf3j_hoja, int $cf3j_numero, string $cf3j_nombre, string $cf3j_columnaImporte, int $cf3j_centavos, string $cf3j_columnaNombre = 'B'): void
    {
        $this->texto($cf3j_hoja, "{$cf3j_columnaNombre}{$cf3j_numero}", $cf3j_nombre);
        $this->importe($cf3j_hoja, "{$cf3j_columnaImporte}{$cf3j_numero}", $cf3j_centavos);
        $cf3j_hoja->getStyle("{$cf3j_columnaNombre}{$cf3j_numero}:{$cf3j_columnaImporte}{$cf3j_numero}")->getFont()->setBold(true);
    }

    // Texto literal: nada se vuelve fórmula
    protected function texto(Worksheet $cf3j_hoja, string $cf3j_celda, string $cf3j_valor): void
    {
        $cf3j_hoja->setCellValueExplicit($cf3j_celda, $cf3j_valor, DataType::TYPE_STRING);
    }

    // Importe en centavos como número con dos decimales
    protected function importe(Worksheet $cf3j_hoja, string $cf3j_celda, int $cf3j_centavos): void
    {
        $cf3j_hoja->setCellValueExplicit($cf3j_celda, Montos::desdeCentavos($cf3j_centavos), DataType::TYPE_NUMERIC);
        $cf3j_hoja->getStyle($cf3j_celda)->getNumberFormat()->setFormatCode(self::FORMATO_IMPORTE);
    }

    // Ancho de las columnas (la B crece hasta el nombre más largo) e impresión en carta, al ancho de la hoja
    protected function medidas(Worksheet $cf3j_hoja, array $cf3j_anchos, int $cf3j_filaTitulos, string $cf3j_orientacion = PageSetup::ORIENTATION_PORTRAIT): void
    {
        foreach ($cf3j_anchos as $cf3j_columna => $cf3j_ancho) {
            $cf3j_hoja->getColumnDimension($cf3j_columna)->setWidth($cf3j_ancho);
        }

        $cf3j_hoja->getPageSetup()
            ->setPaperSize(PageSetup::PAPERSIZE_LETTER)
            ->setOrientation($cf3j_orientacion)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd($cf3j_filaTitulos, $cf3j_filaTitulos);
    }

    // Ancho de la columna de nombres para que no se corte el más largo, con su sangría
    protected function anchoNombres(array $cf3j_filas, float $cf3j_minimo): float
    {
        return max($cf3j_minimo, ...array_map(
            fn (array $cf3j_fila) => mb_strlen($cf3j_fila['nombre']) * 1.15 + self::SANGRIA * ($cf3j_fila['nivel'] - 1) * 0.5 + 2,
            $cf3j_filas,
        ) ?: [0]);
    }
}
