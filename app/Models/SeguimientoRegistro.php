<?php

namespace App\Models;

use App\Models\Concerns\SoloInsercion;
use App\Support\Busqueda;
use App\Support\Seguimiento;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

// Una acción de un usuario (o del sistema): qué hizo, sobre qué y cuándo. Los crea App\Support\Seguimiento
#[Table('seguimiento_registros', timestamps: false)]
#[Fillable(['usuario_id', 'tabla_afectada', 'registro_id', 'comprobante_id', 'referencia', 'accion', 'fecha_hora', 'ip_address', 'motivo'])]
class SeguimientoRegistro extends Model
{
    use SoloInsercion;

    // Valor del filtro de usuario para las acciones del sistema
    public const FILTRO_SISTEMA = 'sistema';

    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
        ];
    }

    // Quién lo hizo (null: el sistema)
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    // Comprobante al que pertenece el cambio, si es de uno
    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }

    // Campos que cambiaron
    public function detalles(): HasMany
    {
        return $this->hasMany(SeguimientoDetalle::class, 'seguimiento_id')->orderBy('id');
    }

    // Nombre de quien lo hizo, su correo si no tiene personal, o «Sistema»
    public function nombreUsuario(): string
    {
        return $this->usuario_id === null ? 'Sistema' : (string) $this->usuario?->nombreVisible();
    }

    // "Comprobante 2-120015"; sin repetir la palabra en "Gestión 2025"
    public function titulo(): string
    {
        $cf3j_tabla = Seguimiento::TABLAS[$this->tabla_afectada] ?? $this->tabla_afectada;

        return str_starts_with($this->referencia, "{$cf3j_tabla} ") ? $this->referencia : "{$cf3j_tabla} {$this->referencia}";
    }

    // Datos de una fila para la pantalla y la ficha del comprobante (necesita usuario.personal y detalles)
    public function resumen(): array
    {
        return [
            'id' => $this->id,
            'fecha_hora' => $this->fecha_hora->format('d/m/Y H:i:s'),
            'usuario' => $this->nombreUsuario(),
            'tabla' => Seguimiento::TABLAS[$this->tabla_afectada] ?? $this->tabla_afectada,
            'referencia' => $this->referencia,
            'titulo' => $this->titulo(),
            'accion' => $this->accion,
            'accion_texto' => Seguimiento::ACCIONES[$this->accion] ?? $this->accion,
            'motivo' => $this->motivo,
            // Un cierre sin usuario lo hizo el sistema
            'tipo_cierre' => $this->accion === 'CERRAR' ? Gestion::TIPOS_CIERRE[$this->usuario_id === null ? 'AUTOMATICO' : 'MANUAL'] : null,
            'campos' => $this->detalles->map->etiqueta()->all(),
        ];
    }

    // Aplica los filtros de la pantalla: modulo, usuario, accion, desde, hasta y buscar (los vacíos no filtran)
    public function scopeFiltrar(Builder $cf3j_consulta, array $cf3j_filtros): void
    {
        $cf3j_tablas = Seguimiento::MODULOS[$cf3j_filtros['modulo']]['tablas'];

        $cf3j_consulta
            ->whereIn('tabla_afectada', $cf3j_tablas)
            ->when($cf3j_filtros['usuario'] === self::FILTRO_SISTEMA, fn ($cf3j_sub) => $cf3j_sub->whereNull('usuario_id'))
            ->when(ctype_digit($cf3j_filtros['usuario']), fn ($cf3j_sub) => $cf3j_sub->where('usuario_id', $cf3j_filtros['usuario']))
            ->when($cf3j_filtros['accion'] !== '', fn ($cf3j_sub) => $cf3j_sub->where('accion', $cf3j_filtros['accion']))
            ->when($cf3j_filtros['desde'] !== '', fn ($cf3j_sub) => $cf3j_sub->where('fecha_hora', '>=', Carbon::parse($cf3j_filtros['desde'])->startOfDay()))
            ->when($cf3j_filtros['hasta'] !== '', fn ($cf3j_sub) => $cf3j_sub->where('fecha_hora', '<=', Carbon::parse($cf3j_filtros['hasta'])->endOfDay()))
            ->when($cf3j_filtros['buscar'] !== '', function ($cf3j_sub) use ($cf3j_filtros) {
                $cf3j_patron = Busqueda::patron($cf3j_filtros['buscar']);
                $cf3j_condicion = Busqueda::condicion('referencia');

                // Si el número de un comprobante se corrigió, cualquiera de sus números muestra todo su historial
                $cf3j_sub->where(fn ($cf3j_grupo) => $cf3j_grupo
                    ->whereRaw($cf3j_condicion, [$cf3j_patron])
                    ->orWhereIn('comprobante_id', self::query()->select('comprobante_id')->whereNotNull('comprobante_id')->whereRaw($cf3j_condicion, [$cf3j_patron])));
            });
    }
}
