<?php

namespace App\Models;

use App\Support\Seguimiento;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Gestión (año contable): se ven la del año en curso y la anterior; la anterior se cierra a mano o el 1 de julio
#[Table('gestiones', timestamps: false)]
#[Fillable(['anio', 'estado', 'tipo_cierre', 'cerrada_por', 'cerrada_en', 'reabierta_por', 'reabierta_en', 'motivo_reapertura'])]
class Gestion extends Model
{
    public const ESTADO_ABIERTA = 'ABIERTA';

    public const ESTADO_CERRADA = 'CERRADA';

    // Tipos de cierre: valor guardado => etiqueta
    public const TIPOS_CIERRE = [
        'MANUAL' => 'Manual',
        'AUTOMATICO' => 'Automático',
    ];

    // Fecha fija del cierre automático: el 1 de julio del año siguiente a la gestión
    public const MES_CIERRE_AUTOMATICO = 7;

    public const DIA_CIERRE_AUTOMATICO = 1;

    // Una gestión reabierta se cierra sola este número de meses después de reabrirla
    public const MESES_TRAS_REAPERTURA = 1;

    // Mes en que se registran comprobantes de la gestión anterior abierta (asientos de cierre)
    public const MES_REGISTRO_ANTERIOR = 12;

    // Errores
    public const ERROR_SOLO_ANTERIOR = 'Solo se cierra o se reabre la gestión anterior.';

    public const ERROR_YA_CERRADA = 'La gestión ya está cerrada.';

    public const ERROR_YA_ABIERTA = 'La gestión ya está abierta.';

    // Conversión de tipos de las columnas
    protected function casts(): array
    {
        return [
            'anio' => 'integer',
            'cerrada_en' => 'datetime',
            'reabierta_en' => 'datetime',
        ];
    }

    // Usuario que la cerró (null si se cerró automáticamente)
    public function cerradaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'cerrada_por');
    }

    // Usuario que la reabrió por última vez
    public function reabiertaPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'reabierta_por');
    }

    // Año en curso (según APP_TIMEZONE)
    public static function anioActual(): int
    {
        return now()->year;
    }

    // Año de la gestión anterior
    public static function anioAnterior(): int
    {
        return self::anioActual() - 1;
    }

    // Gestiones que se ven en el sistema: la del año en curso y la anterior (las más antiguas se ocultan)
    public static function aniosVisibles(): array
    {
        return [self::anioActual(), self::anioAnterior()];
    }

    // ¿El año es de una gestión visible?
    public static function esVisible(int $cf3j_anio): bool
    {
        return in_array($cf3j_anio, self::aniosVisibles(), true);
    }

    // ¿La gestión del año está cerrada? Sin fila, está abierta
    public static function estaCerrada(int $cf3j_anio): bool
    {
        return static::query()->where('anio', $cf3j_anio)->where('estado', self::ESTADO_CERRADA)->exists();
    }

    // Gestiones visibles y abiertas (donde se registra, edita, anula y sube escaneados)
    public static function aniosAbiertos(): array
    {
        return array_values(array_diff(self::aniosVisibles(), static::query()->where('estado', self::ESTADO_CERRADA)->pluck('anio')->all()));
    }

    // Fila de la gestión del año (se crea abierta si no existe)
    public static function delAnio(int $cf3j_anio): self
    {
        return static::query()->firstOrCreate(['anio' => $cf3j_anio], ['estado' => self::ESTADO_ABIERTA]);
    }

    // Ejecuta la acción en una transacción con la fila de la gestión bloqueada y se la entrega recién leída: cerrar, reabrir,
    // registrar, editar, anular y subir escaneados se esperan entre sí. El bloqueo va primero: leer antes dejaría ver datos viejos
    public static function conBloqueo(int $cf3j_anio, callable $cf3j_accion): mixed
    {
        self::delAnio($cf3j_anio); // fuera de la transacción: la fila ya existe cuando se bloquea

        return DB::transaction(fn () => $cf3j_accion(
            static::query()->where('anio', $cf3j_anio)->lockForUpdate()->firstOrFail(),
        ));
    }

    // Mensaje para las gestiones cerradas
    public static function errorCerrada(int $cf3j_anio): string
    {
        return "La gestión {$cf3j_anio} está cerrada: sus comprobantes solo se consultan.";
    }

    // ¿Está cerrada?
    public function esCerrada(): bool
    {
        return $this->estado === self::ESTADO_CERRADA;
    }

    // Día en que se cierra sola (desde las 00:00): el 1 de julio del año siguiente o, si se reabrió, un mes después (nunca antes del 1 de julio)
    public function fechaCierreAutomatico(): Carbon
    {
        $cf3j_julio = Carbon::create($this->anio + 1, self::MES_CIERRE_AUTOMATICO, self::DIA_CIERRE_AUTOMATICO)->startOfDay();

        if ($this->reabierta_en === null) {
            return $cf3j_julio;
        }

        return $cf3j_julio->max($this->reabierta_en->copy()->addMonthsNoOverflow(self::MESES_TRAS_REAPERTURA)->startOfDay());
    }

    // Comprobantes vigentes de la gestión que aún no tienen su escaneado (los anulados no cuentan)
    public function comprobantesSinEscaneado(): int
    {
        return Comprobante::query()
            ->where('gestion', $this->anio)
            ->where('estado', Comprobante::ESTADO_VIGENTE)
            ->whereDoesntHave('escaneado')
            ->count();
    }

    // Cierra a mano o automáticamente (quién: null si es automático); se llama dentro de conBloqueo()
    public function cerrar(string $cf3j_tipo, ?int $cf3j_usuarioId = null): void
    {
        $cf3j_fotoAntes = Seguimiento::foto($this);
        $this->update([
            'estado' => self::ESTADO_CERRADA,
            'tipo_cierre' => $cf3j_tipo,
            'cerrada_por' => $cf3j_usuarioId,
            'cerrada_en' => now(),
        ]);
        // El cierre automático corre al entrar un usuario, pero no lo hizo él
        Seguimiento::registrar('CERRAR', $this, $cf3j_fotoAntes, Seguimiento::foto($this), cf3j_porSistema: $cf3j_usuarioId === null);
    }

    // Cierra automáticamente, aunque falten escaneados, las gestiones pasadas que siguen abiertas y cuyo plazo ya llegó;
    // devuelve los años cerrados. Se llama al iniciar sesión y desde el comando gestiones:cerrar-vencidas
    public static function cerrarVencidas(): array
    {
        // La gestión anterior siempre tiene su fila, aunque no tenga comprobantes
        self::delAnio(self::anioAnterior());

        $cf3j_cerradas = [];

        $cf3j_pendientes = static::query()
            ->where('anio', '<', self::anioActual())
            ->where('estado', self::ESTADO_ABIERTA)
            ->pluck('anio');

        foreach ($cf3j_pendientes as $cf3j_anio) {
            self::conBloqueo($cf3j_anio, function (self $cf3j_gestion) use ($cf3j_anio, &$cf3j_cerradas) {
                if (! $cf3j_gestion->esCerrada() && now()->greaterThanOrEqualTo($cf3j_gestion->fechaCierreAutomatico())) {
                    $cf3j_gestion->cerrar('AUTOMATICO');
                    $cf3j_cerradas[] = $cf3j_anio;
                }
            });
        }

        return $cf3j_cerradas;
    }
}
