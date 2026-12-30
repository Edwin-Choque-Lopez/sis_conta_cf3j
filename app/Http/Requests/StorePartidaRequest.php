<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use App\Models\CuentaEstadoCuenta;
use App\Models\PartidaPorCobrar;
use App\Support\Montos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validación al registrar una partida por cobrar: desde un comprobante o como saldo anterior al sistema (UpdatePartidaRequest la reutiliza)
class StorePartidaRequest extends FormRequest
{
    use NormalizaTextos;

    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Limpia los textos y deja un solo deudor
    protected function prepareForValidation(): void
    {
        $this->limpiarCampos(['nombre', 'detalle', 'monto', 'observaciones']);

        foreach (['entidad' => 'entidad_id', 'personal' => 'personal_id', 'nombre' => 'nombre'] as $cf3j_tipo => $cf3j_campo) {
            if ($this->input('deudor_tipo') !== $cf3j_tipo) {
                $this->merge([$cf3j_campo => null]);
            }
        }

        if (is_string($this->input('nombre'))) {
            $this->merge(['nombre' => mb_strtoupper($this->input('nombre'))]);
        }
    }

    // Reglas de cada campo; el documento y la fecha solo se escriben sin comprobante
    public function rules(): array
    {
        return [
            'comprobante_id' => ['nullable', 'integer', Rule::exists('comprobantes', 'id')],
            'cuenta_id' => ['required', 'integer', Rule::in(CuentaEstadoCuenta::ids())],
            ...$this->reglasDatos($this->input('comprobante_id') === null),
        ];
    }

    // Reglas de lo que también se puede editar
    protected function reglasDatos(bool $cf3j_sinComprobante): array
    {
        return [
            'deudor_tipo' => ['required', Rule::in(['entidad', 'personal', 'nombre'])],
            // Quien debe puede estar desactivado: una deuda sobrevive a la relación de trabajo
            'entidad_id' => ['nullable', 'required_if:deudor_tipo,entidad', 'integer', Rule::exists('entidades', 'id')],
            'personal_id' => ['nullable', 'required_if:deudor_tipo,personal', 'integer', Rule::exists('personal', 'id')],
            'nombre' => ['nullable', 'required_if:deudor_tipo,nombre', 'string', 'max:'.PartidaPorCobrar::MAX_NOMBRE, 'regex:'.self::NOMBRE_GENERAL],
            'detalle' => ['required', 'string', 'max:'.PartidaPorCobrar::MAX_TEXTO, 'regex:'.self::TEXTO_DESCRIPTIVO],
            'monto' => ['required', 'string', 'regex:'.Montos::FORMATO, 'regex:/[1-9]/'],
            'observaciones' => ['nullable', 'string', 'max:'.PartidaPorCobrar::MAX_TEXTO, 'regex:'.self::TEXTO_DESCRIPTIVO],
            'documento' => $cf3j_sinComprobante ? ['required', Rule::in(array_keys(PartidaPorCobrar::DOCUMENTOS))] : ['exclude'],
            'fecha' => $cf3j_sinComprobante ? ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.now()->toDateString()] : ['exclude'],
        ];
    }

    public function messages(): array
    {
        $cf3j_signos = 'Solo se permiten letras, números, espacios y los signos '.self::SIGNOS_DESCRIPTIVOS;

        return [
            'cuenta_id.in' => 'Elija una de las cuentas del Estado de Cuenta.',
            'entidad_id.required_if' => 'Elija la entidad que debe.',
            'personal_id.required_if' => 'Elija la persona que debe.',
            'nombre.required_if' => 'Escriba el nombre de quien debe (ej.: GESTIÓN 2022).',
            'nombre.regex' => 'Solo se permiten letras, números, espacios y los signos . , - ( ) " / &',
            'detalle.regex' => $cf3j_signos,
            'observaciones.regex' => $cf3j_signos,
            'monto.regex' => 'Escriba un monto mayor a cero con hasta 2 decimales (ej.: 1050.50).',
            'fecha.before_or_equal' => 'La fecha no puede ser posterior a hoy.',
        ];
    }

    public function attributes(): array
    {
        return ['cuenta_id' => 'cuenta', 'deudor_tipo' => 'deudor', 'entidad_id' => 'entidad', 'personal_id' => 'personal'];
    }

    // Columnas de la partida que salen del formulario
    public function datosPartida(): array
    {
        return collect($this->validated())->except(['deudor_tipo'])->all();
    }
}
