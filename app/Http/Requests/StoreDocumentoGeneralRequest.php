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

    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Limpia los textos, pasa a mayúsculas el código y la razón social, y quita lo que el tipo no pide
    protected function prepareForValidation(): void
    {
        $this->limpiarCampos(DocumentoGeneral::CAMPOS_POR_TIPO);

        foreach (['codigo', 'razon_social'] as $cf3j_campo) {
            if (is_string($this->input($cf3j_campo))) {
                $this->merge([$cf3j_campo => mb_strtoupper($this->input($cf3j_campo))]);
            }
        }

        if ($cf3j_tipo = $this->tipoElegido()) {
            foreach (DocumentoGeneral::CAMPOS_POR_TIPO as $cf3j_campo) {
                if ($cf3j_tipo[$cf3j_campo] === null) {
                    $this->merge([$cf3j_campo => null]);
                }
            }
        }
    }

    // Reglas de cada campo
    public function rules(): array
    {
        return [
            'tipo' => ['required', 'string', Rule::in(array_keys(DocumentoGeneral::TIPOS))],
            'codigo' => [$this->segunTipo('codigo'), 'string', 'max:'.DocumentoGeneral::MAX_CODIGO, 'regex:'.DocumentoGeneral::CODIGO],
            'referencia' => [$this->segunTipo('referencia'), 'string', 'max:'.DocumentoGeneral::MAX_REFERENCIA, 'regex:'.self::TEXTO_DESCRIPTIVO],
            'razon_social' => [$this->segunTipo('razon_social'), 'string', 'max:'.DocumentoGeneral::MAX_RAZON_SOCIAL, 'regex:'.self::TEXTO_DESCRIPTIVO],
            'archivo' => [$this->reglaArchivo(), 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.DocumentoGeneral::MAX_KB],
        ];
    }

    // Avisa si ya hay otro documento del mismo tipo con ese código (puede ser una versión nueva)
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
            'codigo.regex' => 'El código solo admite letras, números, guiones y barras inclinadas (/), sin espacios.',
            'referencia.regex' => $cf3j_signos,
            'razon_social.regex' => $cf3j_signos,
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
            'codigo' => mb_strtolower($cf3j_tipo['codigo']['etiqueta'] ?? 'código'),
            'referencia' => mb_strtolower($cf3j_tipo['referencia']['etiqueta'] ?? 'referencia'),
            'razon_social' => mb_strtolower($cf3j_tipo['razon_social']['etiqueta'] ?? 'razón social'),
        ];
    }

    // El PDF es obligatorio al subir
    protected function reglaArchivo(): string
    {
        return 'required';
    }

    // Texto del aviso de código repetido; null si no hay otro
    protected function avisoRepetido(): ?string
    {
        if ($this->input('codigo') === null) {
            return null;
        }

        $cf3j_otros = DocumentoGeneral::query()
            ->where('tipo', $this->input('tipo'))
            ->where('codigo', $this->input('codigo'))
            ->when($this->route('documento'), fn ($cf3j_consulta, $cf3j_actual) => $cf3j_consulta->whereKeyNot($cf3j_actual->id))
            ->orderByDesc('id')->get();

        if ($cf3j_otros->isEmpty()) {
            return null;
        }

        // El otro documento se nombra solo si el usuario puede ver ese documento
        $cf3j_visible = $cf3j_otros->first(fn (DocumentoGeneral $cf3j_otro) => $cf3j_otro->puedeVerlo($this->user()));

        return "Ya existe un documento del tipo {$this->tipoElegido()['nombre']} con el código {$this->input('codigo')}"
            .($cf3j_visible ? ": «{$cf3j_visible->titulo()}»" : '').'. ¿Desea guardarlo de todos modos?';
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
