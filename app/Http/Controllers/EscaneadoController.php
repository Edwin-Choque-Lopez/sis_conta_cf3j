<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\GuardaArchivos;
use App\Http\Requests\SubirEscaneadoRequest;
use App\Models\Comprobante;
use App\Models\ComprobanteEscaneado;
use App\Models\ComprobanteEscaneadoHistorial;
use App\Models\Gestion;
use App\Support\Seguimiento;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;

// Comprobante escaneado y firmado (tabla comprobantes_escaneados): subir, ver y reemplazar; uno por comprobante, vigente o anulado; en una gestión cerrada solo se ve
class EscaneadoController extends Controller implements HasMiddleware
{
    use GuardaArchivos;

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
            new Middleware('permission:comprobantes_escaneados.ver_historial', only: ['verHistorial']),
        ];
    }

    // Sube el primer escaneado del comprobante
    public function subir(SubirEscaneadoRequest $cf3j_peticion, Comprobante $comprobante): RedirectResponse
    {
        if ($cf3j_bloqueo = $this->bloqueo($comprobante, cf3j_modificar: true)) {
            return $cf3j_bloqueo;
        }

        if ($comprobante->escaneado()->exists()) {
            Inertia::flash('error', self::ERROR_YA_TIENE);

            return back();
        }

        $cf3j_ruta = $this->guardarArchivo($cf3j_peticion->file('archivo'), $comprobante);

        // Con la gestión bloqueada se revisa otra vez que siga abierta; si otra persona lo subió a la vez, el índice único lo impide
        try {
            $cf3j_error = Gestion::conBloqueo($comprobante->gestion, function (Gestion $cf3j_gestion) use ($comprobante, $cf3j_peticion, $cf3j_ruta) {
                if ($cf3j_gestion->esCerrada()) {
                    return Gestion::errorCerrada($cf3j_gestion->anio);
                }

                Seguimiento::crear(fn () => ComprobanteEscaneado::create([
                    'comprobante_id' => $comprobante->id, 'usuario_id' => $cf3j_peticion->user()->id, 'ruta_archivo' => $cf3j_ruta,
                ]), 'SUBIR');

                return null;
            });
        } catch (UniqueConstraintViolationException) {
            $cf3j_error = self::ERROR_YA_TIENE;
        } catch (\Throwable $cf3j_excepcion) {
            Storage::disk(ComprobanteEscaneado::DISCO)->delete($cf3j_ruta);

            throw $cf3j_excepcion;
        }

        if ($cf3j_error !== null) {
            return $this->descartarArchivo($cf3j_ruta, $cf3j_error);
        }

        Inertia::flash('success', 'Escaneado de '.mb_strtolower($comprobante->titulo()).' subido.');

        return back();
    }

    // Reemplaza el escaneado por otro PDF; el anterior pasa al historial
    public function reemplazar(SubirEscaneadoRequest $cf3j_peticion, Comprobante $comprobante): RedirectResponse
    {
        if ($cf3j_bloqueo = $this->bloqueo($comprobante, cf3j_modificar: true)) {
            return $cf3j_bloqueo;
        }

        if (! $comprobante->escaneado()->exists()) {
            Inertia::flash('error', self::ERROR_SIN_ESCANEADO);

            return back();
        }

        $cf3j_ruta = $this->guardarArchivo($cf3j_peticion->file('archivo'), $comprobante);
        $cf3j_archivado = null;
        $cf3j_rutaOriginal = null;

        // El PDF anterior no se borra: pasa al historial con el motivo «Escaneado reemplazado»
        try {
            $cf3j_error = Gestion::conBloqueo($comprobante->gestion, function (Gestion $cf3j_gestion) use ($comprobante, $cf3j_ruta, $cf3j_peticion, &$cf3j_archivado, &$cf3j_rutaOriginal) {
                if ($cf3j_gestion->esCerrada()) {
                    return Gestion::errorCerrada($cf3j_gestion->anio);
                }

                // Pudo pasar al historial mientras tanto, si otra persona editó el comprobante
                $cf3j_archivo = ComprobanteEscaneado::query()->where('comprobante_id', $comprobante->id)->lockForUpdate()->first();
                if ($cf3j_archivo === null) {
                    return self::ERROR_SIN_ESCANEADO;
                }

                $cf3j_fotoAntes = Seguimiento::foto($cf3j_archivo);
                $cf3j_rutaOriginal = $cf3j_archivo->ruta_archivo;
                $cf3j_archivado = ComprobanteEscaneadoHistorial::archivar($cf3j_archivo, $comprobante, $cf3j_peticion->user()->id, ComprobanteEscaneadoHistorial::MOTIVO_REEMPLAZADO);
                $cf3j_archivo->update(['ruta_archivo' => $cf3j_ruta, 'usuario_id' => $cf3j_peticion->user()->id]);
                Seguimiento::registrar('REEMPLAZAR', $cf3j_archivo, $cf3j_fotoAntes, Seguimiento::foto($cf3j_archivo));

                return null;
            });
        } catch (\Throwable $cf3j_excepcion) {
            $cf3j_archivado?->deshacerMovimiento($cf3j_rutaOriginal);
            Storage::disk(ComprobanteEscaneado::DISCO)->delete($cf3j_ruta);

            throw $cf3j_excepcion;
        }

        if ($cf3j_error !== null) {
            return $this->descartarArchivo($cf3j_ruta, $cf3j_error);
        }

        Inertia::flash('success', 'Escaneado de '.mb_strtolower($comprobante->titulo()).' reemplazado; el anterior quedó en el historial.');

        return back();
    }

    // Muestra en el navegador un escaneado anterior del comprobante
    public function verHistorial(Comprobante $comprobante, ComprobanteEscaneadoHistorial $historial): RespuestaHttp
    {
        if ($cf3j_bloqueo = $this->bloqueo($comprobante)) {
            return $cf3j_bloqueo;
        }

        abort_unless($historial->comprobante_id === $comprobante->id, 404);

        if (! Storage::disk(ComprobanteEscaneado::DISCO)->exists($historial->ruta_archivo)) {
            Inertia::flash('error', 'No se encontró en el servidor el archivo de ese escaneado anterior.');

            return to_route('comprobantes.show', $comprobante);
        }

        return Storage::disk(ComprobanteEscaneado::DISCO)->response($historial->ruta_archivo, 'escaneado-anterior-'.$comprobante->numeroFormateado().'.pdf', [
            'Content-Type' => 'application/pdf',
        ], 'inline');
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

        return $this->guardarEnDisco($cf3j_archivo, ComprobanteEscaneado::CARPETA.'/'.$cf3j_comprobante->gestion, $cf3j_nombre, ComprobanteEscaneado::DISCO);
    }

    // Borra el PDF recién subido que ya no corresponde y vuelve con el motivo
    private function descartarArchivo(string $cf3j_ruta, string $cf3j_motivo): RedirectResponse
    {
        Storage::disk(ComprobanteEscaneado::DISCO)->delete($cf3j_ruta);
        Inertia::flash('error', $cf3j_motivo);

        return back();
    }

    // Los comprobantes de gestiones antiguas no se consultan; en una gestión cerrada no se sube ni se reemplaza el escaneado
    private function bloqueo(Comprobante $cf3j_comprobante, bool $cf3j_modificar = false): ?RedirectResponse
    {
        if (! $cf3j_comprobante->esDeGestionVisible()) {
            Inertia::flash('error', ComprobanteController::ERROR_OTRA_GESTION);

            return to_route('comprobantes.index');
        }

        if ($cf3j_modificar && $cf3j_comprobante->esDeGestionCerrada()) {
            Inertia::flash('error', Gestion::errorCerrada($cf3j_comprobante->gestion));

            return back();
        }

        return null;
    }
}
