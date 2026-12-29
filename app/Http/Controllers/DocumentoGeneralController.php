<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\GuardaArchivos;
use App\Http\Controllers\Concerns\PaginaListados;
use App\Http\Requests\StoreDocumentoGeneralRequest;
use App\Http\Requests\UpdateDocumentoGeneralRequest;
use App\Models\DocumentoGeneral;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;

// Documentos generales (contratos, solicitudes, reglamentos...): cada usuario ve y administra los suyos
class DocumentoGeneralController extends Controller implements HasMiddleware
{
    use GuardaArchivos, PaginaListados;

    // Mensaje cuando el PDF ya no está en el disco
    public const ERROR_ARCHIVO_PERDIDO = 'No se encontró el archivo en el servidor: vuelva a subirlo desde «Editar».';

    // Permisos de Spatie requeridos por cada acción (todas necesitan también «ver»)
    public static function middleware(): array
    {
        return [
            new Middleware('permission:documentos_generales.ver'),
            new Middleware('permission:documentos_generales.subir', only: ['create', 'store']),
            new Middleware('permission:documentos_generales.editar', only: ['edit', 'update']),
            new Middleware('permission:documentos_generales.eliminar', only: ['destroy']),
            new Middleware('permission:documentos_generales.descargar', only: ['descargar']),
        ];
    }

    // Listado con búsqueda en todos los datos, filtros por tipo y fecha del documento, y paginación
    public function index(Request $cf3j_peticion): Response
    {
        $cf3j_usuario = $cf3j_peticion->user();
        $cf3j_filtros = [
            'buscar' => $this->textoFiltro($cf3j_peticion, 'buscar'),
            'tipo' => $this->textoFiltro($cf3j_peticion, 'tipo'),
            'desde' => $this->fechaFiltro($cf3j_peticion, 'desde'),
            'hasta' => $this->fechaFiltro($cf3j_peticion, 'hasta'),
            'por_pagina' => $this->porPaginaElegido($cf3j_peticion),
        ];

        $cf3j_documentos = DocumentoGeneral::query()
            ->visiblesPara($cf3j_usuario)
            ->when($cf3j_filtros['buscar'] !== '', fn ($cf3j_consulta) => $cf3j_consulta->buscar($cf3j_filtros['buscar']))
            ->when(array_key_exists($cf3j_filtros['tipo'], DocumentoGeneral::TIPOS), fn ($cf3j_consulta) => $cf3j_consulta->where('tipo', $cf3j_filtros['tipo']))
            ->when($cf3j_filtros['desde'], fn ($cf3j_consulta, $cf3j_desde) => $cf3j_consulta->where('fecha_documento', '>=', $cf3j_desde))
            ->when($cf3j_filtros['hasta'], fn ($cf3j_consulta, $cf3j_hasta) => $cf3j_consulta->where('fecha_documento', '<=', $cf3j_hasta.' 23:59:59'))
            ->with('usuario.personal')
            ->orderByDesc('id')
            ->paginate($this->porPagina($cf3j_peticion))
            ->withQueryString()
            ->through(fn (DocumentoGeneral $cf3j_documento) => $this->resumen($cf3j_documento, $cf3j_usuario));

        return Inertia::render('documentos_generales/Index', [
            'documentos' => $cf3j_documentos,
            'filtros' => $cf3j_filtros,
            'tipos' => DocumentoGeneral::TIPOS,
            'veTodos' => $cf3j_usuario->can('documentos_generales.ver_todos'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('documentos_generales/Create', $this->catalogos());
    }

    // Guarda el PDF y registra el documento a nombre del usuario
    public function store(StoreDocumentoGeneralRequest $cf3j_peticion): RedirectResponse
    {
        $cf3j_ruta = $this->guardarArchivo($cf3j_peticion->file('archivo'), $cf3j_peticion->validated('tipo'));

        try {
            $cf3j_documento = DocumentoGeneral::create([
                ...Arr::except($cf3j_peticion->validated(), 'archivo'),
                'usuario_id' => $cf3j_peticion->user()->id,
                'ruta_archivo' => $cf3j_ruta,
                'subido_en' => now(),
            ]);
        } catch (\Throwable $cf3j_error) {
            Storage::disk(DocumentoGeneral::DISCO)->delete($cf3j_ruta);

            throw $cf3j_error;
        }

        Inertia::flash('success', "Documento «{$cf3j_documento->titulo}» subido.");

        return to_route('documentos_generales.show', $cf3j_documento);
    }

    // Ficha del documento con todos sus datos
    public function show(Request $cf3j_peticion, DocumentoGeneral $documento): Response
    {
        $this->verificarAcceso($cf3j_peticion, $documento);

        return Inertia::render('documentos_generales/Show', [
            'documento' => [
                ...$this->resumen($documento, $cf3j_peticion->user()),
                'descripcion' => $documento->descripcion,
                'datos_adicionales' => $documento->datos_adicionales ?? [],
                'subido_en' => $documento->subido_en->format('d/m/Y H:i'),
            ],
            'tipos' => DocumentoGeneral::TIPOS,
        ]);
    }

    public function edit(Request $cf3j_peticion, DocumentoGeneral $documento): Response
    {
        $this->verificarAcceso($cf3j_peticion, $documento, true);

        return Inertia::render('documentos_generales/Edit', [
            'documento' => [
                ...$documento->only(['id', 'tipo', 'titulo', 'numero', 'relacionado', 'descripcion']),
                'fecha_documento' => $documento->fecha_documento?->format('Y-m-d'),
                'datos_adicionales' => $documento->datos_adicionales ?? [],
            ],
            ...$this->catalogos(),
        ]);
    }

    // Actualiza los datos y, si se envía otro PDF, reemplaza el actual; quién lo subió no cambia
    public function update(UpdateDocumentoGeneralRequest $cf3j_peticion, DocumentoGeneral $documento): RedirectResponse
    {
        $cf3j_datos = Arr::except($cf3j_peticion->validated(), 'archivo');
        $cf3j_archivo = $cf3j_peticion->file('archivo');
        $cf3j_ruta = $cf3j_archivo ? $this->guardarArchivo($cf3j_archivo, $cf3j_datos['tipo']) : null;

        try {
            $cf3j_anterior = DB::transaction(function () use ($documento, $cf3j_datos, $cf3j_ruta) {
                $cf3j_documento = DocumentoGeneral::query()->lockForUpdate()->findOrFail($documento->id);
                $cf3j_rutaAnterior = $cf3j_documento->ruta_archivo;
                $cf3j_documento->update([...$cf3j_datos, 'ruta_archivo' => $cf3j_ruta ?? $cf3j_rutaAnterior]);

                return $cf3j_rutaAnterior;
            });
        } catch (\Throwable $cf3j_error) {
            if ($cf3j_ruta) {
                Storage::disk(DocumentoGeneral::DISCO)->delete($cf3j_ruta);
            }

            throw $cf3j_error;
        }

        // El PDF anterior se borra solo cuando la base de datos ya apunta al nuevo
        if ($cf3j_ruta) {
            Storage::disk(DocumentoGeneral::DISCO)->delete($cf3j_anterior);
        }

        Inertia::flash('success', "Documento «{$cf3j_datos['titulo']}» actualizado.");

        return to_route('documentos_generales.show', $documento);
    }

    // Elimina el documento y su PDF, sin recuperación
    public function destroy(Request $cf3j_peticion, DocumentoGeneral $documento): RedirectResponse
    {
        $this->verificarAcceso($cf3j_peticion, $documento, true);

        // Se bloquea antes de leer la ruta, por si otro usuario está cambiando el PDF
        $cf3j_ruta = DB::transaction(function () use ($documento) {
            $cf3j_documento = DocumentoGeneral::query()->lockForUpdate()->findOrFail($documento->id);
            $cf3j_documento->delete();

            return $cf3j_documento->ruta_archivo;
        });
        Storage::disk(DocumentoGeneral::DISCO)->delete($cf3j_ruta);

        Inertia::flash('success', "Documento «{$documento->titulo}» eliminado.");

        return to_route('documentos_generales.index');
    }

    // Muestra el PDF en el navegador
    public function ver(Request $cf3j_peticion, DocumentoGeneral $documento): RespuestaHttp
    {
        return $this->responder($cf3j_peticion, $documento, 'inline');
    }

    // Descarga el PDF
    public function descargar(Request $cf3j_peticion, DocumentoGeneral $documento): RespuestaHttp
    {
        return $this->responder($cf3j_peticion, $documento, 'attachment');
    }

    // Respuesta con el PDF (inline o attachment) o regreso a la ficha si el archivo se perdió
    private function responder(Request $cf3j_peticion, DocumentoGeneral $cf3j_documento, string $cf3j_disposicion): RespuestaHttp
    {
        $this->verificarAcceso($cf3j_peticion, $cf3j_documento);

        if (! Storage::disk(DocumentoGeneral::DISCO)->exists($cf3j_documento->ruta_archivo)) {
            Inertia::flash('error', self::ERROR_ARCHIVO_PERDIDO);

            return to_route('documentos_generales.show', $cf3j_documento);
        }

        // Ej.: contrato-cf3j-015-2025.pdf
        $cf3j_nombre = Str::slug($cf3j_documento->nombreTipo().' '.str_replace(['/', '.'], '-', $cf3j_documento->numero ?? $cf3j_documento->titulo)).'.pdf';

        return Storage::disk(DocumentoGeneral::DISCO)->response($cf3j_documento->ruta_archivo, $cf3j_nombre, [
            'Content-Type' => 'application/pdf',
        ], $cf3j_disposicion);
    }

    // Un documento ajeno responde 404 si no se puede ver y 403 si solo se puede ver
    private function verificarAcceso(Request $cf3j_peticion, DocumentoGeneral $cf3j_documento, bool $cf3j_administrar = false): void
    {
        abort_unless($cf3j_documento->puedeVerlo($cf3j_peticion->user()), 404);
        abort_if($cf3j_administrar && ! $cf3j_documento->puedeAdministrarlo($cf3j_peticion->user()), 403);
    }

    // Datos del documento para el listado y la ficha; "administrable" muestra los botones Editar y Eliminar
    private function resumen(DocumentoGeneral $cf3j_documento, Usuario $cf3j_usuario): array
    {
        return [
            ...$cf3j_documento->only(['id', 'tipo', 'titulo', 'numero', 'relacionado']),
            'fecha_documento' => $cf3j_documento->fecha_documento?->format('d/m/Y'),
            'subido_por' => $cf3j_documento->usuario->personal->nombre_completo,
            'administrable' => $cf3j_documento->puedeAdministrarlo($cf3j_usuario),
        ];
    }

    // Fecha AAAA-MM-DD de la dirección; vacía si no es válida
    private function fechaFiltro(Request $cf3j_peticion, string $cf3j_clave): string
    {
        $cf3j_texto = $this->textoFiltro($cf3j_peticion, $cf3j_clave);

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $cf3j_texto, $cf3j_partes) && checkdate((int) $cf3j_partes[2], (int) $cf3j_partes[3], (int) $cf3j_partes[1])
            ? $cf3j_texto
            : '';
    }

    // Listas y límites del formulario
    private function catalogos(): array
    {
        return [
            'tipos' => DocumentoGeneral::TIPOS,
            'maxDatos' => DocumentoGeneral::MAX_DATOS,
            'maxMb' => DocumentoGeneral::MAX_KB / 1024,
        ];
    }

    // Guarda el PDF en documentos_generales/{año}/{tipo}-{aleatorio}.pdf y devuelve su ruta
    private function guardarArchivo(UploadedFile $cf3j_archivo, string $cf3j_tipo): string
    {
        $cf3j_nombre = Str::slug($cf3j_tipo).'-'.Str::lower(Str::random(10)).'.pdf';

        return $this->guardarEnDisco($cf3j_archivo, DocumentoGeneral::CARPETA.'/'.now()->year, $cf3j_nombre, DocumentoGeneral::DISCO);
    }
}
