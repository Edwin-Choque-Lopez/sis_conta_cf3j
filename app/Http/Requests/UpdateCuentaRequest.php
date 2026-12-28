<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use App\Http\Requests\Concerns\PideConfirmacion;
use App\Http\Requests\Concerns\ValidaCorrelativo;
use App\Models\Comprobante;
use App\Models\Cuenta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Validación al editar una cuenta: nombre, descripción, clasificación del flujo de efectivo y, si no tiene subcuentas ni movimientos, el correlativo del código
class UpdateCuentaRequest extends FormRequest
{
    use NormalizaTextos, PideConfirmacion, ValidaCorrelativo;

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

    // El nombre no puede repetirse entre las cuentas hermanas (se ignora la propia)
    public function rules(): array
    {
        $cf3j_cuenta = $this->route('cuenta');

        return [
            'nombre_cuenta' => ['required', 'string', 'max:'.StoreCuentaRequest::MAX_NOMBRE, 'regex:'.self::NOMBRE_GENERAL,
                Rule::unique('plan_cuentas', 'nombre_cuenta')->where('cuenta_padre_id', $cf3j_cuenta?->cuenta_padre_id)->ignore($cf3j_cuenta)],
            'descripcion_uso' => ['nullable', 'string', 'max:'.StoreCuentaRequest::MAX_DESCRIPCION, 'regex:'.self::TEXTO_DESCRIPTIVO],
            // Vacío o igual al actual: el código no cambia
            'correlativo' => ['nullable', 'string'],
            // Solo se edita en las cuentas de movimiento de activo, pasivo y patrimonio; en las demás se ignora
            'flujo_efectivo' => $cf3j_cuenta?->acepta_movimiento && $cf3j_cuenta->llevaFlujo()
                ? ['sometimes', 'required', 'string', Rule::in(array_keys(Cuenta::FLUJOS_EFECTIVO))]
                : ['exclude'],
        ];
    }

    // El correlativo solo cambia en cuentas sin subcuentas ni movimientos y sin repetir otro código
    public function after(): array
    {
        return [
            function (Validator $cf3j_validador) {
                $cf3j_cuenta = $this->route('cuenta');
                $cf3j_correlativo = $this->input('correlativo');

                if (! $cf3j_cuenta || $cf3j_correlativo === null || $cf3j_correlativo === '' || $cf3j_correlativo === $cf3j_cuenta->correlativo()) {
                    return;
                }

                if (! $cf3j_cuenta->puedeCambiarCodigo()) {
                    $cf3j_validador->errors()->add('correlativo', 'El código solo se puede cambiar en una cuenta sin subcuentas ni movimientos.');

                    return;
                }

                $this->validarCorrelativo($cf3j_validador, $cf3j_cuenta->padre, $cf3j_cuenta);
            },
            // Si cambia el nombre, avisa en cuántos comprobantes se verá
            fn (Validator $cf3j_validador) => $this->pedirConfirmacion($cf3j_validador, function () {
                $cf3j_cuenta = $this->route('cuenta');

                return $this->input('nombre_cuenta') === $cf3j_cuenta->nombre_cuenta ? null
                    : Comprobante::avisoCambioNombre(Comprobante::query()->whereHas('detalles', fn ($cf3j_detalle) => $cf3j_detalle->where('cuenta_id', $cf3j_cuenta->id)));
            }),
        ];
    }

    // Mensajes propios
    public function messages(): array
    {
        return [
            'nombre_cuenta.regex' => 'El nombre solo puede contener letras, números, espacios y los signos . , - ( ) " / &',
            'descripcion_uso.regex' => 'La descripción solo puede contener letras, números, espacios y los signos '.self::SIGNOS_DESCRIPTIVOS,
            'nombre_cuenta.unique' => 'Ya existe otra cuenta con este nombre en la misma cuenta padre.',
        ];
    }

    public function attributes(): array
    {
        return [
            'nombre_cuenta' => 'nombre de la cuenta',
            'descripcion_uso' => 'descripción de uso',
            'correlativo' => 'correlativo',
            'flujo_efectivo' => 'clasificación del flujo de efectivo',
        ];
    }
}
