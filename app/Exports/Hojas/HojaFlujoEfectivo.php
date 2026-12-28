<?php

namespace App\Exports\Hojas;

use App\Reportes\FlujoEfectivo;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

// Hoja del flujo de efectivo: variación de cada cuenta con su clasificación y, al pie, los totales por actividad y el efectivo disponible
class HojaFlujoEfectivo extends HojaEstado
{
    public const TITULO = 'ESTADO DE FLUJO DE EFECTIVO';

    // Totales del pie, en orden: clave de FlujoEfectivo::totales() => nombre (el doble espacio del último es el de iContab)
    public const TOTALES = [
        'operacion' => 'TOTAL EFECTIVO EN ACTIVIDADES DE OPERACIÓN',
        'inversion' => 'TOTAL EFECTIVO EN ACTIVIDADES DE INVERSIÓN',
        'financiacion' => 'TOTAL EFECTIVO EN ACTIVIDADES DE FINANCIACIÓN',
        'diferencia' => 'DIFERENCIA DE EFECTIVO DE LA GESTIÓN',
        'inicial' => 'SALDO DISPONIBLE DE EFECTIVO AL INICIO DE GESTIÓN',
        'final' => 'SALDO DISPONIBLE DE EFECTIVO  AL FINAL DE LA GESTIÓN',
    ];

    // Clasificación de una cuenta que no la tiene
    public const SIN_CLASIFICAR = 'SIN CLASIFICAR';

    // Segunda fila de los títulos de columna
    private const FILA_TITULOS = 11;

    public function __construct(private readonly FlujoEfectivo $flujo, bool $cf3j_conCodigos = true)
    {
        parent::__construct($cf3j_conCodigos);
    }

    public function nombreSiat(): string
    {
        return 'EFE';
    }

    public function nombre(): string
    {
        return 'FlujoEfectivo';
    }

    public function escribir(Worksheet $cf3j_hoja): void
    {
        $this->encabezado($cf3j_hoja, 'C', self::TITULO, $this->flujo->periodo->textoCorte());
        $this->titulos($cf3j_hoja, [
            'E10' => 'GESTIÓN', 'F10' => 'GESTIÓN',
            ...($this->conCodigos ? ['A11' => 'CUENTA'] : []),
            'B11' => 'VARIACION', 'C11' => 'DETALLE DE LA CUENTA', 'D11' => 'CLASIFICACIÓN', 'E11' => 'ANTERIOR', 'F11' => 'ACTUAL', 'G11' => 'VARIACIÓN',
        ]);

        $cf3j_numero = self::FILA_TITULOS + 1;
        foreach ($this->flujo->filas() as $cf3j_fila) {
            if ($this->conCodigos) {
                $cf3j_hoja->setCellValueExplicit("A{$cf3j_numero}", $cf3j_fila['codigo'], DataType::TYPE_NUMERIC);
                $cf3j_hoja->getStyle("A{$cf3j_numero}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            }
            $this->texto($cf3j_hoja, "B{$cf3j_numero}", $cf3j_fila['variacion']);
            $this->texto($cf3j_hoja, "C{$cf3j_numero}", $cf3j_fila['nombre']);
            $this->texto($cf3j_hoja, "D{$cf3j_numero}", $cf3j_fila['clasificacion'] ?? self::SIN_CLASIFICAR);
            // Una cuenta sin saldo anterior lo deja en blanco
            if ($cf3j_fila['anterior'] !== 0) {
                $this->importe($cf3j_hoja, "E{$cf3j_numero}", $cf3j_fila['anterior']);
            }
            $this->importe($cf3j_hoja, "F{$cf3j_numero}", $cf3j_fila['actual']);
            $this->importe($cf3j_hoja, "G{$cf3j_numero}", $cf3j_fila['efecto']);
            $cf3j_numero++;
        }

        // Los totales van después de una fila en blanco
        $cf3j_totales = $this->flujo->totales();
        foreach (self::TOTALES as $cf3j_clave => $cf3j_nombre) {
            $this->total($cf3j_hoja, ++$cf3j_numero, $cf3j_nombre, 'E', $cf3j_totales[$cf3j_clave], 'C');
        }

        $cf3j_detalle = max(45.7, ...array_map(fn (array $cf3j_fila) => mb_strlen($cf3j_fila['nombre']) * 1.15 + 2, $this->flujo->filas()) ?: [0]);
        $this->medidas(
            $cf3j_hoja,
            ['A' => 11.7, 'B' => 14.7, 'C' => $cf3j_detalle, 'D' => 15.7, 'E' => 16.7, 'F' => 16.7, 'G' => 16.7],
            self::FILA_TITULOS,
            PageSetup::ORIENTATION_LANDSCAPE,
        );
    }
}
