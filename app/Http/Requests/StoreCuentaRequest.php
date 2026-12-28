<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use App\Http\Requests\Concerns\ValidaCorrelativo;
use App\Models\Cuenta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Validación al crear una subcuenta (el código se sugiere y se puede cambiar el correlativo; nivel y acepta_movimiento los calcula el sistema)
class StoreCuentaRequest extends FormRequest
{
    use NormalizaTextos, ValidaCorrelativo;

    // Largo máximo del nombre de la cuenta
    public const MAX_NOMBRE = 100;

    // Largo máximo de la descripción de uso
    public const MAX_DESCRIPCION = 250;

    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Limpia espacios y pone el nombre en mayúsculas, como el resto del plan
    protected function prepareForValidation(): void
    {
        $this->limpiarCampos(['nombre_cuenta', 'descripcion_uso']);

        if (is_string($this->input('nombre_cuenta'))) {
            $this->merge(['nombre_cuenta' => mb_strtoupper($this->input('nombre_cuenta'))]);
        }
    }

    // El nombre no puede repetirse entre cuentas del mismo padre
    public function rules(): array
    {
        return [
            'cuenta_padre_id' => ['required', 'integer', 'exists:plan_cuentas,id'],
            'nombre_cuenta' => ['required', 'string', 'max:'.self::MAX_NOMBRE, 'regex:'.self::NOMBRE_GENERAL,
                Rule::unique('plan_cuentas', 'nombre_cuenta')->where('cuenta_padre_id', $this->integer('cuenta_padre_id'))],
            'descripcion_uso' => ['nullable', 'string', 'max:'.self::MAX_DESCRIPCION, 'regex:'.self::TEXTO_DESCRIPTIVO],
            // Vacío: se usa el correlativo sugerido (Cuenta::siguienteCodigoHijo)
            'correlativo' => ['nullable', 'string'],
            // Vacía: se hereda la de la cuenta padre
            'flujo_efectivo' => ['nullable', 'string', Rule::in(array_keys(Cuenta::FLUJOS_EFECTIVO))],
        ];
    }

    // Mensajes propios
    public function messages(): array
    {
        return [
            'nombre_cuenta.regex' => 'El nombre solo puede contener letras, números, espacios y los signos . , - ( ) " / &',
            'descripcion_uso.regex' => 'La descripción solo puede contener letras, números, espacios y los signos '.self::SIGNOS_DESCRIPTIVOS,
            'nombre_cuenta.unique' => 'Ya existe una subcuenta con este nombre en la misma cuenta padre.',
        ];
    }

    // Reglas del plan de cuentas que dependen de la cuenta padre
    public function after(): array
    {
        return [
            function (Validator $cf3j_validador) {
                if ($cf3j_validador->errors()->isNotEmpty()) {
                    return;
                }

                $cf3j_cuentaPadre = Cuenta::find($this->integer('cuenta_padre_id'));

                $cf3j_error = match (true) {
                    ! $cf3j_cuentaPadre->estado => 'La cuenta padre está desactivada.',
                    $cf3j_cuentaPadre->nivel >= Cuenta::NIVEL_MAXIMO => 'El plan de cuentas admite como máximo '.Cuenta::NIVEL_MAXIMO.' niveles.',
                    ! $cf3j_cuentaPadre->puedeTenerHijas() => 'En el nivel 5 solo las cuentas 100, 200 … 900 pueden tener subcuentas.',
                    $cf3j_cuentaPadre->tieneMovimientos() => 'La cuenta padre ya tiene movimientos registrados; no se le pueden crear subcuentas.',
                    $cf3j_cuentaPadre->correlativosLibres() === [] => $cf3j_cuentaPadre->errorSinSugerencia(),
                    default => null,
                };

                if ($cf3j_error) {
                    $cf3j_validador->errors()->add('cuenta_padre_id', $cf3j_error);

                    return;
                }

                // Una cuenta de nivel 2 no tiene de quién heredar la clasificación: el nivel 1 no la lleva
                if (! $this->filled('flujo_efectivo') && $cf3j_cuentaPadre->flujo_efectivo === null && $cf3j_cuentaPadre->llevaFlujo()) {
                    $cf3j_validador->errors()->add('flujo_efectivo', 'Elija la clasificación para el flujo de efectivo.');
                }

                if (! $this->filled('correlativo') && $cf3j_error = $cf3j_cuentaPadre->errorSinSugerencia()) {
                    $cf3j_validador->errors()->add('correlativo', $cf3j_error);
                }

                $this->validarCorrelativo($cf3j_validador, $cf3j_cuentaPadre);
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'cuenta_padre_id' => 'cuenta padre',
            'nombre_cuenta' => 'nombre de la cuenta',
            'descripcion_uso' => 'descripción de uso',
            'correlativo' => 'correlativo',
            'flujo_efectivo' => 'clasificación del flujo de efectivo',
        ];
    }
}
