<?php

namespace App\Models;

use App\Models\Concerns\SoloInsercion;
use App\Support\Auditoria;
use App\Support\EtiquetasPermisos;
use App\Support\Montos;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Un campo que cambió en una acción, con su valor de antes y el nuevo
#[Table('auditoria_detalles', timestamps: false)]
#[Fillable(['auditoria_id', 'campo', 'valor_anterior', 'valor_nuevo'])]
class AuditoriaDetalle extends Model
{
    use SoloInsercion;

    public function registro(): BelongsTo
    {
        return $this->belongsTo(AuditoriaRegistro::class, 'auditoria_id');
    }

    // Nombre visible del campo
    public function etiqueta(): string
    {
        return Auditoria::CAMPOS[$this->campo] ?? $this->campo;
    }

    // Valor de antes o nuevo: lista en las líneas y los permisos (se guardan en JSON), texto en lo demás
    public function valor(string $cf3j_columna): array|string|null
    {
        $cf3j_valor = $this->{$cf3j_columna};

        if ($cf3j_valor === null || ! in_array($this->campo, Auditoria::CAMPOS_LISTA, true)) {
            return $cf3j_valor;
        }

        return json_decode($cf3j_valor, true);
    }

    // Filas [campo, antes, después] para Excel y PDF: una por línea del comprobante que cambió; en los permisos, solo la diferencia
    public function filas(): array
    {
        $cf3j_antes = $this->valor('valor_anterior');
        $cf3j_despues = $this->valor('valor_nuevo');

        if ($this->campo === 'permisos') {
            $cf3j_nombres = fn (array $cf3j_lista) => implode(', ', array_map(self::nombrePermiso(...), $cf3j_lista));

            return [[$this->etiqueta(), $cf3j_nombres(array_values(array_diff($cf3j_antes ?? [], $cf3j_despues ?? []))), $cf3j_nombres(array_values(array_diff($cf3j_despues ?? [], $cf3j_antes ?? [])))]];
        }

        if ($this->campo !== 'detalles') {
            return [[$this->etiqueta(), (string) $cf3j_antes, (string) $cf3j_despues]];
        }

        $cf3j_filas = [];
        for ($cf3j_indice = 0; $cf3j_indice < max(count($cf3j_antes ?? []), count($cf3j_despues ?? [])); $cf3j_indice++) {
            $cf3j_lineaAntes = self::textoLinea($cf3j_antes[$cf3j_indice] ?? null);
            $cf3j_lineaDespues = self::textoLinea($cf3j_despues[$cf3j_indice] ?? null);

            if ($cf3j_lineaAntes !== $cf3j_lineaDespues) {
                $cf3j_filas[] = ['Línea '.($cf3j_indice + 1), $cf3j_lineaAntes, $cf3j_lineaDespues];
            }
        }

        return $cf3j_filas;
    }

    // "Comprobantes: Anular"
    public static function nombrePermiso(string $cf3j_permiso): string
    {
        return EtiquetasPermisos::titulo(strtok($cf3j_permiso, '.')).': '.EtiquetasPermisos::accion($cf3j_permiso);
    }

    // "1010101001 CAJA — Pago recibido — Debe 450.00"
    private static function textoLinea(?array $cf3j_linea): string
    {
        if ($cf3j_linea === null) {
            return '';
        }

        $cf3j_debe = Montos::aCentavos($cf3j_linea['debe']);

        return implode(' — ', array_filter([
            $cf3j_linea['cuenta'],
            $cf3j_linea['glosa'],
            $cf3j_debe > 0 ? 'Debe '.Montos::mostrar($cf3j_debe) : 'Haber '.Montos::mostrar(Montos::aCentavos($cf3j_linea['haber'])),
        ]));
    }
}
