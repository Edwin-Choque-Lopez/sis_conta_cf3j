<?php

namespace App\Models;

use App\Support\Busqueda;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

// Documento institucional en PDF (contrato, solicitud, reglamento...) con los datos para encontrarlo
#[Table('documentos_generales', timestamps: false)]
#[Fillable(['usuario_id', 'tipo', 'codigo', 'referencia', 'razon_social', 'ruta_archivo', 'subido_en'])]
class DocumentoGeneral extends Model
{
    // Lista única de tipos de documentos, con los campos que cada tipo requiere y su etiqueta para mostrar en el formulario
    public const TIPOS = [
        'CONTRATO' => [
            'nombre' => 'Contrato',
            'codigo' => ['etiqueta' => 'Código', 'obligatorio' => false],
            'referencia' => ['etiqueta' => 'Referencia', 'obligatorio' => true],
            'razon_social' => ['etiqueta' => 'Razón social', 'obligatorio' => true],
        ],
        'ORDEN_SERVICIO' => [
            'nombre' => 'Orden de servicio',
            'codigo' => ['etiqueta' => 'Código', 'obligatorio' => false],
            'referencia' => ['etiqueta' => 'Referencia', 'obligatorio' => false],
            'razon_social' => ['etiqueta' => 'Razón social', 'obligatorio' => true],
        ],
        'SOLICITUD_GERENCIA' => [
            'nombre' => 'Solicitud a gerencia',
            'codigo' => ['etiqueta' => 'Código', 'obligatorio' => false],
            'referencia' => ['etiqueta' => 'Referencia', 'obligatorio' => true],
            'razon_social' => ['etiqueta' => 'Razón social', 'obligatorio' => true],
        ],
        'SOLICITUD_CONTABILIDAD' => [
            'nombre' => 'Solicitud a contabilidad',
            'codigo' => ['etiqueta' => 'Código', 'obligatorio' => false],
            'referencia' => ['etiqueta' => 'Referencia', 'obligatorio' => true],
            'razon_social' => ['etiqueta' => 'Razón social', 'obligatorio' => true],
        ],
    ];

    // Campos que cada tipo configura en TIPOS
    public const CAMPOS_POR_TIPO = ['codigo', 'referencia', 'razon_social'];

    // Código: letras, números, guiones y barras inclinadas, sin espacios. La columna admite 50, por si se amplía
    public const MAX_CODIGO = 15;

    public const CODIGO = '/^(?=.*[A-ZÑ0-9])[A-ZÑ0-9\-\/]+$/u';

    // Largo máximo de la referencia y de la razón social (el de sus columnas)
    public const MAX_REFERENCIA = 150;

    public const MAX_RAZON_SOCIAL = 150;

    // Disco privado (storage/app/private) y carpeta
    public const DISCO = 'local';

    public const CARPETA = 'documentos_generales';

    // Tamaño máximo del PDF en kilobytes (10 MB)
    public const MAX_KB = 10240;

    protected function casts(): array
    {
        return [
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

    // Texto con el que se reconoce: la referencia o, si no tiene, el tipo con su código o su razón social
    public function titulo(): string
    {
        return $this->referencia ?? $this->nombreTipo().' '.($this->codigo ?? $this->razon_social);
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
            $cf3j_consulta->whereRaw(Busqueda::condicion('texto_busqueda'), [Busqueda::patron($cf3j_palabra)]);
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
        return self::normalizar(implode(' ', array_filter([$this->nombreTipo(), $this->codigo, $this->referencia, $this->razon_social])));
    }
}
