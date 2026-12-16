<?php

namespace App\Models;

use App\Support\Montos;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Comprobante contable (cabecera); sus líneas de debe y haber están en detalle_comprobantes. No se borra: se anula
#[Table('comprobantes', timestamps: false)]
#[Fillable(['tipo_comprobante', 'fecha', 'gestion', 'numero_correlativo', 'entidad_id', 'empleado_id', 'usuario_id',
    'moneda', 'tipo_cambio', 'glosa_general', 'numero_cheque', 'estado', 'motivo_anulacion', 'anulado_por', 'anulado_en'])]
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

    // Nombres de los meses (filtro del índice y mensajes), sin depender del idioma de Carbon
    public const MESES = [1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril', 5 => 'Mayo', 6 => 'Junio',
        7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre'];

    // Código de cada tipo en el número de documento (1-0000001 es el ingreso 1)
    public const CODIGOS_TIPO = [
        'INGRESO' => 1,
        'EGRESO' => 2,
        'TRASPASO' => 3,
    ];

    // Dígitos con que se muestra el correlativo dentro del número de documento (0000001)
    public const DIGITOS_NUMERO = 7;

    // Conversión de tipos de las columnas
    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'gestion' => 'integer',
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

    // Destinatario cuando es una entidad
    public function entidad(): BelongsTo
    {
        return $this->belongsTo(Entidad::class);
    }

    // Destinatario cuando es un empleado de la empresa
    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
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

    // Siguiente número libre del tipo en la gestión (cada año y cada tipo empiezan en 1)
    public static function siguienteNumero(string $cf3j_tipo, int $cf3j_gestion): int
    {
        return (int) static::query()
            ->where('tipo_comprobante', $cf3j_tipo)
            ->where('gestion', $cf3j_gestion)
            ->max('numero_correlativo') + 1;
    }

    // Número de documento [código del tipo]-[correlativo]: el ingreso 1 es 1-0000001
    public static function formatearNumero(string $cf3j_tipo, int $cf3j_correlativo): string
    {
        return self::CODIGOS_TIPO[$cf3j_tipo].'-'.str_pad((string) $cf3j_correlativo, self::DIGITOS_NUMERO, '0', STR_PAD_LEFT);
    }

    // Lee un número de documento escrito ("2-15" o "2-0000015") como tipo y correlativo; null si no lo es
    public static function leerNumero(string $cf3j_texto): ?array
    {
        if (! preg_match('/^([1-9])-(\d{1,9})$/', $cf3j_texto, $cf3j_partes)) {
            return null;
        }

        $cf3j_tipo = array_search((int) $cf3j_partes[1], self::CODIGOS_TIPO, true);

        return $cf3j_tipo === false ? null : ['tipo_comprobante' => $cf3j_tipo, 'numero_correlativo' => (int) $cf3j_partes[2]];
    }

    // Número de documento de este comprobante: 1-0000001
    public function numeroFormateado(): string
    {
        return self::formatearNumero($this->tipo_comprobante, $this->numero_correlativo);
    }

    // Etiqueta del tipo y número: "Comprobante de ingreso N° 1-0000001"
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

    // Se edita o se anula solo si está vigente y el sistema sigue en el mes de su fecha
    public function esModificable(): bool
    {
        return ! $this->esAnulado() && $this->fecha->isSameMonth(now());
    }

    // Motivo por el que no se puede editar ni anular (null si se puede)
    public function motivoNoModificable(): ?string
    {
        return match (true) {
            $this->esAnulado() => 'El comprobante está anulado: no se puede modificar.',
            ! $this->fecha->isSameMonth(now()) => 'Solo se puede modificar dentro del mes de su fecha ('.mb_strtolower(self::MESES[$this->fecha->month]).' de '.$this->fecha->year.').',
            default => null,
        };
    }

    // Tipo de destinatario: 'entidad' o 'empleado'
    public function tipoDestinatario(): string
    {
        return $this->empleado_id ? 'empleado' : 'entidad';
    }

    // Nombre y documento del destinatario (entidad o empleado)
    public function destinatario(): array
    {
        if ($this->empleado_id) {
            return [
                'tipo' => 'empleado',
                'id' => $this->empleado_id,
                'nombre' => $this->empleado?->nombre_completo,
                'documento' => $this->empleado?->ci,
                'detalle' => 'Empleado'.($this->empleado?->cargo ? ' · '.$this->empleado->cargo : ''),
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
