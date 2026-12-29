<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\GuardaArchivos;
use App\Http\Requests\SubirDocumentoIdentidadRequest;
use App\Models\DocumentoIdentidad;
use App\Models\Entidad;
use App\Support\Auditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;

// Documentos de identidad escaneados de una entidad (CI o NIT): subir varios, ver, descargar y reemplazar; no se eliminan
class DocumentoIdentidadController extends Controller implements HasMiddleware
{
    use GuardaArchivos;

    // Mensaje cuando el PDF ya no está en el disco
    public const ERROR_ARCHIVO_PERDIDO = 'No se encontró el archivo en el servidor: vuelva a subirlo con «Reemplazar».';

    // Permisos de Spatie requeridos por cada acción
    public static function middleware(): array
    {
        return [
            new Middleware('permission:documentos_identidad.subir', only: ['subir']),
            new Middleware('permission:documentos_identidad.reemplazar', only: ['reemplazar']),
            new Middleware('permission:documentos_identidad.ver', only: ['ver']),
            new Middleware('permission:documentos_identidad.descargar', only: ['descargar']),
        ];
    }

    // Agrega un documento de identidad a la entidad
    public function subir(SubirDocumentoIdentidadRequest $cf3j_peticion, Entidad $entidad): RedirectResponse
    {
        $cf3j_tipo = $cf3j_peticion->validated('tipo');
        $cf3j_ruta = $this->guardarArchivo($cf3j_peticion->file('archivo'), $entidad, $cf3j_tipo);

        try {
            Auditoria::crear(fn () => $entidad->documentosIdentidad()->create([
                'usuario_id' => $cf3j_peticion->user()->id, 'tipo' => $cf3j_tipo, 'ruta_archivo' => $cf3j_ruta,
            ]), 'SUBIR');
        } catch (\Throwable $cf3j_error) {
            Storage::disk(DocumentoIdentidad::DISCO)->delete($cf3j_ruta);

            throw $cf3j_error;
        }

        Inertia::flash('success', "{$cf3j_tipo} de {$entidad->razon_social} subido.");

        return back();
    }

    // Cambia el PDF de un documento; el anterior se borra del servidor
    public function reemplazar(SubirDocumentoIdentidadRequest $cf3j_peticion, Entidad $entidad, DocumentoIdentidad $documento): RedirectResponse
    {
        $this->verificarPertenencia($entidad, $documento);

        $cf3j_ruta = $this->guardarArchivo($cf3j_peticion->file('archivo'), $entidad, $documento->tipo);

        try {
            $cf3j_anterior = DB::transaction(function () use ($documento, $cf3j_ruta, $cf3j_peticion) {
                $cf3j_documento = DocumentoIdentidad::query()->lockForUpdate()->findOrFail($documento->id);
                $cf3j_rutaAnterior = $cf3j_documento->ruta_archivo;
                $cf3j_fotoAntes = Auditoria::foto($cf3j_documento);
                $cf3j_documento->update(['ruta_archivo' => $cf3j_ruta, 'usuario_id' => $cf3j_peticion->user()->id]);
                Auditoria::registrar('REEMPLAZAR', $cf3j_documento, $cf3j_fotoAntes, Auditoria::foto($cf3j_documento));

                return $cf3j_rutaAnterior;
            });
        } catch (\Throwable $cf3j_error) {
            Storage::disk(DocumentoIdentidad::DISCO)->delete($cf3j_ruta);

            throw $cf3j_error;
        }

        // El archivo anterior se borra solo cuando la base de datos ya apunta al nuevo
        Storage::disk(DocumentoIdentidad::DISCO)->delete($cf3j_anterior);

        Inertia::flash('success', "{$documento->tipo} de {$entidad->razon_social} reemplazado.");

        return back();
    }

    // Muestra el PDF en el navegador
    public function ver(Entidad $entidad, DocumentoIdentidad $documento): RespuestaHttp
    {
        return $this->responder($entidad, $documento, 'inline');
    }

    // Descarga el PDF
    public function descargar(Entidad $entidad, DocumentoIdentidad $documento): RespuestaHttp
    {
        return $this->responder($entidad, $documento, 'attachment');
    }

    // Respuesta con el PDF (inline o attachment) o regreso a la ficha si el archivo se perdió
    private function responder(Entidad $cf3j_entidad, DocumentoIdentidad $cf3j_documento, string $cf3j_disposicion): RespuestaHttp
    {
        $this->verificarPertenencia($cf3j_entidad, $cf3j_documento);

        if (! Storage::disk(DocumentoIdentidad::DISCO)->exists($cf3j_documento->ruta_archivo)) {
            Inertia::flash('error', self::ERROR_ARCHIVO_PERDIDO);

            return to_route('entidades.show', $cf3j_entidad);
        }

        $cf3j_nombre = Str::lower($cf3j_documento->tipo).'-'.$cf3j_entidad->nit_ci.'.pdf';

        return Storage::disk(DocumentoIdentidad::DISCO)->response($cf3j_documento->ruta_archivo, $cf3j_nombre, [
            'Content-Type' => 'application/pdf',
        ], $cf3j_disposicion);
    }

    // El documento debe ser de la entidad de la ruta
    private function verificarPertenencia(Entidad $cf3j_entidad, DocumentoIdentidad $cf3j_documento): void
    {
        abort_unless($cf3j_documento->entidad_id === $cf3j_entidad->id, 404);
    }

    // Guarda el PDF en entidades/{id}/{tipo}-{aleatorio}.pdf y devuelve su ruta
    private function guardarArchivo(UploadedFile $cf3j_archivo, Entidad $cf3j_entidad, string $cf3j_tipo): string
    {
        $cf3j_nombre = Str::lower($cf3j_tipo).'-'.Str::lower(Str::random(10)).'.pdf';

        return $this->guardarEnDisco($cf3j_archivo, DocumentoIdentidad::CARPETA.'/'.$cf3j_entidad->id, $cf3j_nombre, DocumentoIdentidad::DISCO);
    }
}
