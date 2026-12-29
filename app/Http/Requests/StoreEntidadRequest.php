<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use App\Models\Entidad;
use App\Models\Personal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Validación al registrar una entidad (UpdateEntidadRequest reutiliza estas reglas)
class StoreEntidadRequest extends FormRequest
{
    use NormalizaTextos;

    // NIT: solo dígitos, de 8 a 15 (el CI usa NormalizaTextos::CI)
    public const NIT = '/^\d{8,15}$/';

    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Limpia espacios; nombre en mayúsculas, NIT/CI sin espacios y el documento fijo de persona y empresa
    protected function prepareForValidation(): void
    {
        $this->limpiarCampos(['razon_social', 'nit_ci']);

        if (is_string($this->input('razon_social'))) {
            $this->merge(['razon_social' => mb_strtoupper($this->input('razon_social'))]);
        }

        // Persona siempre CI y empresa siempre NIT, aunque se envíe otro documento
        $cf3j_tipoEntidad = $this->input('tipo_entidad');
        if (is_string($cf3j_tipoEntidad) && isset(Entidad::DOCUMENTO_POR_TIPO[$cf3j_tipoEntidad])) {
            $this->merge(['tipo_documento' => Entidad::DOCUMENTO_POR_TIPO[$cf3j_tipoEntidad]]);
        }

        // Con el documento ya definido: el NIT solo pierde los espacios y el CI se ordena
        if (is_string($this->input('nit_ci'))) {
            $this->merge(['nit_ci' => $this->esNit() ? str_replace(' ', '', $this->input('nit_ci')) : $this->ciLimpio($this->input('nit_ci'))]);
        }
    }

    // Reglas de cada campo (al editar, el NIT/CI único ignora a la propia entidad)
    public function rules(): array
    {
        return [
            'tipo_entidad' => ['required', 'string', Rule::in(array_keys(Entidad::TIPOS_ENTIDAD))],
            'tipo_documento' => ['required', 'string', Rule::in(array_keys(Entidad::TIPOS_DOCUMENTO))],
            'nit_ci' => ['required', 'string', 'max:30', 'regex:'.($this->esNit() ? self::NIT : self::CI),
                Rule::unique('entidades', 'nit_ci')->ignore($this->route('entidad'))],
            'razon_social' => ['required', 'string', 'max:'.($this->esPersona() ? 35 : 150), 'regex:'.($this->esPersona() ? self::SOLO_LETRAS : self::NOMBRE_GENERAL)],
        ];
    }

    // Una persona no se registra dos veces: con CI (Persona u Otro), no se repite si está activa en Personal
    public function after(): array
    {
        return [
            function (Validator $cf3j_validador) {
                $cf3j_actual = $this->route('entidad');
                $cf3j_sinCambio = $cf3j_actual?->tipo_documento === 'CI' && $cf3j_actual->nit_ci === $this->input('nit_ci');

                // Los repetidos que ya existían se pueden seguir editando
                if ($this->esNit() || $cf3j_sinCambio || $cf3j_validador->errors()->hasAny(['tipo_entidad', 'tipo_documento', 'nit_ci'])) {
                    return;
                }

                if ($cf3j_personal = Personal::activoConCi($this->input('nit_ci'))) {
                    $cf3j_validador->errors()->add('nit_ci', "Este CI ya está en Personal ({$cf3j_personal->nombre_completo}): elíjalo como «Personal» al registrar el comprobante.");
                }
            },
        ];
    }

    // Mensajes propios
    public function messages(): array
    {
        return [
            'tipo_entidad.required' => 'Elija si es persona, empresa u otro.',
            'tipo_entidad.in' => 'Elija si es persona, empresa u otro.',
            'tipo_documento.required' => 'Elija si el documento es CI o NIT.',
            'tipo_documento.in' => 'Elija si el documento es CI o NIT.',
            'nit_ci.regex' => $this->esNit()
                ? 'El NIT solo admite números, de 8 a 15 dígitos.'
                : self::ERROR_CI,
            'nit_ci.unique' => 'Ya existe una entidad registrada con este NIT/CI.',
            'razon_social.regex' => $this->esPersona()
                ? 'El nombre de una persona solo admite letras y espacios.'
                : 'Solo se permiten letras, números, espacios y los signos . , - ( ) " / &',
        ];
    }

    // Nombres de los campos en los mensajes de error
    public function attributes(): array
    {
        return [
            'tipo_entidad' => 'tipo de entidad',
            'tipo_documento' => 'tipo de documento',
            'nit_ci' => $this->esNit() ? 'NIT' : 'CI',
            'razon_social' => $this->esPersona() ? 'nombre completo' : 'razón social',
        ];
    }

    // La entidad es una persona
    private function esPersona(): bool
    {
        return $this->input('tipo_entidad') === 'PERSONA';
    }

    // El documento elegido (o el fijo del tipo) es NIT
    private function esNit(): bool
    {
        return $this->input('tipo_documento') === 'NIT';
    }
}
