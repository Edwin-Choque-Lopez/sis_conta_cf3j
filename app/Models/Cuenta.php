<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Cuenta del plan de cuentas (tabla plan_cuentas, sin timestamps como en el esquema aprobado)
#[Table('plan_cuentas', timestamps: false)]
#[Fillable(['codigo_cuenta', 'nombre_cuenta', 'descripcion_uso', 'nivel', 'cuenta_padre_id', 'acepta_movimiento', 'estado'])]
class Cuenta extends Model
{
    // Nivel más profundo permitido en el plan de cuentas
    public const NIVEL_MAXIMO = 7;

    // Dígitos que agrega cada nivel al código de su padre (1 → 101 → 10101 → 1010101 → 1010101001 ...)
    public const DIGITOS_POR_NIVEL = [1 => 1, 2 => 2, 3 => 2, 4 => 2, 5 => 3, 6 => 3, 7 => 3];

    protected function casts(): array
    {
        return [
            'nivel' => 'integer',
            'acepta_movimiento' => 'boolean',
            'estado' => 'boolean',
        ];
    }

    // Cuenta de nivel superior
    public function padre(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class, 'cuenta_padre_id');
    }

    // Subcuentas directas
    public function hijas(): HasMany
    {
        return $this->hasMany(Cuenta::class, 'cuenta_padre_id');
    }

    // Las cuentas de nivel 1 (Activo, Pasivo, Patrimonio, Ingresos, Egresos) son fijas
    public function esBloqueada(): bool
    {
        return $this->nivel === 1;
    }

    // Se le pueden crear subcuentas si está activa y no está en el último nivel
    public function puedeTenerHijas(): bool
    {
        return $this->estado && $this->nivel < self::NIVEL_MAXIMO;
    }

    // Siguiente código hijo: padre + el correlativo libre más bajo (reutiliza los de cuentas eliminadas); null si no hay
    public function siguienteCodigoHijo(): ?string
    {
        $nivelHija = $this->nivel + 1;

        if ($nivelHija > self::NIVEL_MAXIMO) {
            return null;
        }

        $digitos = self::DIGITOS_POR_NIVEL[$nivelHija];
        $prefijo = strlen($this->codigo_cuenta);

        // Las cuentas desactivadas siguen ocupando su código; solo se libera al eliminar
        $usados = $this->hijas()
            ->pluck('codigo_cuenta')
            ->mapWithKeys(fn (string $codigo) => [(int) substr($codigo, $prefijo) => true]);

        for ($correlativo = 1; $correlativo < 10 ** $digitos; $correlativo++) {
            if (! $usados->has($correlativo)) {
                return $this->codigo_cuenta.str_pad((string) $correlativo, $digitos, '0', STR_PAD_LEFT);
            }
        }

        return null;
    }

    // Ids de todas las subcuentas, a cualquier profundidad
    public function idsDescendientes(): array
    {
        $ids = [];
        $nivelActual = [$this->id];

        while ($nivelActual !== []) {
            $nivelActual = static::query()->whereIn('cuenta_padre_id', $nivelActual)->pluck('id')->all();
            $ids = [...$ids, ...$nivelActual];
        }

        return $ids;
    }

    // ¿La cuenta se usó en comprobantes? PENDIENTE: consultar detalle_comprobantes cuando exista ese módulo
    public function tieneMovimientos(): bool
    {
        return false;
    }
}
