<?php

namespace App\Models;

use App\Support\Montos;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

// Comprobante contable (cabecera); sus líneas de debe y haber están en detalle_comprobantes. No se borra: se anula
#[Table('comprobantes', timestamps: false)]
#[Fillable(['tipo_comprobante', 'clase_asiento', 'fecha', 'gestion', 'mes', 'numero_correlativo', 'entidad_id', 'personal_id', 'usuario_id',
    'moneda', 'tipo_cambio', 'glosa_general', 'numero_documento', 'tipo_documento', 'estado', 'motivo_anulacion', 'anulado_por', 'anulado_en'])]
class Comprobante extends Model
{
    // Tipos de comprobante: valor guardado => etiqueta (1 ingreso, 2 egreso, 3 traspaso)
    public const TIPOS = [
        'INGRESO' => 'Comprobante de ingreso',
        'EGRESO' => 'Comprobante de egreso',
        'TRASPASO' => 'Comprobante de traspaso',
    ];

    // Clase de asiento: valor guardado => etiqueta; los reportes de resultados y saldos no toman en cuenta los de cierre
    public const CLASES_ASIENTO = [
        'NORMAL' => 'Normal',
        'APERTURA' => 'Apertura',
        'AJUSTE' => 'Ajuste',
        'CIERRE' => 'Cierre',
    ];

    public const CLASE_NORMAL = 'NORMAL';

    // Moneda en la que se registra: la empresa opera solo en bolivianos
    public const MONEDA = 'BOB';

    // Etiqueta de cada moneda; los dólares solo por si quedara algún comprobante antiguo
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

    // Número de cheque: hasta 8 dígitos
    public const MAX_CHEQUE = 8;

    // Número de recibo o de banco: hasta 15 letras, números o guiones
    public const MAX_DOCUMENTO = 15;

    // Documento de respaldo (igual en los tres tipos): valor guardado => etiqueta; el primero es el de por defecto
    public const TIPOS_DOCUMENTO = [
        'CHEQUE' => 'Cheque',
        'RECIBO' => 'Recibo',
        'BANCO' => 'Banco',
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
    public const ERROR_NUMERO_OCUPADO = 'Ese número ya lo tiene otro comprobante vigente del mismo tipo y mes: solo se repite el de uno anulado. Escriba otro o deje el campo vacío.';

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
            'tipo_cambio' => $this->tipo_cambio,
            'glosa_general' => $this->glosa_general,
            'numero_documento' => $this->numero_documento,
            'tipo_documento' => $this->tipo_documento,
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

    // Primera fecha aceptada al registrar: el 1 de diciembre de la gestión anterior mientras siga abierta (asientos de cierre);
    // si ya se cerró, el 1 de enero de la gestión en curso
    public static function fechaMinima(): string
    {
        if (self::registraEnGestionAnterior()) {
            return Carbon::create(Gestion::anioAnterior(), Gestion::MES_REGISTRO_ANTERIOR, 1)->toDateString();
        }

        return now()->startOfYear()->toDateString();
    }

    // ¿Todavía se registran comprobantes de diciembre de la gestión anterior? (solo mientras esté abierta)
    public static function registraEnGestionAnterior(): bool
    {
        return ! Gestion::estaCerrada(Gestion::anioAnterior());
    }

    // Última fecha aceptada: hoy más el margen, sin pasar a la gestión siguiente
    public static function fechaMaxima(): string
    {
        return now()->addDays(self::DIAS_MARGEN)->min(now()->endOfYear())->toDateString();
    }

    // Siguiente correlativo del tipo en el mes de la gestión, contando anulados (cada tipo y cada mes empiezan en 1)
    public static function siguienteNumero(string $cf3j_tipo, int $cf3j_gestion, int $cf3j_mes): int
    {
        return (int) static::query()
            ->where('tipo_comprobante', $cf3j_tipo)
            ->where('gestion', $cf3j_gestion)
            ->where('mes', $cf3j_mes)
            ->max('numero_correlativo') + 1;
    }

    // ¿Otro comprobante vigente del tipo y mes ya tiene ese correlativo? (el de un anulado se puede repetir; $cf3j_ignorar: el que se edita)
    public static function numeroOcupado(string $cf3j_tipo, int $cf3j_gestion, int $cf3j_mes, int $cf3j_correlativo, ?int $cf3j_ignorar = null): bool
    {
        return static::query()
            ->where('tipo_comprobante', $cf3j_tipo)
            ->where('gestion', $cf3j_gestion)
            ->where('mes', $cf3j_mes)
            ->where('numero_correlativo', $cf3j_correlativo)
            ->where('estado', self::ESTADO_VIGENTE)
            ->when($cf3j_ignorar, fn ($cf3j_consulta) => $cf3j_consulta->whereKeyNot($cf3j_ignorar))
            ->exists();
    }

    // Vigentes del tipo y mes que limitan la fecha de un correlativo: el más reciente con número menor y el más antiguo con número mayor
    public static function limitesOrden(string $cf3j_tipo, int $cf3j_gestion, int $cf3j_mes, int $cf3j_correlativo, ?int $cf3j_ignorar = null): array
    {
        $cf3j_vigentes = fn () => static::query()
            ->where('tipo_comprobante', $cf3j_tipo)
            ->where('gestion', $cf3j_gestion)
            ->where('mes', $cf3j_mes)
            ->where('estado', self::ESTADO_VIGENTE)
            ->when($cf3j_ignorar, fn ($cf3j_consulta) => $cf3j_consulta->whereKeyNot($cf3j_ignorar));

        return [
            'anterior' => $cf3j_vigentes()->where('numero_correlativo', '<', $cf3j_correlativo)
                ->orderByDesc('fecha')->orderByDesc('numero_correlativo')->first(),
            'siguiente' => $cf3j_vigentes()->where('numero_correlativo', '>', $cf3j_correlativo)
                ->orderBy('fecha')->orderBy('numero_correlativo')->first(),
        ];
    }

    // Error si la fecha rompe el orden cronológico de los números del tipo y mes (la misma fecha sí se admite); null si lo respeta
    public static function errorOrden(string $cf3j_tipo, Carbon $cf3j_fecha, int $cf3j_correlativo, ?int $cf3j_ignorar = null): ?string
    {
        ['anterior' => $cf3j_anterior, 'siguiente' => $cf3j_siguiente] = self::limitesOrden($cf3j_tipo, $cf3j_fecha->year, $cf3j_fecha->month, $cf3j_correlativo, $cf3j_ignorar);
        $cf3j_dia = $cf3j_fecha->toDateString();
        $cf3j_nombre = mb_strtolower($cf3j_tipo);
        $cf3j_numero = self::formatearNumero($cf3j_tipo, $cf3j_fecha->month, $cf3j_correlativo);

        return match (true) {
            $cf3j_anterior && $cf3j_dia < $cf3j_anterior->fecha->toDateString() => "El {$cf3j_nombre} {$cf3j_anterior->numeroFormateado()} es del {$cf3j_anterior->fecha->format('d/m/Y')}: el {$cf3j_numero} no puede tener una fecha anterior. Cambie la fecha o escriba un número libre que respete el orden.",
            $cf3j_siguiente && $cf3j_dia > $cf3j_siguiente->fecha->toDateString() => "El {$cf3j_nombre} {$cf3j_siguiente->numeroFormateado()} es del {$cf3j_siguiente->fecha->format('d/m/Y')}: el {$cf3j_numero} no puede tener una fecha posterior. Cambie la fecha o escriba un número libre que respete el orden.",
            default => null,
        };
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

    // ¿La edición cambia la fecha o el número? Si no, uno que ya estaba desordenado puede corregir sus otros datos
    public function cambiaOrden(Carbon $cf3j_fecha, int $cf3j_correlativo): bool
    {
        return $this->fecha->toDateString() !== $cf3j_fecha->toDateString() || $this->numero_correlativo !== $cf3j_correlativo;
    }

    // Número de documento de este comprobante: 1-070001
    public function numeroFormateado(): string
    {
        return self::formatearNumero($this->tipo_comprobante, $this->mes, $this->numero_correlativo);
    }

    // Egresos vigentes de las gestiones visibles que ya usan el cheque (0123 y 123 son el mismo; $cf3j_ignorar: el que se edita)
    public static function egresosConCheque(string $cf3j_numero, ?int $cf3j_ignorar = null): Builder
    {
        $cf3j_sinCeros = ltrim($cf3j_numero, '0') ?: '0';

        return static::query()
            ->where('tipo_comprobante', 'EGRESO')
            ->where('estado', self::ESTADO_VIGENTE)
            ->whereIn('gestion', Gestion::aniosVisibles())
            ->where('tipo_documento', 'CHEQUE')
            ->whereIn('numero_documento', array_map(
                fn (int $cf3j_largo) => str_pad($cf3j_sinCeros, $cf3j_largo, '0', STR_PAD_LEFT),
                range(strlen($cf3j_sinCeros), max(self::MAX_CHEQUE, strlen($cf3j_sinCeros))),
            ))
            ->when($cf3j_ignorar, fn ($cf3j_consulta) => $cf3j_consulta->whereKeyNot($cf3j_ignorar))
            ->orderByDesc('fecha')
            ->orderByDesc('id');
    }

    // Aviso si el cheque ya está en otro egreso vigente; null si no. No se rechaza: el sistema no guarda de qué banco es
    public static function avisoChequeRepetido(string $cf3j_numero, ?int $cf3j_ignorar = null): ?string
    {
        $cf3j_egresos = self::egresosConCheque($cf3j_numero, $cf3j_ignorar)->get(['id', 'tipo_comprobante', 'mes', 'numero_correlativo', 'fecha']);

        if ($cf3j_egresos->isEmpty()) {
            return null;
        }

        // Se nombran hasta tres; del resto, solo cuántos son
        $cf3j_lista = $cf3j_egresos->take(3)
            ->map(fn (self $cf3j_egreso) => $cf3j_egreso->numeroFormateado().' ('.$cf3j_egreso->fecha->format('d/m/Y').')')
            ->implode(', ');
        $cf3j_resto = $cf3j_egresos->count() - 3;

        return "El cheque {$cf3j_numero} ya está en ".($cf3j_egresos->count() === 1 ? 'el egreso ' : 'los egresos ').$cf3j_lista
            .($cf3j_resto > 0 ? " y {$cf3j_resto} más" : '').'. Continúe solo si es otro cheque (por ejemplo, de otro banco).';
    }

    // Aviso al renombrar algo que ya sale en comprobantes (entidad, personal o cuenta); null si no está en ninguno
    public static function avisoCambioNombre(Builder $cf3j_comprobantes): ?string
    {
        $cf3j_porGestion = $cf3j_comprobantes->toBase()
            ->selectRaw('gestion, count(*) as total')
            ->groupBy('gestion')
            ->pluck('total', 'gestion');
        $cf3j_total = (int) $cf3j_porGestion->sum();

        if ($cf3j_total === 0) {
            return null;
        }

        $cf3j_cerradas = Gestion::query()->where('estado', Gestion::ESTADO_CERRADA)->pluck('anio')->all();
        $cf3j_enCerradas = (int) $cf3j_porGestion->only($cf3j_cerradas)->sum();

        return "El nombre nuevo se verá en {$cf3j_total} ".($cf3j_total === 1 ? 'comprobante ya registrado' : 'comprobantes ya registrados')
            .($cf3j_enCerradas > 0 ? ", {$cf3j_enCerradas} de una gestión cerrada" : '')
            .'. Los escaneados firmados conservan el nombre anterior.';
    }

    // Nombre del número de respaldo según su tipo: N° de cheque, N° de recibo o N° de banco
    public static function etiquetaDocumento(?string $cf3j_tipoDocumento): string
    {
        return 'N° de '.mb_strtolower(self::TIPOS_DOCUMENTO[$cf3j_tipoDocumento ?? ''] ?? 'documento');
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

    // ¿Es de una gestión visible (la del año en curso o la anterior)? Los más antiguos no se ven desde el sistema
    public function esDeGestionVisible(): bool
    {
        return Gestion::esVisible($this->gestion);
    }

    // ¿Su gestión está cerrada? Entonces solo se consulta (ficha, PDF y escaneados)
    public function esDeGestionCerrada(): bool
    {
        return Gestion::estaCerrada($this->gestion);
    }

    // Se edita o se anula solo si está vigente y su gestión es visible y está abierta (también los de meses anteriores)
    public function esModificable(): bool
    {
        return $this->motivoNoModificable() === null;
    }

    // Motivo por el que no se puede editar ni anular (null si se puede)
    public function motivoNoModificable(): ?string
    {
        return match (true) {
            $this->esAnulado() => 'El comprobante está anulado: no se puede modificar.',
            ! $this->esDeGestionVisible() => 'Solo se modifican los comprobantes de la gestión en curso y de la anterior.',
            $this->esDeGestionCerrada() => Gestion::errorCerrada($this->gestion),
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
                'tipo_documento' => 'C.I.',
                'detalle' => 'Personal'.($this->personal?->cargo ? ' · '.$this->personal->cargo : ''),
            ];
        }

        return [
            'tipo' => 'entidad',
            'id' => $this->entidad_id,
            'nombre' => $this->entidad?->razon_social,
            'documento' => $this->entidad?->nit_ci,
            'tipo_documento' => $this->entidad?->tipo_documento === 'NIT' ? 'NIT' : 'C.I.',
            'detalle' => 'Entidad · '.(Entidad::TIPOS_ENTIDAD[$this->entidad?->tipo_entidad] ?? ''),
        ];
    }

    // Total del debe en centavos (igual al del haber en un comprobante cuadrado)
    public function totalCentavos(): int
    {
        return $this->detalles->sum(fn (DetalleComprobante $cf3j_detalle) => Montos::aCentavos($cf3j_detalle->debe));
    }
}
