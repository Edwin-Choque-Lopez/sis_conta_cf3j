<?php

namespace App\Exports;

use App\Exports\Concerns\FormatoReporte;
use App\Models\Cuenta;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Exporta el plan de cuentas (activas, desactivadas o todas) a CSV, Excel (xlsx) y PDF
class PlanCuentasExportador
{
    use FormatoReporte;

    public const ALCANCE_ACTIVAS = 'activas';

    public const ALCANCE_INACTIVAS = 'inactivas';

    public const ALCANCE_TODAS = 'todas';

    // Qué cuentas se exportan => título del reporte
    public const ALCANCES = [
        self::ALCANCE_ACTIVAS => 'Cuentas activas',
        self::ALCANCE_INACTIVAS => 'Cuentas desactivadas',
        self::ALCANCE_TODAS => 'Todas las cuentas',
    ];

    // Aviso del reporte de desactivadas
    private const NOTA_CONTEXTO = 'En cursiva y gris: cuentas padre activas que se incluyen para mostrar la jerarquía.';

    // Encabezados de las columnas (mismo orden que cada fila de filas())
    public const COLUMNAS = ['Cuenta', 'Nombre de la cuenta', 'Nivel', 'Mayor', 'Tipo'];

    // Orientación del plan de cuentas
    public const ORIENTACION = 'landscape';

    // Estilo de cada nivel en PDF y Excel: negrilla, subrayado y color del texto
    public const ESTILOS_NIVEL = [
        1 => ['negrita' => true, 'subrayado' => true, 'color' => '000000'],
        2 => ['negrita' => true, 'subrayado' => false, 'color' => '000000'],
        3 => ['negrita' => true, 'subrayado' => false, 'color' => '1D4ED8'],
        4 => ['negrita' => false, 'subrayado' => false, 'color' => '1D4ED8'],
        5 => ['negrita' => false, 'subrayado' => false, 'color' => '000000'],
        6 => ['negrita' => false, 'subrayado' => false, 'color' => '4B5563'],
    ];

    // Cuentas del alcance ordenadas por código, con su tipo (cuenta de nivel 1) y su padre
    public function filas(string $cf3j_alcance = self::ALCANCE_TODAS): Collection
    {
        $cf3j_cuentas = Cuenta::query()->orderBy('codigo_cuenta')->get();
        $cf3j_porId = $cf3j_cuentas->keyBy('id');
        $cf3j_raices = [];
        $cf3j_incluidas = $this->idsIncluidos($cf3j_cuentas, $cf3j_porId, $cf3j_alcance);

        return $cf3j_cuentas->map(function (Cuenta $cf3j_cuenta) use ($cf3j_porId, &$cf3j_raices, $cf3j_incluidas) {
            // El padre siempre aparece antes que la hija, así que su raíz ya está calculada
            $cf3j_cuentaPadre = $cf3j_porId->get($cf3j_cuenta->cuenta_padre_id);
            $cf3j_raices[$cf3j_cuenta->id] = $cf3j_cuentaPadre ? $cf3j_raices[$cf3j_cuentaPadre->id] : $cf3j_cuenta;

            if (! isset($cf3j_incluidas[$cf3j_cuenta->id])) {
                return null;
            }

            return [
                // true: cuenta padre activa que solo se muestra para ver la jerarquía de las desactivadas
                'contexto' => $cf3j_incluidas[$cf3j_cuenta->id] === 'contexto',
                'codigo' => $cf3j_cuenta->codigo_cuenta,
                'nombre' => $cf3j_cuenta->nombre_cuenta,
                'nivel' => $cf3j_cuenta->nivel,
                'codigo_padre' => $cf3j_cuentaPadre?->codigo_cuenta ?? '',
                'tipo' => $cf3j_raices[$cf3j_cuenta->id]->nombre_cuenta,
            ];
        })->filter()->values();
    }

    // Ids a exportar => 'cuenta' o 'contexto' (las desactivadas llevan sus cuentas padre para ver la jerarquía)
    private function idsIncluidos(Collection $cf3j_cuentas, Collection $cf3j_porId, string $cf3j_alcance): array
    {
        if ($cf3j_alcance === self::ALCANCE_TODAS) {
            return $cf3j_cuentas->mapWithKeys(fn (Cuenta $cf3j_cuenta) => [$cf3j_cuenta->id => 'cuenta'])->all();
        }

        $cf3j_activas = $cf3j_alcance === self::ALCANCE_ACTIVAS;
        $cf3j_idsIncluidos = $cf3j_cuentas->filter(fn (Cuenta $cf3j_cuenta) => $cf3j_cuenta->estado === $cf3j_activas)
            ->mapWithKeys(fn (Cuenta $cf3j_cuenta) => [$cf3j_cuenta->id => 'cuenta'])
            ->all();

        // Las cuentas activas nunca tienen un padre inactivo, así que solo las desactivadas necesitan contexto
        if (! $cf3j_activas) {
            foreach (array_keys($cf3j_idsIncluidos) as $cf3j_idCuenta) {
                for ($cf3j_cuentaPadre = $cf3j_porId->get($cf3j_porId->get($cf3j_idCuenta)->cuenta_padre_id); $cf3j_cuentaPadre && ! isset($cf3j_idsIncluidos[$cf3j_cuentaPadre->id]); $cf3j_cuentaPadre = $cf3j_porId->get($cf3j_cuentaPadre->cuenta_padre_id)) {
                    $cf3j_idsIncluidos[$cf3j_cuentaPadre->id] = 'contexto';
                }
            }
        }

        return $cf3j_idsIncluidos;
    }

    // CSV separado por ";" y con BOM UTF-8 para que Excel en español lo abra con tildes y columnas
    public function csv(string $cf3j_alcance = self::ALCANCE_TODAS): StreamedResponse
    {
        $cf3j_filas = $this->filas($cf3j_alcance)->map(fn (array $cf3j_fila) => array_diff_key($cf3j_fila, ['contexto' => true]));

        return response()->streamDownload(function () use ($cf3j_filas) {
            $cf3j_archivoSalida = fopen('php://output', 'w');
            fwrite($cf3j_archivoSalida, "\xEF\xBB\xBF");
            fputcsv($cf3j_archivoSalida, self::COLUMNAS, ';', escape: '');

            foreach ($cf3j_filas as $cf3j_fila) {
                fputcsv($cf3j_archivoSalida, array_map($this->textoSeguroCsv(...), array_values($cf3j_fila)), ';', escape: '');
            }

            fclose($cf3j_archivoSalida);
        }, $this->nombreArchivo('csv', $cf3j_alcance), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // Libro de Excel con encabezado de la empresa, filtros, sangría y estilo según el nivel, listo para imprimir en carta horizontal
    public function excel(string $cf3j_alcance = self::ALCANCE_TODAS): StreamedResponse
    {
        $cf3j_filas = $this->filas($cf3j_alcance);
        $cf3j_libro = new Spreadsheet;
        $cf3j_hoja = $cf3j_libro->getActiveSheet()->setTitle('Plan de cuentas');
        $cf3j_ultimaColumna = 'E';

        // Encabezado de la empresa
        $this->encabezadoExcel($cf3j_hoja, 'PLAN DE CUENTAS — '.mb_strtoupper(self::ALCANCES[$cf3j_alcance]));
        if ($cf3j_alcance === self::ALCANCE_INACTIVAS) {
            $this->notaExcel($cf3j_hoja, self::NOTA_CONTEXTO);
        }

        // Fila de títulos de columna
        $this->titulosExcel($cf3j_hoja, self::COLUMNAS, 5, $cf3j_ultimaColumna);

        // Datos: los textos se guardan como texto explícito (los códigos no pierden ceros y nada se vuelve fórmula)
        $cf3j_columnasTexto = ['A' => 'codigo', 'B' => 'nombre', 'D' => 'codigo_padre', 'E' => 'tipo'];
        $cf3j_fila = 6;
        foreach ($cf3j_filas as $cf3j_datosFila) {
            foreach ($cf3j_columnasTexto as $cf3j_columna => $cf3j_clave) {
                $cf3j_hoja->setCellValueExplicit("{$cf3j_columna}{$cf3j_fila}", $cf3j_datosFila[$cf3j_clave], DataType::TYPE_STRING);
            }
            $cf3j_hoja->setCellValue("C{$cf3j_fila}", $cf3j_datosFila['nivel']);

            // Sangría por nivel y estilo del nivel (ESTILOS_NIVEL)
            $cf3j_hoja->getStyle("B{$cf3j_fila}")->getAlignment()->setIndent($cf3j_datosFila['nivel'] - 1);
            $cf3j_estilo = self::ESTILOS_NIVEL[$cf3j_datosFila['nivel']] ?? self::ESTILOS_NIVEL[5];
            $cf3j_hoja->getStyle("A{$cf3j_fila}:{$cf3j_ultimaColumna}{$cf3j_fila}")->getFont()
                ->setBold($cf3j_estilo['negrita'])
                ->setUnderline($cf3j_estilo['subrayado'] ? Font::UNDERLINE_SINGLE : Font::UNDERLINE_NONE)
                ->getColor()->setRGB($cf3j_estilo['color']);
            // Cuentas padre activas que solo dan contexto: cursiva y gris
            if ($cf3j_datosFila['contexto']) {
                $cf3j_hoja->getStyle("A{$cf3j_fila}:{$cf3j_ultimaColumna}{$cf3j_fila}")->getFont()->setItalic(true)->getColor()->setRGB('6B7280');
            }
            $cf3j_fila++;
        }

        // Bordes, anchos, filtros y títulos fijos al desplazarse
        $cf3j_ultimaFila = $cf3j_fila - 1;
        $cf3j_hoja->getStyle("A5:{$cf3j_ultimaColumna}{$cf3j_ultimaFila}")->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('D1D5DB');
        foreach (['A' => 16, 'B' => 70, 'C' => 7, 'D' => 16, 'E' => 16] as $cf3j_columna => $cf3j_ancho) {
            $cf3j_hoja->getColumnDimension($cf3j_columna)->setWidth($cf3j_ancho);
        }
        $cf3j_hoja->setAutoFilter("A5:{$cf3j_ultimaColumna}{$cf3j_ultimaFila}");
        $cf3j_hoja->freezePane('A6');

        $this->impresionExcel($cf3j_hoja, PageSetup::ORIENTATION_LANDSCAPE, 5);

        return $this->descargarExcel($cf3j_libro, $this->nombreArchivo('xlsx', $cf3j_alcance));
    }

    // PDF horizontal tamaño carta con encabezado de la empresa y número de página
    public function pdf(string $cf3j_alcance = self::ALCANCE_TODAS): Response
    {
        // DomPDF arma toda la tabla en memoria: ~150 MB para 459 cuentas, más que los 128 MB por defecto de PHP
        ini_set('memory_limit', '512M');

        $cf3j_pdf = Pdf::loadView('pdf.plan-cuentas', [
            'cf3j_filas' => $this->filas($cf3j_alcance),
            'cf3j_titulo' => self::ALCANCES[$cf3j_alcance],
            'cf3j_nota' => $cf3j_alcance === self::ALCANCE_INACTIVAS ? self::NOTA_CONTEXTO : null,
            'cf3j_empresa' => config('empresa'),
            'cf3j_logo' => $this->logoBase64(),
            'cf3j_fecha' => now()->format('d/m/Y H:i'),
            'cf3j_estilos' => self::ESTILOS_NIVEL,
        ])->setPaper(self::PAPEL, self::ORIENTACION);

        $this->numerarPaginas($cf3j_pdf, self::ORIENTACION);

        return $cf3j_pdf->download($this->nombreArchivo('pdf', $cf3j_alcance));
    }

    // Antepone ' a los textos que empiezan con = + - @ para que Excel no los ejecute como fórmula
    private function textoSeguroCsv(mixed $cf3j_valorCelda): mixed
    {
        return is_string($cf3j_valorCelda) && preg_match('/^[=+\-@\t\r]/', $cf3j_valorCelda) ? "'".$cf3j_valorCelda : $cf3j_valorCelda;
    }

    // Nombre del archivo descargado, con el alcance (salvo el plan completo) y la fecha del día
    private function nombreArchivo(string $cf3j_extension, string $cf3j_alcance): string
    {
        $cf3j_sufijo = match ($cf3j_alcance) {
            self::ALCANCE_ACTIVAS => '-activas',
            self::ALCANCE_INACTIVAS => '-desactivadas',
            default => '',
        };

        return 'plan-de-cuentas'.$cf3j_sufijo.'-'.now()->format('Y-m-d').'.'.$cf3j_extension;
    }
}
