<?php

namespace App\Models;

use App\Support\Montos;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Partida por cobrar: una deuda con la empresa. Nace de un comprobante o, si es anterior al sistema, se carga a mano; su saldo se calcula
#[Table('partidas_por_cobrar', timestamps: false)]
#[Fillable(['cuenta_id', 'comprobante_id', 'entidad_id', 'personal_id', 'nombre', 'documento', 'fecha', 'detalle', 'monto', 'observaciones', 'usuario_id', 'registrada_en'])]
class PartidaPorCobrar extends Model
{
    // Documento con que se nombra en el reporte: abreviatura => tipo de comprobante
    public const DOCUMENTOS = ['CI' => 'INGRESO', 'CE' => 'EGRESO', 'CT' => 'TRASPASO'];

    public const MAX_NOMBRE = 150;

    public const MAX_TEXTO = 250;

    public const ERROR_CON_COBROS = 'La deuda tiene cobros: quítelos antes de eliminarla.';

    public const ERROR_ANULADO = 'El comprobante de esta deuda está anulado: ya no cuenta en el reporte.';

    // fecha_documento y cobrado existen solo si se consulta con conSaldo()
    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'monto' => 'decimal:2',
            'registrada_en' => 'datetime',
            'fecha_documento' => 'date',
            'cobrado' => 'integer',
        ];
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class);
    }

    // Comprobante donde nació la deuda (null: saldo anterior al sistema)
    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }

    public function entidad(): BelongsTo
    {
        return $this->belongsTo(Entidad::class);
    }

    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    public function cobros(): HasMany
    {
        return $this->hasMany(CobroPartida::class, 'partida_id');
    }

    // Agrega la fecha de la deuda y lo cobrado en centavos por comprobantes vigentes (hasta una fecha, si se indica)
    public function scopeConSaldo(Builder $cf3j_consulta, ?string $cf3j_hasta = null): void
    {
        $cf3j_consulta
            ->leftJoin('comprobantes', 'comprobantes.id', '=', 'partidas_por_cobrar.comprobante_id')
            ->select('partidas_por_cobrar.*')
            ->selectRaw('coalesce(comprobantes.fecha, partidas_por_cobrar.fecha) as fecha_documento')
            ->selectSub(self::sumaCobros($cf3j_hasta), 'cobrado');
    }

    // Las que cuentan: sin comprobante o con el suyo vigente (después de conSaldo)
    public function scopeVigentes(Builder $cf3j_consulta): void
    {
        $cf3j_consulta->where(fn ($cf3j_grupo) => $cf3j_grupo
            ->whereNull('partidas_por_cobrar.comprobante_id')
            ->orWhere('comprobantes.estado', Comprobante::ESTADO_VIGENTE));
    }

    // Las que nacieron hasta una fecha (después de conSaldo)
    public function scopeNacidasHasta(Builder $cf3j_consulta, string $cf3j_hasta): void
    {
        $cf3j_consulta->whereRaw('date(coalesce(comprobantes.fecha, partidas_por_cobrar.fecha)) <= ?', [$cf3j_hasta]);
    }

    // Con saldo por cobrar o, al revés, ya cobradas (después de conSaldo)
    public function scopePendientes(Builder $cf3j_consulta, bool $cf3j_pendientes = true, ?string $cf3j_hasta = null): void
    {
        $cf3j_consulta->where(DB::raw(self::enCentavos('partidas_por_cobrar.monto')), $cf3j_pendientes ? '>' : '<=', self::sumaCobros($cf3j_hasta));
    }

    // Subconsulta con lo cobrado de cada partida, en centavos
    private static function sumaCobros(?string $cf3j_hasta): Builder
    {
        return CobroPartida::query()
            ->join('comprobantes as comprobante_cobro', 'comprobante_cobro.id', '=', 'cobros_partida.comprobante_id')
            ->whereColumn('cobros_partida.partida_id', 'partidas_por_cobrar.id')
            ->where('comprobante_cobro.estado', Comprobante::ESTADO_VIGENTE)
            ->when($cf3j_hasta, fn ($cf3j_cobros) => $cf3j_cobros->whereDate('comprobante_cobro.fecha', '<=', $cf3j_hasta))
            ->selectRaw('coalesce(sum('.self::enCentavos('cobros_partida.monto').'), 0)');
    }

    // Una columna de montos en centavos enteros, igual en MariaDB y en SQLite
    public static function enCentavos(string $cf3j_columna): string
    {
        return "cast(round({$cf3j_columna} * 100) as integer)";
    }

    // Deuda original en centavos
    public function montoCentavos(): int
    {
        return Montos::aCentavos($this->monto);
    }

    // Lo cobrado en centavos; sin conSaldo() lo consulta
    public function cobradoCentavos(): int
    {
        return $this->cobrado ?? (int) $this->cobros()->vigentes()->sum(DB::raw(self::enCentavos('monto')));
    }

    // Lo que falta cobrar en centavos
    public function saldoCentavos(): int
    {
        return $this->montoCentavos() - $this->cobradoCentavos();
    }

    // Fecha en que nació la deuda
    public function fechaDeuda(): Carbon
    {
        return $this->comprobante?->fecha ?? $this->fecha;
    }

    // Nº de documento como en la hoja de la empresa: CT 31/12/22
    public function textoDocumento(): string
    {
        $cf3j_sigla = $this->comprobante ? array_search($this->comprobante->tipo_comprobante, self::DOCUMENTOS, true) : $this->documento;

        return $cf3j_sigla.' '.$this->fechaDeuda()->format('d/m/y');
    }

    // Nombre de quien debe
    public function nombreDeudor(): string
    {
        return (string) ($this->entidad?->razon_social ?? $this->personal?->nombre_completo ?? $this->nombre);
    }

    // Motivo por el que ya no se cambia (null si se puede): los saldos cargados a mano siempre se corrigen
    public function motivoBloqueada(): ?string
    {
        return $this->comprobante_id === null ? null : self::motivoGestion($this->comprobante->gestion);
    }

    // Motivo por el que los enlaces de una gestión no se tocan; null si está abierta
    public static function motivoGestion(int $cf3j_anio): ?string
    {
        return Gestion::esVisible($cf3j_anio) && ! Gestion::estaCerrada($cf3j_anio) ? null
            : "La gestión {$cf3j_anio} está cerrada: sus deudas y cobros solo se consultan.";
    }
}
