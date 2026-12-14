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

// Exporta el plan de cuentas completo a CSV, Excel (xlsx) y PDF
class PlanCuentasExportador
{
    // Encabezados de las columnas (mismo orden que cada fila de filas())
    public const COLUMNAS = [
        'Código', 'Nombre de la cuenta', 'Nivel', 'Tipo', 'Código padre',
        'Cuenta padre', 'Acepta movimiento', 'Estado', 'Descripción de uso',
    ];

    // Todas las cuentas ordenadas por código, con su tipo (cuenta de nivel 1) y su padre
    public function filas(): Collection
    {
        $cuentas = Cuenta::query()->orderBy('codigo_cuenta')->get();
        $porId = $cuentas->keyBy('id');
        $raices = [];

        return $cuentas->map(function (Cuenta $cuenta) use ($porId, &$raices) {
            // El padre siempre aparece antes que la hija, así que su raíz ya está calculada
            $padre = $porId->get($cuenta->cuenta_padre_id);
            $raices[$cuenta->id] = $padre ? $raices[$padre->id] : $cuenta;

            return [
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
        });
    }

    // CSV separado por ";" y con BOM UTF-8 para que Excel en español lo abra con tildes y columnas
    public function csv(): StreamedResponse
    {
        $filas = $this->filas();

        return response()->streamDownload(function () use ($filas) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, self::COLUMNAS, ';', escape: '');

            foreach ($filas as $fila) {
                fputcsv($salida, array_map($this->textoSeguroCsv(...), array_values($fila)), ';', escape: '');
            }

            fclose($salida);
        }, $this->nombreArchivo('csv'), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // Libro de Excel con encabezado de la empresa, filtros y sangría según el nivel
    public function excel(): StreamedResponse
    {
        $filas = $this->filas();
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet()->setTitle('Plan de cuentas');
        $ultimaColumna = 'I';

        // Encabezado de la empresa
        $hoja->setCellValue('A1', config('empresa.nombre'));
        $hoja->setCellValue('A2', 'NIT: '.config('empresa.nit').'   ·   '.config('empresa.ciudad'));
        $hoja->setCellValue('A3', 'PLAN DE CUENTAS — generado el '.now()->format('d/m/Y H:i'));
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
            $this->nombreArchivo('xlsx'),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    // PDF horizontal tamaño carta con encabezado de la empresa y número de página
    public function pdf(): Response
    {
        // DomPDF arma toda la tabla en memoria: ~150 MB para 459 cuentas, más que los 128 MB por defecto de PHP
        ini_set('memory_limit', '512M');

        $pdf = Pdf::loadView('pdf.plan-cuentas', [
            'filas' => $this->filas(),
            'empresa' => config('empresa'),
            'logo' => $this->logoBase64(),
            'fecha' => now()->format('d/m/Y H:i'),
        ])->setPaper('letter', 'landscape');

        // Se dibuja antes de descargar para poder escribir "Página X de Y" en cada hoja
        $pdf->render();
        $pdf->getDomPDF()->getCanvas()->page_text(700, 585, 'Página {PAGE_NUM} de {PAGE_COUNT}', null, 7, [0.4, 0.4, 0.4]);

        return $pdf->download($this->nombreArchivo('pdf'));
    }

    // Antepone ' a los textos que empiezan con = + - @ para que Excel no los ejecute como fórmula
    private function textoSeguroCsv(mixed $valor): mixed
    {
        return is_string($valor) && preg_match('/^[=+\-@\t\r]/', $valor) ? "'".$valor : $valor;
    }

    // Nombre del archivo descargado, con la fecha del día
    private function nombreArchivo(string $extension): string
    {
        return 'plan-de-cuentas-'.now()->format('Y-m-d').'.'.$extension;
    }

    // Logo incrustado en el PDF (DomPDF no necesita acceder a archivos externos)
    private function logoBase64(): ?string
    {
        $ruta = public_path(config('empresa.logo'));

        return is_file($ruta) ? 'data:image/png;base64,'.base64_encode(file_get_contents($ruta)) : null;
    }
}
