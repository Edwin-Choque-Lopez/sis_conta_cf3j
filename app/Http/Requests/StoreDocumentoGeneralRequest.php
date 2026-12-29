<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use App\Http\Requests\Concerns\PideConfirmacion;
use App\Models\DocumentoGeneral;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Validación al subir un documento general; lo obligatorio de cada tipo sale de DocumentoGeneral::TIPOS
class StoreDocumentoGeneralRequest extends FormRequest
{
    use NormalizaTextos, PideConfirmacion;

    // Número o código: letras, números, espacios y . - / _ °
    public const NUMERO = '/^[\pL\pN\s.\-\/_°]+$/u';

    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Limpia los textos, quita lo que el tipo no pide y los datos adicionales sin valor
    protected function prepareForValidation(): void
    {
        $this->limpiarCampos(['titulo', 'numero', 'relacionado', 'descripcion']);

        if (is_string($this->input('numero'))) {
            $this->merge(['numero' => mb_strtoupper($this->input('numero'))]);
        }

        if ($cf3j_tipo = $this->tipoElegido()) {
            foreach (DocumentoGeneral::CAMPOS_POR_TIPO as $cf3j_campo) {
                if ($cf3j_tipo[$cf3j_campo] === null) {
                    $this->merge([$cf3j_campo => null]);
                }
            }
        }

        // Sin filas el navegador no envía el campo: cuenta como lista vacía
        $cf3j_datos = $this->input('datos_adicionales') ?? [];
        if (is_array($cf3j_datos)) {
            $this->merge(['datos_adicionales' => collect($cf3j_datos)
                ->map(fn ($cf3j_fila) => is_array($cf3j_fila) ? [
                    'dato' => $this->textoLimpio($cf3j_fila['dato'] ?? null),
                    'valor' => $this->textoLimpio($cf3j_fila['valor'] ?? null),
                ] : $cf3j_fila)
                ->reject(fn ($cf3j_fila) => is_array($cf3j_fila) && in_array($cf3j_fila['valor'], [null, ''], true))
                ->values()->all()]);
        }
    }

    // Reglas de cada campo
    public function rules(): array
    {
        return [
            'tipo' => ['required', 'string', Rule::in(array_keys(DocumentoGeneral::TIPOS))],
            'titulo' => ['required', 'string', 'max:150', 'regex:'.self::TEXTO_DESCRIPTIVO],
            'numero' => [$this->segunTipo('numero'), 'string', 'max:50', 'regex:'.self::NUMERO],
            'fecha_documento' => [$this->segunTipo('fecha_documento'), 'date_format:Y-m-d', 'after_or_equal:1950-01-01', 'before_or_equal:'.now()->addYear()->toDateString()],
            'relacionado' => [$this->segunTipo('relacionado'), 'string', 'max:150', 'regex:'.self::TEXTO_DESCRIPTIVO],
            'descripcion' => ['nullable', 'string', 'max:300', 'regex:'.self::TEXTO_DESCRIPTIVO],
            'datos_adicionales' => ['present', 'array', 'max:'.DocumentoGeneral::MAX_DATOS],
            'datos_adicionales.*' => ['array:dato,valor'],
            'datos_adicionales.*.dato' => ['required', 'string', 'max:40', 'distinct:ignore_case', 'regex:'.self::TEXTO_DESCRIPTIVO],
            'datos_adicionales.*.valor' => ['required', 'string', 'max:150', 'regex:'.self::TEXTO_DESCRIPTIVO],
            'archivo' => [$this->reglaArchivo(), 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.DocumentoGeneral::MAX_KB],
        ];
    }

    // Avisa si ya hay otro documento del mismo tipo con ese número (puede ser una versión nueva)
    public function after(): array
    {
        return [
            fn (Validator $cf3j_validador) => $this->pedirConfirmacion($cf3j_validador, fn () => $this->avisoRepetido()),
        ];
    }

    // Mensajes propios
    public function messages(): array
    {
        $cf3j_signos = 'Solo se permiten letras, números, espacios y los signos '.self::SIGNOS_DESCRIPTIVOS;

        return [
            'tipo.required' => 'Elija el tipo de documento.',
            'tipo.in' => 'Elija un tipo de documento de la lista.',
            'titulo.regex' => $cf3j_signos,
            'relacionado.regex' => $cf3j_signos,
            'descripcion.regex' => $cf3j_signos,
            'numero.regex' => 'Solo se permiten letras, números, espacios y los signos . - / _ °',
            'fecha_documento.date_format' => 'Escriba una fecha válida.',
            'fecha_documento.after_or_equal' => 'Revise el año de la fecha: no puede ser anterior a 1950.',
            'fecha_documento.before_or_equal' => 'Revise el año de la fecha: está a más de un año de hoy.',
            'datos_adicionales.max' => 'Se pueden agregar hasta '.DocumentoGeneral::MAX_DATOS.' datos adicionales.',
            'datos_adicionales.*.dato.required' => 'Escriba el nombre del dato.',
            'datos_adicionales.*.dato.distinct' => 'Este dato está repetido.',
            'datos_adicionales.*.dato.regex' => $cf3j_signos,
            'datos_adicionales.*.valor.regex' => $cf3j_signos,
            'archivo.required' => 'Elija el PDF del documento.',
            'archivo.file' => 'No se pudo recibir el archivo; vuelva a intentarlo.',
            'archivo.uploaded' => 'No se pudo subir el archivo: puede superar el tamaño que acepta el servidor.',
            'archivo.mimes' => 'El documento debe ser un archivo PDF.',
            'archivo.mimetypes' => 'El documento debe ser un archivo PDF.',
            'archivo.max' => 'El PDF no puede pesar más de '.(DocumentoGeneral::MAX_KB / 1024).' MB.',
        ];
    }

    // Nombres de los campos en los mensajes: los mismos que ve el usuario según el tipo
    public function attributes(): array
    {
        $cf3j_tipo = $this->tipoElegido();

        return [
            'titulo' => 'título',
            'descripcion' => 'descripción',
            'numero' => $cf3j_tipo['numero']['etiqueta'] ?? 'número',
            'fecha_documento' => $cf3j_tipo['fecha_documento']['etiqueta'] ?? 'fecha',
            'relacionado' => $cf3j_tipo['relacionado']['etiqueta'] ?? 'persona o empresa',
            'datos_adicionales.*.dato' => 'dato',
            'datos_adicionales.*.valor' => 'valor',
        ];
    }

    // El PDF es obligatorio al subir
    protected function reglaArchivo(): string
    {
        return 'required';
    }

    // Texto del aviso de número repetido; null si no hay otro
    protected function avisoRepetido(): ?string
    {
        if ($this->input('numero') === null) {
            return null;
        }

        $cf3j_otros = DocumentoGeneral::query()
            ->where('tipo', $this->input('tipo'))
            ->where('numero', $this->input('numero'))
            ->when($this->route('documento'), fn ($cf3j_consulta, $cf3j_actual) => $cf3j_consulta->whereKeyNot($cf3j_actual->id))
            ->orderByDesc('id')->get();

        if ($cf3j_otros->isEmpty()) {
            return null;
        }

        // El título se dice solo si el usuario puede ver ese documento
        $cf3j_visible = $cf3j_otros->first(fn (DocumentoGeneral $cf3j_otro) => $cf3j_otro->puedeVerlo($this->user()));

        return "Ya existe un documento del tipo {$this->tipoElegido()['nombre']} con el número {$this->input('numero')}"
            .($cf3j_visible ? ": «{$cf3j_visible->titulo}»" : '').'. ¿Desea guardarlo de todos modos?';
    }

    // Configuración del tipo elegido; null si no es válido
    private function tipoElegido(): ?array
    {
        $cf3j_tipo = $this->input('tipo');

        return is_string($cf3j_tipo) ? DocumentoGeneral::TIPOS[$cf3j_tipo] ?? null : null;
    }

    // Obligatorio u opcional según el tipo
    private function segunTipo(string $cf3j_campo): string
    {
        return ($this->tipoElegido()[$cf3j_campo]['obligatorio'] ?? false) ? 'required' : 'nullable';
    }
}
