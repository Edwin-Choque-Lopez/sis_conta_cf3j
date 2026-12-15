<?php

namespace App\Exports;

use App\Models\Cuenta;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Exporta el plan de cuentas (activas, desactivadas o todas) a CSV, Excel (xlsx) y PDF
class PlanCuentasExportador
{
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
    public const COLUMNAS = [
        'Código', 'Nombre de la cuenta', 'Nivel', 'Tipo', 'Código padre',
        'Cuenta padre', 'Acepta movimiento', 'Estado', 'Descripción de uso',
    ];

    // Cuentas del alcance ordenadas por código, con su tipo (cuenta de nivel 1) y su padre
    public function filas(string $alcance = self::ALCANCE_TODAS): Collection
    {
        $cuentas = Cuenta::query()->orderBy('codigo_cuenta')->get();
        $porId = $cuentas->keyBy('id');
        $raices = [];
        $incluidas = $this->idsIncluidos($cuentas, $porId, $alcance);

        return $cuentas->map(function (Cuenta $cuenta) use ($porId, &$raices, $incluidas) {
            // El padre siempre aparece antes que la hija, así que su raíz ya está calculada
            $padre = $porId->get($cuenta->cuenta_padre_id);
            $raices[$cuenta->id] = $padre ? $raices[$padre->id] : $cuenta;

            if (! isset($incluidas[$cuenta->id])) {
                return null;
            }

            return [
                // true: cuenta padre activa que solo se muestra para ver la jerarquía de las desactivadas
                'contexto' => $incluidas[$cuenta->id] === 'contexto',
                'codigo' => $cuenta->codigo_cuenta,
                'nombre' => $cuenta->nombre_cuenta,
                'nivel' => $cuenta->nivel,
                'tipo' => $raices[$cuenta->id]->nombre_cuenta,
                'codigo_padre' => $padre?->codigo_cuenta ?? '',
                'nombre_padre' => $padre?->nombre_cuenta ?? '',
                'acepta_movimiento' => $cuenta->acepta_movimiento ? 'Sí' : 'No',
                'estado' => $cuenta->estado ? 'Activa' : 'Inactiva',
                'descripcion' => $cuenta->descripcion_uso ?? '',
            ];
        })->filter()->values();
    }

    // Ids a exportar => 'cuenta' o 'contexto' (las desactivadas llevan sus cuentas padre para ver la jerarquía)
    private function idsIncluidos(Collection $cuentas, Collection $porId, string $alcance): array
    {
        if ($alcance === self::ALCANCE_TODAS) {
            return $cuentas->mapWithKeys(fn (Cuenta $cuenta) => [$cuenta->id => 'cuenta'])->all();
        }

        $activas = $alcance === self::ALCANCE_ACTIVAS;
        $ids = $cuentas->filter(fn (Cuenta $cuenta) => $cuenta->estado === $activas)
            ->mapWithKeys(fn (Cuenta $cuenta) => [$cuenta->id => 'cuenta'])
            ->all();

        // Las cuentas activas nunca tienen un padre inactivo, así que solo las desactivadas necesitan contexto
        if (! $activas) {
            foreach (array_keys($ids) as $id) {
                for ($padre = $porId->get($porId->get($id)->cuenta_padre_id); $padre && ! isset($ids[$padre->id]); $padre = $porId->get($padre->cuenta_padre_id)) {
                    $ids[$padre->id] = 'contexto';
                }
            }
        }

        return $ids;
    }

    // CSV separado por ";" y con BOM UTF-8 para que Excel en español lo abra con tildes y columnas
    public function csv(string $alcance = self::ALCANCE_TODAS): StreamedResponse
    {
        $filas = $this->filas($alcance)->map(fn (array $fila) => array_diff_key($fila, ['contexto' => true]));

        return response()->streamDownload(function () use ($filas) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, self::COLUMNAS, ';', escape: '');

            foreach ($filas as $fila) {
                fputcsv($salida, array_map($this->textoSeguroCsv(...), array_values($fila)), ';', escape: '');
            }

            fclose($salida);
        }, $this->nombreArchivo('csv', $alcance), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // Libro de Excel con encabezado de la empresa, filtros y sangría según el nivel
    public function excel(string $alcance = self::ALCANCE_TODAS): StreamedResponse
    {
        $filas = $this->filas($alcance);
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet()->setTitle('Plan de cuentas');
        $ultimaColumna = 'I';

        // Encabezado de la empresa
        $hoja->setCellValue('A1', config('empresa.nombre'));
        $hoja->setCellValue('A2', 'NIT: '.config('empresa.nit').'   ·   '.config('empresa.ciudad'));
        $hoja->setCellValue('A3', 'PLAN DE CUENTAS — '.mb_strtoupper(self::ALCANCES[$alcance]).' — generado el '.now()->format('d/m/Y H:i'));
        if ($alcance === self::ALCANCE_INACTIVAS) {
            $hoja->setCellValue('A4', self::NOTA_CONTEXTO);
            $hoja->getStyle('A4')->getFont()->setItalic(true)->getColor()->setRGB('6B7280');
        }
        $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $hoja->getStyle('A3')->getFont()->setBold(true);

        // Fila de títulos de columna
        $hoja->fromArray(self::COLUMNAS, null, 'A5');
        $hoja->getStyle("A5:{$ultimaColumna}5")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1D4ED8']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        // Datos: los textos se guardan como texto explícito (los códigos no pierden ceros y nada se vuelve fórmula)
        $columnasTexto = [
            'A' => 'codigo', 'B' => 'nombre', 'D' => 'tipo', 'E' => 'codigo_padre',
            'F' => 'nombre_padre', 'G' => 'acepta_movimiento', 'H' => 'estado', 'I' => 'descripcion',
        ];
        $fila = 6;
        foreach ($filas as $datos) {
            foreach ($columnasTexto as $columna => $clave) {
                $hoja->setCellValueExplicit("{$columna}{$fila}", $datos[$clave], DataType::TYPE_STRING);
            }
            $hoja->setCellValue("C{$fila}", $datos['nivel']);

            // Sangría por nivel y negrita en las cuentas principales
            $hoja->getStyle("B{$fila}")->getAlignment()->setIndent($datos['nivel'] - 1);
            if ($datos['nivel'] <= 2) {
                $hoja->getStyle("A{$fila}:{$ultimaColumna}{$fila}")->getFont()->setBold(true);
            }
            // Cuentas padre activas que solo dan contexto: cursiva y gris
            if ($datos['contexto']) {
                $hoja->getStyle("A{$fila}:{$ultimaColumna}{$fila}")->getFont()->setItalic(true)->getColor()->setRGB('6B7280');
            }
            $fila++;
        }

        // Bordes, anchos, filtros y títulos fijos al desplazarse
        $ultimaFila = $fila - 1;
        $hoja->getStyle("A5:{$ultimaColumna}{$ultimaFila}")->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('D1D5DB');
        foreach (['A' => 16, 'B' => 60, 'C' => 7, 'D' => 14, 'E' => 16, 'F' => 45, 'G' => 18, 'H' => 10, 'I' => 50] as $columna => $ancho) {
            $hoja->getColumnDimension($columna)->setWidth($ancho);
        }
        $hoja->setAutoFilter("A5:{$ultimaColumna}{$ultimaFila}");
        $hoja->freezePane('A6');

        return response()->streamDownload(
            fn () => (new Xlsx($libro))->save('php://output'),
            $this->nombreArchivo('xlsx', $alcance),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    // PDF horizontal tamaño carta con encabezado de la empresa y número de página
    public function pdf(string $alcance = self::ALCANCE_TODAS): Response
    {
        // DomPDF arma toda la tabla en memoria: ~150 MB para 459 cuentas, más que los 128 MB por defecto de PHP
        ini_set('memory_limit', '512M');

        $pdf = Pdf::loadView('pdf.plan-cuentas', [
            'filas' => $this->filas($alcance),
            'titulo' => self::ALCANCES[$alcance],
            'nota' => $alcance === self::ALCANCE_INACTIVAS ? self::NOTA_CONTEXTO : null,
            'empresa' => config('empresa'),
            'logo' => $this->logoBase64(),
            'fecha' => now()->format('d/m/Y H:i'),
        ])->setPaper('letter', 'landscape');

        // Se dibuja antes de descargar para poder escribir "Página X de Y" en cada hoja
        $pdf->render();
        $pdf->getDomPDF()->getCanvas()->page_text(700, 585, 'Página {PAGE_NUM} de {PAGE_COUNT}', null, 7, [0.4, 0.4, 0.4]);

        return $pdf->download($this->nombreArchivo('pdf', $alcance));
    }

    // Antepone ' a los textos que empiezan con = + - @ para que Excel no los ejecute como fórmula
    private function textoSeguroCsv(mixed $valor): mixed
    {
        return is_string($valor) && preg_match('/^[=+\-@\t\r]/', $valor) ? "'".$valor : $valor;
    }

    // Nombre del archivo descargado, con el alcance (salvo el plan completo) y la fecha del día
    private function nombreArchivo(string $extension, string $alcance): string
    {
        $sufijo = match ($alcance) {
            self::ALCANCE_ACTIVAS => '-activas',
            self::ALCANCE_INACTIVAS => '-desactivadas',
            default => '',
        };

        return 'plan-de-cuentas'.$sufijo.'-'.now()->format('Y-m-d').'.'.$extension;
    }

    // Logo incrustado en el PDF (DomPDF no necesita acceder a archivos externos)
    private function logoBase64(): ?string
    {
        $ruta = public_path(config('empresa.logo'));

        return is_file($ruta) ? 'data:image/png;base64,'.base64_encode(file_get_contents($ruta)) : null;
    }
}
