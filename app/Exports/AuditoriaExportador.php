<?php

namespace App\Exports;

use App\Exports\Concerns\FormatoReporte;
use App\Models\AuditoriaRegistro;
use App\Models\Usuario;
use App\Support\Auditoria;
use Barryvdh\DomPDF\Facade\Pdf;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Exporta la auditoría filtrada a Excel (una fila por campo que cambió, para filtrar) y a PDF (agrupada por acción, para imprimir)
class AuditoriaExportador
{
    use FormatoReporte;

    // Orientación del PDF
    public const ORIENTACION = 'landscape';

    // Columnas del Excel => ancho
    public const COLUMNAS = [
        'Fecha y hora' => 18, 'Usuario' => 28, 'IP' => 15, 'Acción' => 14, 'Módulo' => 22, 'Referencia' => 28,
        'Motivo' => 32, 'Campo' => 22, 'Antes' => 45, 'Después' => 45,
    ];

    // Fila de los títulos de columna en el Excel
    public const FILA_TITULOS = 5;

    // Acciones y filas (campos y líneas) que admite cada formato: medido, unos 40 s y 500 MB en el PDF; con más se agota la memoria
    public const MAX_REGISTROS = ['pdf' => 500, 'xlsx' => 3000];

    public const MAX_FILAS = ['pdf' => 7500, 'xlsx' => 45000];

    // Letras por celda del PDF: un texto más largo sigue en otra fila, porque DomPDF no parte una fila entre dos hojas
    private const MAX_LETRAS_CELDA = 900;

    public function __construct(private readonly array $filtros) {}

    // Aviso si hay demasiadas acciones o cambios para el formato; null si caben
    public function error(string $cf3j_formato): ?string
    {
        $cf3j_cantidad = $this->consulta()->count();
        $cf3j_filas = 0;

        if ($cf3j_cantidad <= self::MAX_REGISTROS[$cf3j_formato]) {
            foreach ($this->acciones() as $cf3j_accion) {
                $cf3j_filas += count($cf3j_accion['filas']);
            }

            if ($cf3j_filas <= self::MAX_FILAS[$cf3j_formato]) {
                return null;
            }
        }

        return 'Hay demasiados cambios para un solo archivo ('.number_format($cf3j_cantidad).' acciones): elija fechas más cercanas u otro filtro'
            .($cf3j_formato === 'pdf' ? ', o use el Excel.' : '.');
    }

    // Libro de Excel: los textos van como texto explícito, así ninguno se vuelve fórmula
    public function excel(): StreamedResponse
    {
        $this->prepararPdfLargo();

        $cf3j_libro = new Spreadsheet;
        $cf3j_hoja = $cf3j_libro->getActiveSheet()->setTitle('Auditoría');
        $this->encabezadoExcel($cf3j_hoja, 'AUDITORÍA — '.$this->descripcion());
        $this->titulosExcel($cf3j_hoja, array_keys(self::COLUMNAS), self::FILA_TITULOS, 'J');

        $cf3j_primeraFila = self::FILA_TITULOS + 1;
        $cf3j_fila = $cf3j_primeraFila;

        foreach ($this->acciones() as $cf3j_accion) {
            foreach ($cf3j_accion['filas'] as $cf3j_cambio) {
                $cf3j_hoja->setCellValue("A{$cf3j_fila}", Date::PHPToExcel($cf3j_accion['fecha_hora']));

                foreach ([
                    $cf3j_accion['usuario'], $cf3j_accion['ip'], $cf3j_accion['accion'], $cf3j_accion['tabla'],
                    $cf3j_accion['referencia'], $cf3j_accion['motivo'], ...$cf3j_cambio,
                ] as $cf3j_indice => $cf3j_texto) {
                    $cf3j_hoja->setCellValueExplicit([$cf3j_indice + 2, $cf3j_fila], (string) $cf3j_texto, DataType::TYPE_STRING);
                }
                $cf3j_fila++;
            }
        }

        $cf3j_ultimaFila = max($cf3j_fila - 1, $cf3j_primeraFila);
        $cf3j_hoja->getStyle("A{$cf3j_primeraFila}:A{$cf3j_ultimaFila}")->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm');
        $cf3j_hoja->getStyle("A{$cf3j_primeraFila}:J{$cf3j_ultimaFila}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $cf3j_hoja->getStyle("F{$cf3j_primeraFila}:J{$cf3j_ultimaFila}")->getAlignment()->setWrapText(true);
        foreach (array_values(self::COLUMNAS) as $cf3j_indice => $cf3j_ancho) {
            $cf3j_hoja->getColumnDimensionByColumn($cf3j_indice + 1)->setWidth($cf3j_ancho);
        }
        $cf3j_hoja->setAutoFilter('A'.self::FILA_TITULOS.":J{$cf3j_ultimaFila}");
        $cf3j_hoja->freezePane("A{$cf3j_primeraFila}");
        $this->impresionExcel($cf3j_hoja, PageSetup::ORIENTATION_LANDSCAPE, self::FILA_TITULOS);

        return $this->descargarExcel($cf3j_libro, $this->nombreArchivo('xlsx'));
    }

    // PDF horizontal tamaño carta: cada acción con sus cambios en su propia tabla
    public function pdf(): Response
    {
        $this->prepararPdfLargo();

        $cf3j_acciones = [];
        foreach ($this->acciones() as $cf3j_accion) {
            $cf3j_acciones[] = [...$cf3j_accion, 'filas' => array_merge(...array_map($this->partirFila(...), $cf3j_accion['filas']))];
        }

        $cf3j_pdf = Pdf::loadView('pdf.auditoria', [
            'cf3j_acciones' => $cf3j_acciones,
            'cf3j_empresa' => config('empresa'),
            'cf3j_logo' => $this->logoBase64(),
            'cf3j_tituloReporte' => 'AUDITORÍA',
            'cf3j_subtitulo' => $this->descripcion(),
            'cf3j_fecha' => now()->format('d/m/Y H:i'),
            'cf3j_detalle' => count($cf3j_acciones) === 1 ? '1 acción' : count($cf3j_acciones).' acciones',
        ])->setPaper(self::PAPEL, self::ORIENTACION);

        $this->numerarPaginas($cf3j_pdf, self::ORIENTACION);
        gc_enable();

        return $cf3j_pdf->download($this->nombreArchivo('pdf'));
    }

    // Registros que cumplen los filtros
    private function consulta(): Builder
    {
        return AuditoriaRegistro::query()->filtrar($this->filtros);
    }

    // Acciones del más reciente al más antiguo, leídas por partes para no cargar todo a la vez
    private function acciones(): Generator
    {
        foreach ($this->consulta()->with(['usuario.personal', 'detalles'])->lazyByIdDesc(500) as $cf3j_registro) {
            yield [
                'fecha_hora' => $cf3j_registro->fecha_hora,
                'usuario' => $cf3j_registro->nombreUsuario(),
                'ip' => $cf3j_registro->ip_address,
                'accion' => Auditoria::ACCIONES[$cf3j_registro->accion] ?? $cf3j_registro->accion,
                'tabla' => Auditoria::TABLAS[$cf3j_registro->tabla_afectada] ?? $cf3j_registro->tabla_afectada,
                'referencia' => $cf3j_registro->referencia,
                'titulo' => $cf3j_registro->titulo(),
                'motivo' => $cf3j_registro->motivo,
                'filas' => $cf3j_registro->detalles->flatMap->filas()->all(),
            ];
        }
    }

    // Divide en varias una fila con textos muy largos
    private function partirFila(array $cf3j_fila): array
    {
        [$cf3j_campo, $cf3j_antes, $cf3j_despues] = $cf3j_fila;
        $cf3j_partesAntes = mb_str_split($cf3j_antes, self::MAX_LETRAS_CELDA);
        $cf3j_partesDespues = mb_str_split($cf3j_despues, self::MAX_LETRAS_CELDA);
        $cf3j_filas = [];

        for ($cf3j_indice = 0; $cf3j_indice < max(1, count($cf3j_partesAntes), count($cf3j_partesDespues)); $cf3j_indice++) {
            $cf3j_filas[] = [$cf3j_indice === 0 ? $cf3j_campo : '', $cf3j_partesAntes[$cf3j_indice] ?? '', $cf3j_partesDespues[$cf3j_indice] ?? ''];
        }

        return $cf3j_filas;
    }

    // Filtros en palabras: "Comprobantes · Del 01/12/2026 al 29/12/2026 · Usuario: ANA PEREZ"
    private function descripcion(): string
    {
        $cf3j_fecha = fn (string $cf3j_clave) => $this->filtros[$cf3j_clave] === '' ? null : Carbon::parse($this->filtros[$cf3j_clave])->format('d/m/Y');
        [$cf3j_desde, $cf3j_hasta] = [$cf3j_fecha('desde'), $cf3j_fecha('hasta')];

        return implode(' · ', array_filter([
            Auditoria::MODULOS[$this->filtros['modulo']]['etiqueta'] ?? 'Todos los módulos',
            trim(($cf3j_desde ? "Desde el {$cf3j_desde}" : '').($cf3j_hasta ? ($cf3j_desde ? ' hasta el ' : 'Hasta el ').$cf3j_hasta : '')),
            $this->filtros['usuario'] === '' ? null : 'Usuario: '.$this->nombreUsuario($this->filtros['usuario']),
            $this->filtros['accion'] === '' ? null : 'Acción: '.Auditoria::ACCIONES[$this->filtros['accion']],
            $this->filtros['buscar'] === '' ? null : "Búsqueda: {$this->filtros['buscar']}",
        ]));
    }

    // Nombre del usuario del filtro
    private function nombreUsuario(string $cf3j_valor): string
    {
        if ($cf3j_valor === AuditoriaRegistro::FILTRO_SISTEMA) {
            return 'Sistema';
        }

        $cf3j_usuario = Usuario::query()->with('personal')->find($cf3j_valor);

        return $cf3j_usuario?->personal?->nombre_completo ?? $cf3j_usuario?->email ?? 'desconocido';
    }

    // auditoria-comprobantes-20261229.pdf
    private function nombreArchivo(string $cf3j_extension): string
    {
        return 'auditoria-'.str_replace('_', '-', $this->filtros['modulo']).'-'.now()->format('Ymd').".{$cf3j_extension}";
    }
}
