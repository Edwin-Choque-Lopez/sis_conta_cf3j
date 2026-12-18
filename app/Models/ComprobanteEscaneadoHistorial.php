<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

// Escaneado anterior de un comprobante: el PDF firmado que dejó de valer al editar el comprobante o al reemplazarlo
#[Table('comprobantes_escaneados_historial', timestamps: false)]
#[Fillable(['comprobante_id', 'gestion', 'usuario_id', 'desvinculado_por', 'desvinculado_en', 'motivo', 'ruta_archivo'])]
class ComprobanteEscaneadoHistorial extends Model
{
    // Motivos por los que un escaneado pasa al historial
    public const MOTIVO_EDITADO = 'EDITADO';

    public const MOTIVO_REEMPLAZADO = 'REEMPLAZADO';

    public const MOTIVOS = [
        self::MOTIVO_EDITADO => 'Comprobante editado',
        self::MOTIVO_REEMPLAZADO => 'Escaneado reemplazado',
    ];

    // Carpeta del historial dentro del disco de los escaneados
    public const CARPETA = 'comprobantes/historial';

    // Conversión de tipos de las columnas
    protected function casts(): array
    {
        return [
            'desvinculado_en' => 'datetime',
        ];
    }

    // Mueve el PDF del escaneado a historial/{gestión}/{Nro. Doc.}-{fecha y hora}-{aleatorio}.pdf y registra la fila (no borra el escaneado)
    public static function archivar(ComprobanteEscaneado $cf3j_escaneado, Comprobante $cf3j_comprobante, int $cf3j_usuarioId, string $cf3j_motivo): self
    {
        $cf3j_disco = Storage::disk(ComprobanteEscaneado::DISCO);
        $cf3j_destino = self::CARPETA.'/'.$cf3j_comprobante->gestion.'/'.$cf3j_comprobante->numeroFormateado()
            .'-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(4)).'.pdf';

        // Si el PDF ya no estaba en el disco, se registra igual con su ruta original
        $cf3j_movido = $cf3j_disco->exists($cf3j_escaneado->ruta_archivo) && $cf3j_disco->move($cf3j_escaneado->ruta_archivo, $cf3j_destino);

        try {
            return self::create([
                'comprobante_id' => $cf3j_comprobante->id,
                'gestion' => $cf3j_comprobante->gestion,
                'usuario_id' => $cf3j_escaneado->usuario_id,
                'desvinculado_por' => $cf3j_usuarioId,
                'desvinculado_en' => now(),
                'motivo' => $cf3j_motivo,
                'ruta_archivo' => $cf3j_movido ? $cf3j_destino : $cf3j_escaneado->ruta_archivo,
            ]);
        } catch (\Throwable $cf3j_error) {
            // Si no se pudo registrar, el PDF vuelve a su lugar
            if ($cf3j_movido) {
                $cf3j_disco->move($cf3j_destino, $cf3j_escaneado->ruta_archivo);
            }

            throw $cf3j_error;
        }
    }

    // Devuelve el PDF a su ruta anterior (si la transacción que lo archivó falló después)
    public function deshacerMovimiento(string $cf3j_rutaOriginal): void
    {
        $cf3j_disco = Storage::disk(ComprobanteEscaneado::DISCO);

        if ($this->ruta_archivo !== $cf3j_rutaOriginal && $cf3j_disco->exists($this->ruta_archivo)) {
            $cf3j_disco->move($this->ruta_archivo, $cf3j_rutaOriginal);
        }
    }

    // Comprobante al que perteneció
    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }

    // Usuario que lo había subido
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    // Usuario que lo desvinculó
    public function desvinculadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'desvinculado_por');
    }
}
