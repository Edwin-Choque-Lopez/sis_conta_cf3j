<?php

namespace App\Models;

use App\Support\Montos;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

// Comprobante contable (cabecera); sus líneas de debe y haber están en detalle_comprobantes. No se borra: se anula
#[Table('comprobantes', timestamps: false)]
#[Fillable(['tipo_comprobante', 'fecha', 'gestion', 'mes', 'numero_correlativo', 'entidad_id', 'personal_id', 'usuario_id',
    'moneda', 'tipo_cambio', 'glosa_general', 'numero_cheque', 'medio_pago', 'estado', 'motivo_anulacion', 'anulado_por', 'anulado_en'])]
class Comprobante extends Model
{
    // Tipos de comprobante: valor guardado => etiqueta (1 ingreso, 2 egreso, 3 traspaso)
    public const TIPOS = [
        'INGRESO' => 'Comprobante de ingreso',
        'EGRESO' => 'Comprobante de egreso',
        'TRASPASO' => 'Comprobante de traspaso',
    ];

    // Monedas: código ISO => etiqueta
    public const MONEDAS = [
        'BOB' => 'Bolivianos',
        'USD' => 'Dólares',
    ];

    // Abreviatura de cada moneda en el PDF (Debe Bs., Haber Bs.)
    public const SIMBOLOS_MONEDA = [
        'BOB' => 'Bs.',
        'USD' => '$us',
    ];

    public const ESTADO_VIGENTE = 'VIGENTE';

    public const ESTADO_ANULADO = 'ANULADO';

    // Largo máximo de la glosa general, de la glosa de cada línea y del motivo de anulación
    public const MAX_GLOSA = 250;

    // Mínimo de caracteres de las glosas y del motivo de anulación
    public const MIN_GLOSA = 15;

    // Número de cheque: hasta 7 dígitos
    public const MAX_CHEQUE = 7;

    // Número de recibo o de transferencia: hasta 20 letras, números o guiones
    public const MAX_DOCUMENTO = 20;

    // Medio de pago de los egresos: valor guardado => etiqueta
    public const MEDIOS_PAGO = [
        'CHEQUE' => 'Cheque',
        'TRANSFERENCIA' => 'Transferencia',
    ];

    // Días después de hoy que se aceptan en la fecha (el 3 se registra hasta el 5)
    public const DIAS_MARGEN = 2;

    // Nombres de los meses (filtro del índice y mensajes), sin depender del idioma de Carbon
    public const MESES = [1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio',
        7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'];

    // Código de cada tipo en el número de documento (1-070001 es el ingreso 1 de julio)
    public const CODIGOS_TIPO = [
        'INGRESO' => 1,
        'EGRESO' => 2,
        'TRASPASO' => 3,
    ];

    // Dígitos con que se muestra el correlativo dentro del número de documento (0001)
    public const DIGITOS_NUMERO = 4;

    // Correlativo más alto de un tipo en un mes
    public const MAX_CORRELATIVO = 9999;

    // Errores de la numeración
    public const ERROR_NUMERO_OCUPADO = 'Ese número ya lo tiene otro comprobante del mismo tipo y mes (vigente o anulado). Escriba otro o deje el campo vacío.';

    public const ERROR_SIN_NUMEROS = 'Ya no quedan números libres para este tipo en el mes: escriba uno libre.';

    // Conversión de tipos de las columnas
    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'gestion' => 'integer',
            'mes' => 'integer',
            'numero_correlativo' => 'integer',
            'tipo_cambio' => 'decimal:4',
            'anulado_en' => 'datetime',
        ];
    }

    // Líneas del comprobante, en el orden en que se escribieron
    public function detalles(): HasMany
    {
        return $this->hasMany(DetalleComprobante::class)->orderBy('orden');
    }

    // Comprobante escaneado y firmado (null si aún no se subió)
    public function escaneado(): HasOne
    {
        return $this->hasOne(ComprobanteEscaneado::class);
    }

    // Escaneados que dejaron de valer (al editar el comprobante o reemplazar el PDF), del más reciente al más antiguo
    public function escaneadosAnteriores(): HasMany
    {
        return $this->hasMany(ComprobanteEscaneadoHistorial::class)->orderByDesc('desvinculado_en')->orderByDesc('id');
    }

    // Datos que se imprimen en el PDF: si cambian al editar, el escaneado firmado ya no coincide
    public function datosImpresos(): array
    {
        return [
            'fecha' => $this->fecha->toDateString(),
            'numero' => $this->numeroFormateado(),
            'moneda' => $this->moneda,
            'glosa_general' => $this->glosa_general,
            'numero_cheque' => $this->numero_cheque,
            'medio_pago' => $this->medio_pago,
            'detalles' => $this->detalles()->orderBy('orden')->get()
                ->map(fn (DetalleComprobante $cf3j_detalle) => [
                    $cf3j_detalle->cuenta_id,
                    $cf3j_detalle->glosa_linea,
                    Montos::aCentavos($cf3j_detalle->debe),
                    Montos::aCentavos($cf3j_detalle->haber),
                ])->all(),
        ];
    }

    // Destinatario cuando es una entidad
    public function entidad(): BelongsTo
    {
        return $this->belongsTo(Entidad::class);
    }

    // Destinatario cuando es un personal de la empresa
    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class);
    }

    // Usuario que lo registró
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    // Usuario que lo anuló
    public function anuladoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'anulado_por');
    }

    // Primera fecha aceptada: el 1 de enero de la gestión en curso
    public static function fechaMinima(): string
    {
        return now()->startOfYear()->toDateString();
    }

    // Última fecha aceptada: hoy más el margen, sin pasar a la gestión siguiente
    public static function fechaMaxima(): string
    {
        return now()->addDays(self::DIAS_MARGEN)->min(now()->endOfYear())->toDateString();
    }

    // Siguiente correlativo del tipo en el mes de la gestión (cada tipo y cada mes empiezan en 1)
    public static function siguienteNumero(string $cf3j_tipo, int $cf3j_gestion, int $cf3j_mes): int
    {
        return (int) static::query()
            ->where('tipo_comprobante', $cf3j_tipo)
            ->where('gestion', $cf3j_gestion)
            ->where('mes', $cf3j_mes)
            ->max('numero_correlativo') + 1;
    }

    // ¿Otro comprobante del tipo y mes ya tiene ese correlativo? (anulados incluidos; $cf3j_ignorar: el que se edita)
    public static function numeroOcupado(string $cf3j_tipo, int $cf3j_gestion, int $cf3j_mes, int $cf3j_correlativo, ?int $cf3j_ignorar = null): bool
    {
        return static::query()
            ->where('tipo_comprobante', $cf3j_tipo)
            ->where('gestion', $cf3j_gestion)
            ->where('mes', $cf3j_mes)
            ->where('numero_correlativo', $cf3j_correlativo)
            ->when($cf3j_ignorar, fn ($cf3j_consulta) => $cf3j_consulta->whereKeyNot($cf3j_ignorar))
            ->exists();
    }

    // Número de documento [código del tipo]-[mes][correlativo]: el ingreso 1 de julio es 1-070001
    public static function formatearNumero(string $cf3j_tipo, int $cf3j_mes, int $cf3j_correlativo): string
    {
        return self::CODIGOS_TIPO[$cf3j_tipo].'-'.str_pad((string) $cf3j_mes, 2, '0', STR_PAD_LEFT)
            .str_pad((string) $cf3j_correlativo, self::DIGITOS_NUMERO, '0', STR_PAD_LEFT);
    }

    // Lee un número de documento escrito ("1-0715" o "1-070015") como tipo, mes y correlativo; null si no lo es
    public static function leerNumero(string $cf3j_texto): ?array
    {
        if (! preg_match('/^([1-9])-(\d{2})(\d{1,'.self::DIGITOS_NUMERO.'})$/', $cf3j_texto, $cf3j_partes)) {
            return null;
        }

        $cf3j_tipo = array_search((int) $cf3j_partes[1], self::CODIGOS_TIPO, true);
        $cf3j_mes = (int) $cf3j_partes[2];

        return $cf3j_tipo === false || ! array_key_exists($cf3j_mes, self::MESES) ? null
            : ['tipo_comprobante' => $cf3j_tipo, 'mes' => $cf3j_mes, 'numero_correlativo' => (int) $cf3j_partes[3]];
    }

    // Número de documento de este comprobante: 1-070001
    public function numeroFormateado(): string
    {
        return self::formatearNumero($this->tipo_comprobante, $this->mes, $this->numero_correlativo);
    }

    // Nombre del número que acompaña al comprobante: recibo en ingresos, cheque en traspasos, cheque o transferencia en egresos
    public static function etiquetaDocumento(string $cf3j_tipo, ?string $cf3j_medioPago = null): string
    {
        return match (true) {
            $cf3j_tipo === 'INGRESO' => 'N° de documento',
            $cf3j_tipo === 'EGRESO' && $cf3j_medioPago === 'TRANSFERENCIA' => 'N° de transferencia',
            default => 'N° de cheque',
        };
    }

    // ¿El número es de cheque (solo dígitos)? Los recibos y las transferencias admiten letras
    public static function esNumeroCheque(string $cf3j_tipo, ?string $cf3j_medioPago = null): bool
    {
        return self::etiquetaDocumento($cf3j_tipo, $cf3j_medioPago) === 'N° de cheque';
    }

    // Etiqueta del tipo y número: "Comprobante de ingreso N° 1-070001"
    public function titulo(): string
    {
        return self::TIPOS[$this->tipo_comprobante].' N° '.$this->numeroFormateado();
    }

    public function esAnulado(): bool
    {
        return $this->estado === self::ESTADO_ANULADO;
    }

    // ¿Es de la gestión (año) del sistema? Los de otros años no se ven desde este módulo
    public function esDeGestionActual(): bool
    {
        return $this->gestion === now()->year;
    }

    // Se edita o se anula solo si está vigente y es de la gestión en curso (también los de meses anteriores)
    public function esModificable(): bool
    {
        return ! $this->esAnulado() && $this->esDeGestionActual();
    }

    // Motivo por el que no se puede editar ni anular (null si se puede)
    public function motivoNoModificable(): ?string
    {
        return match (true) {
            $this->esAnulado() => 'El comprobante está anulado: no se puede modificar.',
            ! $this->esDeGestionActual() => 'Solo se modifican los comprobantes de la gestión en curso ('.now()->year.').',
            default => null,
        };
    }

    // Tipo de destinatario: 'entidad' o 'personal'
    public function tipoDestinatario(): string
    {
        return $this->personal_id ? 'personal' : 'entidad';
    }

    // Nombre y documento del destinatario (entidad o personal)
    public function destinatario(): array
    {
        if ($this->personal_id) {
            return [
                'tipo' => 'personal',
                'id' => $this->personal_id,
                'nombre' => $this->personal?->nombre_completo,
                'documento' => $this->personal?->ci,
                'detalle' => 'Personal'.($this->personal?->cargo ? ' · '.$this->personal->cargo : ''),
            ];
        }

        return [
            'tipo' => 'entidad',
            'id' => $this->entidad_id,
            'nombre' => $this->entidad?->razon_social,
            'documento' => $this->entidad?->nit_ci,
            'detalle' => 'Entidad · '.(Entidad::TIPOS_ENTIDAD[$this->entidad?->tipo_entidad] ?? ''),
        ];
    }

    // Total del debe en centavos (igual al del haber en un comprobante cuadrado)
    public function totalCentavos(): int
    {
        return $this->detalles->sum(fn (DetalleComprobante $cf3j_detalle) => Montos::aCentavos($cf3j_detalle->debe));
    }
}
