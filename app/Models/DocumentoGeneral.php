<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

// Documento institucional en PDF (contrato, solicitud, reglamento...) con los datos para encontrarlo
#[Table('documentos_generales', timestamps: false)]
#[Fillable(['usuario_id', 'tipo', 'titulo', 'numero', 'fecha_documento', 'relacionado', 'descripcion', 'datos_adicionales', 'ruta_archivo', 'subido_en'])]
class DocumentoGeneral extends Model
{
    // Lista única de tipos: para agregar uno basta con añadir aquí su bloque (la clave se guarda en la tabla: no la cambie si ya se usó)
    // numero, fecha_documento y relacionado: su etiqueta en pantalla y si es obligatorio; null = ese tipo no lo pide
    // sugeridos: datos adicionales que se ofrecen al elegir el tipo, siempre opcionales
    public const TIPOS = [
        'CONTRATO' => [
            'nombre' => 'Contrato',
            'numero' => ['etiqueta' => 'N° de contrato', 'obligatorio' => true],
            'fecha_documento' => ['etiqueta' => 'Fecha de firma', 'obligatorio' => true],
            'relacionado' => ['etiqueta' => 'Suscrito con', 'obligatorio' => true],
            'sugeridos' => ['Vigencia', 'Monto'],
        ],
        'ORDEN_SERVICIO' => [
            'nombre' => 'Orden de servicio',
            'numero' => ['etiqueta' => 'N° de solicitud', 'obligatorio' => true],
            'fecha_documento' => ['etiqueta' => 'Fecha de la solicitud', 'obligatorio' => true],
            'relacionado' => ['etiqueta' => 'Solicitante', 'obligatorio' => true],
            'sugeridos' => ['Área'],
        ],
        'SOLICITUD' => [
            'nombre' => 'Solicitud',
            'numero' => ['etiqueta' => 'N° de solicitud', 'obligatorio' => true],
            'fecha_documento' => ['etiqueta' => 'Fecha de la solicitud', 'obligatorio' => true],
            'relacionado' => ['etiqueta' => 'Solicitante', 'obligatorio' => true],
            'sugeridos' => ['Área'],
        ],
        'MEMORANDUM' => [
            'nombre' => 'Memorándum',
            'numero' => ['etiqueta' => 'N° de memorándum', 'obligatorio' => true],
            'fecha_documento' => ['etiqueta' => 'Fecha', 'obligatorio' => true],
            'relacionado' => ['etiqueta' => 'Dirigido a', 'obligatorio' => true],
            'sugeridos' => ['Asunto'],
        ],
        'COTIZACION' => [
            'nombre' => 'Cotización',
            'numero' => ['etiqueta' => 'N° de cotización', 'obligatorio' => false],
            'fecha_documento' => ['etiqueta' => 'Fecha de la cotización', 'obligatorio' => true],
            'relacionado' => ['etiqueta' => 'Proveedor', 'obligatorio' => true],
            'sugeridos' => ['Monto', 'Validez'],
        ],
        'REGLAMENTO' => [
            'nombre' => 'Reglamento interno',
            'numero' => ['etiqueta' => 'Código', 'obligatorio' => false],
            'fecha_documento' => ['etiqueta' => 'Fecha de aprobación', 'obligatorio' => true],
            'relacionado' => null,
            'sugeridos' => ['Versión'],
        ],
        'MANUAL' => [
            'nombre' => 'Manual',
            'numero' => ['etiqueta' => 'Código', 'obligatorio' => false],
            'fecha_documento' => ['etiqueta' => 'Fecha del documento', 'obligatorio' => false],
            'relacionado' => null,
            'sugeridos' => ['Versión'],
        ],
        'OTRO' => [
            'nombre' => 'Otro',
            'numero' => ['etiqueta' => 'Número o código', 'obligatorio' => false],
            'fecha_documento' => ['etiqueta' => 'Fecha del documento', 'obligatorio' => false],
            'relacionado' => ['etiqueta' => 'Persona o empresa', 'obligatorio' => false],
            'sugeridos' => [],
        ],
    ];

    // Campos que cada tipo configura en TIPOS
    public const CAMPOS_POR_TIPO = ['numero', 'fecha_documento', 'relacionado'];

    // Cantidad máxima de datos adicionales
    public const MAX_DATOS = 10;

    // Disco privado (storage/app/private) y carpeta
    public const DISCO = 'local';

    public const CARPETA = 'documentos_generales';

    // Tamaño máximo del PDF en kilobytes (10 MB)
    public const MAX_KB = 10240;

    protected function casts(): array
    {
        return [
            'fecha_documento' => 'date:Y-m-d',
            'datos_adicionales' => 'array',
            'subido_en' => 'datetime',
        ];
    }

    // El texto de búsqueda se arma siempre al guardar, para que nunca quede distinto de los datos
    protected static function booted(): void
    {
        static::saving(function (DocumentoGeneral $cf3j_documento) {
            $cf3j_documento->texto_busqueda = $cf3j_documento->armarTextoBusqueda();
        });
    }

    // Usuario que lo subió
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    // Nombre visible del tipo
    public function nombreTipo(): string
    {
        return self::TIPOS[$this->tipo]['nombre'] ?? $this->tipo;
    }

    // ¿Puede verlo? Quien lo subió o quien tiene el permiso de ver todos
    public function puedeVerlo(Usuario $cf3j_usuario): bool
    {
        return $this->usuario_id === $cf3j_usuario->id || $cf3j_usuario->can('documentos_generales.ver_todos');
    }

    // ¿Puede editarlo o eliminarlo? Solo quien lo subió o el súper administrador (además del permiso de cada acción)
    public function puedeAdministrarlo(Usuario $cf3j_usuario): bool
    {
        return $this->usuario_id === $cf3j_usuario->id || $cf3j_usuario->esSuperAdministrador();
    }

    // Documentos que el usuario puede ver
    public function scopeVisiblesPara(Builder $cf3j_consulta, Usuario $cf3j_usuario): void
    {
        if (! $cf3j_usuario->can('documentos_generales.ver_todos')) {
            $cf3j_consulta->where('usuario_id', $cf3j_usuario->id);
        }
    }

    // Documentos que contienen todas las palabras, en cualquier dato y orden
    public function scopeBuscar(Builder $cf3j_consulta, string $cf3j_texto): void
    {
        $cf3j_palabras = array_slice(array_unique(array_filter(explode(' ', self::normalizar($cf3j_texto)), fn ($cf3j_palabra) => $cf3j_palabra !== '')), 0, 10);

        foreach ($cf3j_palabras as $cf3j_palabra) {
            // % y _ se buscan como texto; "!" sirve de escape en MariaDB y en SQLite
            $cf3j_consulta->whereRaw("texto_busqueda like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cf3j_palabra).'%']);
        }
    }

    // Texto sin tildes, en minúsculas y con un solo espacio entre palabras
    public static function normalizar(string $cf3j_texto): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii($cf3j_texto))));
    }

    // Todos los datos del documento en un solo texto
    private function armarTextoBusqueda(): string
    {
        return self::normalizar(implode(' ', array_filter([
            $this->nombreTipo(),
            $this->titulo,
            $this->numero,
            $this->relacionado,
            $this->fecha_documento?->format('d/m/Y'),
            $this->descripcion,
            ...array_map(fn (array $cf3j_dato) => "{$cf3j_dato['dato']} {$cf3j_dato['valor']}", $this->datos_adicionales ?? []),
        ])));
    }
}
