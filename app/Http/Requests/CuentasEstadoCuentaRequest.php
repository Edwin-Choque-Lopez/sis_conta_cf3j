<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\PideConfirmacion;
use App\Models\Cuenta;
use App\Models\CuentaEstadoCuenta;
use App\Models\PartidaPorCobrar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Validación al elegir las cuentas del Estado de Cuenta
class CuentasEstadoCuentaRequest extends FormRequest
{
    use PideConfirmacion;

    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Se aceptan las elegibles y las que ya estaban (una pudo desactivarse después)
    public function rules(): array
    {
        return [
            'cuentas' => ['required', 'array', 'min:1'],
            'cuentas.*' => ['integer', 'distinct', Rule::in([...CuentaEstadoCuenta::elegibles()->pluck('id'), ...CuentaEstadoCuenta::ids()])],
        ];
    }

    // Avisa si se quita una cuenta que todavía tiene deudas por cobrar
    public function after(): array
    {
        return [fn (Validator $cf3j_validador) => $this->pedirConfirmacion($cf3j_validador, function () {
            $cf3j_quitadas = array_diff(CuentaEstadoCuenta::ids(), array_map(intval(...), $this->input('cuentas')));
            $cf3j_conSaldo = PartidaPorCobrar::query()->conSaldo()->vigentes()->pendientes()->whereIn('cuenta_id', $cf3j_quitadas)->pluck('cuenta_id')->unique();

            return $cf3j_conSaldo->isEmpty() ? null
                : 'Todavía hay deudas por cobrar en: '.Cuenta::query()->whereKey($cf3j_conSaldo)->orderBy('codigo_cuenta')->pluck('nombre_cuenta')->implode(', ')
                    .'. No se borran, pero dejarán de salir en el reporte.';
        })];
    }

    public function messages(): array
    {
        return [
            'cuentas.required' => 'Elija al menos una cuenta.',
            'cuentas.*.in' => 'Una de las cuentas no se puede usar en el Estado de Cuenta.',
        ];
    }
}
