<?php

namespace App\Http\Requests;

use App\Models\Comprobante;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

// Validación al editar: el tipo y el destinatario no se cambian (se ignoran aunque lleguen); la fecha no sale del mes del comprobante
class UpdateComprobanteRequest extends StoreComprobanteRequest
{
    // Campos que fija el registro y no se editan
    public const CAMPOS_FIJOS = ['tipo_comprobante', 'destinatario_tipo', 'entidad_id', 'personal_id'];

    // Las mismas reglas que al registrar, sin los campos fijos
    public function rules(): array
    {
        $cf3j_reglas = Arr::except(parent::rules(), self::CAMPOS_FIJOS);

        // Un comprobante antiguo en dólares no se edita: sus montos quedarían como bolivianos
        if ($this->comprobanteActual() && $this->comprobanteActual()->moneda !== Comprobante::MONEDA) {
            $cf3j_reglas['moneda'] = ['required', Rule::in([])];
        }

        return $cf3j_reglas;
    }

    // La fecha se corrige solo dentro del mes del comprobante, porque el mes forma parte de su número
    public function messages(): array
    {
        $cf3j_mes = $this->comprobanteActual() ? mb_strtolower(Comprobante::MESES[$this->comprobanteActual()->mes]) : 'su mes';

        return [
            ...parent::messages(),
            'fecha.after_or_equal' => "La fecha debe ser de {$cf3j_mes}: el mes forma parte del Nro. Doc. y no se cambia.",
            'fecha.before_or_equal' => "La fecha debe ser de {$cf3j_mes} y no posterior al ".date('d/m/Y', strtotime($this->fechaMaxima())).'.',
        ];
    }

    // El tipo es el del comprobante que se edita
    public function tipoComprobante(): ?string
    {
        return $this->comprobanteActual()?->tipo_comprobante;
    }

    // Comprobante de la ruta
    protected function comprobanteActual(): ?Comprobante
    {
        $cf3j_comprobante = $this->route('comprobante');

        return $cf3j_comprobante instanceof Comprobante ? $cf3j_comprobante : null;
    }

    // El mes del número no cambia: la fecha empieza el día 1 de su mes
    protected function fechaMinima(): string
    {
        return self::rangoFechaEdicion($this->comprobanteActual())[0];
    }

    // Y termina el último día de su mes (o antes, si el mes es el actual)
    protected function fechaMaxima(): string
    {
        return self::rangoFechaEdicion($this->comprobanteActual())[1];
    }

    // Primera y última fecha aceptadas al editar un comprobante (la usa también el formulario)
    public static function rangoFechaEdicion(?Comprobante $cf3j_comprobante): array
    {
        if ($cf3j_comprobante === null) {
            return [Comprobante::fechaMinima(), Comprobante::fechaMaxima()];
        }

        $cf3j_finDelMes = $cf3j_comprobante->fecha->copy()->endOfMonth()->toDateString();

        return [$cf3j_comprobante->fecha->copy()->startOfMonth()->toDateString(), min($cf3j_finDelMes, Comprobante::fechaMaxima())];
    }
}
