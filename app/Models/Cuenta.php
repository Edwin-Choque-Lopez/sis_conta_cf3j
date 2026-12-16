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
        $cf3j_nivelHija = $this->nivel + 1;

        if ($cf3j_nivelHija > self::NIVEL_MAXIMO) {
            return null;
        }

        $cf3j_digitos = self::DIGITOS_POR_NIVEL[$cf3j_nivelHija];
        $cf3j_prefijo = strlen($this->codigo_cuenta);

        // Las cuentas desactivadas siguen ocupando su código; solo se libera al eliminar
        $cf3j_usados = $this->hijas()
            ->pluck('codigo_cuenta')
            ->mapWithKeys(fn (string $cf3j_codigo) => [(int) substr($cf3j_codigo, $cf3j_prefijo) => true]);

        for ($cf3j_correlativo = 1; $cf3j_correlativo < 10 ** $cf3j_digitos; $cf3j_correlativo++) {
            if (! $cf3j_usados->has($cf3j_correlativo)) {
                return $this->codigo_cuenta.str_pad((string) $cf3j_correlativo, $cf3j_digitos, '0', STR_PAD_LEFT);
            }
        }

        return null;
    }

    // Correlativo de la cuenta: los últimos dígitos de su código, según su nivel (1010101004 → 004)
    public function correlativo(): string
    {
        return substr($this->codigo_cuenta, -self::DIGITOS_POR_NIVEL[$this->nivel]);
    }

    // El código solo se cambia en cuentas sin subcuentas ni movimientos (nunca en las de nivel 1)
    public function puedeCambiarCodigo(): bool
    {
        return ! $this->esBloqueada() && ! $this->hijas()->exists() && ! $this->tieneMovimientos();
    }

    // Mensaje si el código ya pertenece a otra cuenta, activa o desactivada; null si está libre
    public static function errorCodigoOcupado(string $cf3j_codigo, ?int $cf3j_ignorarId = null): ?string
    {
        $cf3j_ocupada = static::query()
            ->where('codigo_cuenta', $cf3j_codigo)
            ->when($cf3j_ignorarId, fn ($cf3j_consulta) => $cf3j_consulta->whereKeyNot($cf3j_ignorarId))
            ->first();

        return match (true) {
            $cf3j_ocupada === null => null,
            $cf3j_ocupada->estado => "El código {$cf3j_codigo} ya lo usa la cuenta {$cf3j_ocupada->nombre_cuenta}.",
            default => "El código {$cf3j_codigo} pertenece a la cuenta desactivada {$cf3j_ocupada->nombre_cuenta}; puede reactivarla en lugar de crear otra.",
        };
    }

    // Ids de todas las subcuentas, a cualquier profundidad
    public function idsDescendientes(): array
    {
        $cf3j_idsDescendientes = [];
        $cf3j_nivelActual = [$this->id];

        while ($cf3j_nivelActual !== []) {
            $cf3j_nivelActual = static::query()->whereIn('cuenta_padre_id', $cf3j_nivelActual)->pluck('id')->all();
            $cf3j_idsDescendientes = [...$cf3j_idsDescendientes, ...$cf3j_nivelActual];
        }

        return $cf3j_idsDescendientes;
    }

    // Líneas de comprobantes que usan la cuenta
    public function detalles(): HasMany
    {
        return $this->hasMany(DetalleComprobante::class);
    }

    // ¿La cuenta se usó en algún comprobante (vigente o anulado)?
    public function tieneMovimientos(): bool
    {
        return $this->detalles()->exists();
    }
}
