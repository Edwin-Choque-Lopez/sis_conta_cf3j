<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubirEscaneadoRequest;
use App\Models\Comprobante;
use App\Models\ComprobanteEscaneado;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;

// Comprobante escaneado y firmado (tabla comprobantes_escaneados): subir, ver y reemplazar; uno por comprobante, vigente o anulado
class EscaneadoController extends Controller implements HasMiddleware
{
    // Mensajes de error
    public const ERROR_YA_TIENE = 'El comprobante ya tiene su escaneado: use «Reemplazar escaneado» para cambiarlo.';

    public const ERROR_SIN_ESCANEADO = 'El comprobante todavía no tiene escaneado.';

    public const ERROR_ARCHIVO_PERDIDO = 'No se encontró el archivo del escaneado en el servidor: vuelva a subirlo con «Reemplazar escaneado».';

    // Permisos de Spatie requeridos por cada acción
    public static function middleware(): array
    {
        return [
            new Middleware('permission:comprobantes_escaneados.subir', only: ['subir']),
            new Middleware('permission:comprobantes_escaneados.reemplazar', only: ['reemplazar']),
            new Middleware('permission:comprobantes_escaneados.ver', only: ['ver']),
        ];
    }

    // Sube el primer escaneado del comprobante
    public function subir(SubirEscaneadoRequest $cf3j_peticion, Comprobante $comprobante): RedirectResponse
    {
        if ($cf3j_bloqueo = $this->bloqueo($comprobante)) {
            return $cf3j_bloqueo;
        }

        if ($comprobante->escaneado()->exists()) {
            Inertia::flash('error', self::ERROR_YA_TIENE);

            return back();
        }

        $cf3j_ruta = $this->guardarArchivo($cf3j_peticion->file('archivo'), $comprobante);

        // Si otra persona lo subió a la vez, el índice único lo impide: se borra el archivo que sobra
        try {
            ComprobanteEscaneado::create(['comprobante_id' => $comprobante->id, 'usuario_id' => $cf3j_peticion->user()->id, 'ruta_archivo' => $cf3j_ruta]);
        } catch (UniqueConstraintViolationException) {
            Storage::disk(ComprobanteEscaneado::DISCO)->delete($cf3j_ruta);
            Inertia::flash('error', self::ERROR_YA_TIENE);

            return back();
        }

        Inertia::flash('success', 'Escaneado de '.mb_strtolower($comprobante->titulo()).' subido.');

        return back();
    }

    // Reemplaza el escaneado por otro PDF; el anterior se borra del servidor
    public function reemplazar(SubirEscaneadoRequest $cf3j_peticion, Comprobante $comprobante): RedirectResponse
    {
        if ($cf3j_bloqueo = $this->bloqueo($comprobante)) {
            return $cf3j_bloqueo;
        }

        if (! $comprobante->escaneado()->exists()) {
            Inertia::flash('error', self::ERROR_SIN_ESCANEADO);

            return back();
        }

        $cf3j_ruta = $this->guardarArchivo($cf3j_peticion->file('archivo'), $comprobante);

        try {
            $cf3j_anterior = DB::transaction(function () use ($comprobante, $cf3j_ruta, $cf3j_peticion) {
                $cf3j_archivo = ComprobanteEscaneado::query()->where('comprobante_id', $comprobante->id)->lockForUpdate()->firstOrFail();
                $cf3j_rutaAnterior = $cf3j_archivo->ruta_archivo;
                $cf3j_archivo->update(['ruta_archivo' => $cf3j_ruta, 'usuario_id' => $cf3j_peticion->user()->id]);

                return $cf3j_rutaAnterior;
            });
        } catch (\Throwable $cf3j_error) {
            Storage::disk(ComprobanteEscaneado::DISCO)->delete($cf3j_ruta);

            throw $cf3j_error;
        }

        // El archivo anterior se borra solo cuando la base de datos ya apunta al nuevo
        Storage::disk(ComprobanteEscaneado::DISCO)->delete($cf3j_anterior);

        Inertia::flash('success', 'Escaneado de '.mb_strtolower($comprobante->titulo()).' reemplazado.');

        return back();
    }

    // Muestra el PDF escaneado en el navegador
    public function ver(Comprobante $comprobante): RespuestaHttp
    {
        if ($cf3j_bloqueo = $this->bloqueo($comprobante)) {
            return $cf3j_bloqueo;
        }

        $cf3j_archivo = $comprobante->escaneado;

        if (! $cf3j_archivo || ! Storage::disk(ComprobanteEscaneado::DISCO)->exists($cf3j_archivo->ruta_archivo)) {
            Inertia::flash('error', $cf3j_archivo ? self::ERROR_ARCHIVO_PERDIDO : self::ERROR_SIN_ESCANEADO);

            return to_route('comprobantes.show', $comprobante);
        }

        return Storage::disk(ComprobanteEscaneado::DISCO)->response($cf3j_archivo->ruta_archivo, 'escaneado-'.$comprobante->numeroFormateado().'.pdf', [
            'Content-Type' => 'application/pdf',
        ], 'inline');
    }

    // Guarda el PDF en comprobantes/{gestión}/{Nro. Doc.}-{aleatorio}.pdf y devuelve su ruta
    private function guardarArchivo(UploadedFile $cf3j_archivo, Comprobante $cf3j_comprobante): string
    {
        $cf3j_nombre = $cf3j_comprobante->numeroFormateado().'-'.Str::lower(Str::random(10)).'.pdf';

        return $cf3j_archivo->storeAs(ComprobanteEscaneado::CARPETA.'/'.$cf3j_comprobante->gestion, $cf3j_nombre, ComprobanteEscaneado::DISCO);
    }

    // Los comprobantes de otra gestión no se consultan desde el sistema
    private function bloqueo(Comprobante $cf3j_comprobante): ?RedirectResponse
    {
        if ($cf3j_comprobante->esDeGestionActual()) {
            return null;
        }

        Inertia::flash('error', ComprobanteController::ERROR_OTRA_GESTION);

        return to_route('comprobantes.index');
    }
}
