<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Cuenta del plan de cuentas (tabla plan_cuentas, sin timestamps como en el esquema aprobado)
#[Table('plan_cuentas', timestamps: false)]
#[Fillable(['codigo_cuenta', 'nombre_cuenta', 'descripcion_uso', 'nivel', 'cuenta_padre_id', 'acepta_movimiento', 'flujo_efectivo', 'estado'])]
class Cuenta extends Model
{
    // Nivel más profundo permitido en el plan de cuentas
    public const NIVEL_MAXIMO = 6;

    // Dígitos del correlativo de cada nivel (1 → 101 → 10101 → 1010101 → 1010101001; el nivel 6 no alarga el código)
    public const DIGITOS_POR_NIVEL = [1 => 1, 2 => 2, 3 => 2, 4 => 2, 5 => 3, 6 => 3];

    // Nivel de las cuentas que agrupan subcuentas de nivel 6 en bloques de 100 (100, 200 ... 900)
    public const NIVEL_BLOQUES = 5;

    // Tamaño de cada bloque: el padre 100 tiene las subcuentas 101 a 199
    public const TAMANO_BLOQUE = 100;

    // Actividad del estado de flujo de efectivo en la que entra la variación de la cuenta: valor => etiqueta
    public const FLUJOS_EFECTIVO = [
        'EFECTIVO' => 'Efectivo y equivalentes',
        'OPERACION' => 'Operación',
        'INVERSION' => 'Inversión',
        'FINANCIACION' => 'Financiación',
    ];

    // Clases que se clasifican (activo, pasivo y patrimonio); los ingresos y egresos entran con la utilidad
    public const CLASES_CON_FLUJO = ['1', '2', '3'];

    // Correlativo más alto de una cuenta de nivel 5 sin subcuentas (001 a 099)
    public const MAX_CORRELATIVO_HOJA = 99;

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

    // Se le pueden crear subcuentas si está activa, no está en el último nivel y, en el nivel 5, si es un padre de bloque (100 ... 900)
    public function puedeTenerHijas(): bool
    {
        return $this->estado && $this->nivel < self::NIVEL_MAXIMO
            && ($this->nivel !== self::NIVEL_BLOQUES || $this->esPadreDeBloque());
    }

    // ¿Es una cuenta de nivel 5 con correlativo redondo (100, 200 ... 900)?
    public function esPadreDeBloque(): bool
    {
        return $this->nivel === self::NIVEL_BLOQUES && (int) $this->correlativo() % self::TAMANO_BLOQUE === 0;
    }

    // ¿Recibe movimientos mientras no tenga subcuentas? El nivel 1 y los padres de bloque (100 … 900) nunca, solo agrupan
    public function puedeAceptarMovimientos(): bool
    {
        return ! $this->esBloqueada() && ! $this->esPadreDeBloque();
    }

    // Cuenta de nivel 1 de su rama, siguiendo a los padres
    public function raiz(): Cuenta
    {
        $cf3j_cuenta = $this;

        while ($cf3j_cuenta->cuenta_padre_id !== null) {
            $cf3j_cuenta = $cf3j_cuenta->padre;
        }

        return $cf3j_cuenta;
    }

    // ¿Se clasifica para el estado de flujo de efectivo?
    public function llevaFlujo(): bool
    {
        return in_array($this->raiz()->codigo_cuenta, self::CLASES_CON_FLUJO, true);
    }

    // Parte fija del código de las subcuentas: el código propio o, en un padre de bloque, el de su cuenta de nivel 4
    public function prefijoHijas(): string
    {
        return $this->nivel === self::NIVEL_BLOQUES
            ? substr($this->codigo_cuenta, 0, -self::DIGITOS_POR_NIVEL[self::NIVEL_BLOQUES])
            : $this->codigo_cuenta;
    }

    // Correlativos que admiten sus subcuentas (vacío si no puede tener hijas)
    public function correlativosPermitidos(): array
    {
        $cf3j_nivelHija = $this->nivel + 1;

        return match (true) {
            $cf3j_nivelHija > self::NIVEL_MAXIMO => [],
            // Nivel 5: las cuentas de movimiento (001 a 099) y los padres de bloque (100 ... 900)
            $cf3j_nivelHija === self::NIVEL_BLOQUES => [
                ...range(1, self::MAX_CORRELATIVO_HOJA),
                ...range(self::TAMANO_BLOQUE, 10 ** self::DIGITOS_POR_NIVEL[self::NIVEL_BLOQUES] - self::TAMANO_BLOQUE, self::TAMANO_BLOQUE),
            ],
            // Nivel 6: el bloque del padre (100 → 101 a 199)
            $cf3j_nivelHija === self::NIVEL_MAXIMO => $this->esPadreDeBloque()
                ? range((int) $this->correlativo() + 1, (int) $this->correlativo() + self::TAMANO_BLOQUE - 1)
                : [],
            default => range(1, 10 ** self::DIGITOS_POR_NIVEL[$cf3j_nivelHija] - 1),
        };
    }

    // Mensaje si el correlativo no es válido para una subcuenta de esta cuenta; null si lo es
    public function errorCorrelativo(int $cf3j_correlativo): ?string
    {
        if (in_array($cf3j_correlativo, $this->correlativosPermitidos(), true)) {
            return null;
        }

        $cf3j_digitos = self::DIGITOS_POR_NIVEL[$this->nivel + 1] ?? 0;
        $cf3j_formato = fn (int $cf3j_numero) => str_pad((string) $cf3j_numero, $cf3j_digitos, '0', STR_PAD_LEFT);

        return match ($this->nivel + 1) {
            self::NIVEL_BLOQUES => 'En el nivel 5 el correlativo va de 001 a 099 (cuenta de movimiento) o es 100, 200 … 900 (cuenta que tendrá subcuentas).',
            self::NIVEL_MAXIMO => 'El correlativo debe ir de '.$cf3j_formato((int) $this->correlativo() + 1).' a '
                .$cf3j_formato((int) $this->correlativo() + self::TAMANO_BLOQUE - 1)." (bloque de la cuenta {$this->codigo_cuenta}).",
            default => "El correlativo debe tener exactamente {$cf3j_digitos} dígitos (por ejemplo, ".$cf3j_formato(1).') y no puede ser cero.',
        };
    }

    // Siguiente código hijo: padre + el correlativo libre más bajo (reutiliza los de cuentas eliminadas); null si no hay.
    // En el nivel 5 solo de 001 a 099: los padres de bloque (100 … 900) se crean únicamente si el usuario los escribe
    public function siguienteCodigoHijo(): ?string
    {
        $cf3j_libre = collect($this->correlativosLibres())->first(fn (int $cf3j_correlativo) => $this->nivel + 1 !== self::NIVEL_BLOQUES || $cf3j_correlativo <= self::MAX_CORRELATIVO_HOJA);

        return $cf3j_libre === null ? null
            : $this->codigoHijo(str_pad((string) $cf3j_libre, self::DIGITOS_POR_NIVEL[$this->nivel + 1], '0', STR_PAD_LEFT));
    }

    // Mensaje si no hay un código que sugerir; null si lo hay
    public function errorSinSugerencia(): ?string
    {
        return match (true) {
            $this->siguienteCodigoHijo() !== null => null,
            $this->correlativosLibres() === [] => 'Se agotaron los códigos disponibles para subcuentas de esta cuenta.',
            default => 'Se agotaron los correlativos 001 a 099. Escriba 100, 200 … 900 si quiere crear una cuenta agrupadora con subcuentas.',
        };
    }

    // Correlativos permitidos que ninguna cuenta ocupa
    public function correlativosLibres(): array
    {
        $cf3j_permitidos = $this->correlativosPermitidos();

        if ($cf3j_permitidos === []) {
            return [];
        }

        $cf3j_digitos = self::DIGITOS_POR_NIVEL[$this->nivel + 1];
        $cf3j_prefijo = $this->prefijoHijas();

        // Las cuentas desactivadas siguen ocupando su código; solo se libera al eliminar (se mira todo el plan: el código es único)
        $cf3j_usados = static::query()
            ->where('codigo_cuenta', 'like', $cf3j_prefijo.str_repeat('_', $cf3j_digitos))
            ->pluck('codigo_cuenta')
            ->mapWithKeys(fn (string $cf3j_codigo) => [(int) substr($cf3j_codigo, strlen($cf3j_prefijo)) => true]);

        return array_values(array_filter($cf3j_permitidos, fn (int $cf3j_correlativo) => ! $cf3j_usados->has($cf3j_correlativo)));
    }

    // Código completo de una subcuenta con el correlativo dado
    public function codigoHijo(string $cf3j_correlativo): string
    {
        return $this->prefijoHijas().$cf3j_correlativo;
    }

    // Correlativo de la cuenta: los últimos dígitos de su código, según su nivel (1010101004 → 004)
    public function correlativo(): string
    {
        return substr($this->codigo_cuenta, -self::DIGITOS_POR_NIVEL[$this->nivel]);
    }

    // Código en los cinco niveles del SIAT: grupo y subgrupo sin cero a la izquierda y cuenta principal de 3 dígitos (2010301101 → 2, 1, 3, 001, 101)
    public function codigoSiat(): array
    {
        $cf3j_codigo = $this->codigo_cuenta;
        $cf3j_principal = substr($cf3j_codigo, 5, 2);

        // Los niveles que el código no alcanza quedan vacíos
        return [
            'clase' => substr($cf3j_codigo, 0, 1),
            'grupo' => ltrim(substr($cf3j_codigo, 1, 2), '0'),
            'subgrupo' => ltrim(substr($cf3j_codigo, 3, 2), '0'),
            'principal' => $cf3j_principal === '' ? '' : str_pad($cf3j_principal, 3, '0', STR_PAD_LEFT),
            'analitica' => substr($cf3j_codigo, 7, 3),
        ];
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

    // Deudas por cobrar registradas en la cuenta (los saldos anteriores al sistema no tienen comprobante)
    public function partidas(): HasMany
    {
        return $this->hasMany(PartidaPorCobrar::class);
    }

    // ¿La cuenta se usó en algún comprobante (vigente o anulado) o tiene deudas por cobrar?
    public function tieneMovimientos(): bool
    {
        return $this->detalles()->exists() || $this->partidas()->exists();
    }
}
