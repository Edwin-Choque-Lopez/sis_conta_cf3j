<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use App\Models\Comprobante;
use App\Support\Montos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Validación al registrar un comprobante (UpdateComprobanteRequest reutiliza estas reglas)
class StoreComprobanteRequest extends FormRequest
{
    use NormalizaTextos;

    // Número de cheque: solo dígitos, de 1 a 7 (Comprobante::MAX_CHEQUE)
    public const NUMERO_CHEQUE = '/^\d{1,7}$/';

    // Líneas permitidas por comprobante
    public const MIN_LINEAS = 2;

    public const MAX_LINEAS = 100;

    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Limpia los textos, el número de cheque (sin espacios; vacío → null) y los montos (vacío → 0)
    protected function prepareForValidation(): void
    {
        $this->limpiarCampos(['glosa_general']);

        if (is_string($this->input('numero_cheque'))) {
            $cf3j_cheque = preg_replace('/\s+/u', '', $this->input('numero_cheque'));
            $this->merge(['numero_cheque' => $cf3j_cheque === '' ? null : $cf3j_cheque]);
        }

        if (is_array($this->input('detalles'))) {
            $this->merge(['detalles' => array_map(fn ($cf3j_linea) => is_array($cf3j_linea) ? [
                ...$cf3j_linea,
                'glosa_linea' => $this->textoLimpio($cf3j_linea['glosa_linea'] ?? null) ?: null,
                'debe' => $this->montoLimpio($cf3j_linea['debe'] ?? null),
                'haber' => $this->montoLimpio($cf3j_linea['haber'] ?? null),
            ] : $cf3j_linea, array_values($this->input('detalles')))]);
        }
    }

    // Reglas de cada campo
    public function rules(): array
    {
        $cf3j_glosa = ['string', 'min:'.Comprobante::MIN_GLOSA, 'max:'.Comprobante::MAX_GLOSA, 'regex:'.self::TEXTO_DESCRIPTIVO];

        return [
            'tipo_comprobante' => ['required', 'string', Rule::in(array_keys(Comprobante::TIPOS))],
            // Del día 1 del mes en curso hasta hoy: ni meses anteriores ni fechas futuras
            'fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now()->startOfMonth()->toDateString(), 'before_or_equal:'.now()->toDateString()],
            'moneda' => ['required', 'string', Rule::in(array_keys(Comprobante::MONEDAS))],
            'numero_cheque' => ['nullable', 'string', 'regex:'.self::NUMERO_CHEQUE],
            'glosa_general' => ['required', ...$cf3j_glosa],
            'destinatario_tipo' => ['required', Rule::in(['entidad', 'empleado'])],
            'entidad_id' => ['nullable', 'integer', 'required_if:destinatario_tipo,entidad', 'prohibited_unless:destinatario_tipo,entidad',
                Rule::exists('entidades', 'id')->where('estado', true)],
            'empleado_id' => ['nullable', 'integer', 'required_if:destinatario_tipo,empleado', 'prohibited_unless:destinatario_tipo,empleado',
                Rule::exists('empleados', 'id')->where('estado', true)],
            ...$this->reglasDetalle(),
        ];
    }

    // Reglas de las líneas (las comparte la edición)
    protected function reglasDetalle(): array
    {
        return [
            'detalles' => ['required', 'array', 'min:'.self::MIN_LINEAS, 'max:'.self::MAX_LINEAS],
            'detalles.*' => ['array'],
            'detalles.*.cuenta_id' => ['required', 'integer',
                Rule::exists('plan_cuentas', 'id')->where('estado', true)->where('acepta_movimiento', true)],
            // Opcional, pero si se escribe debe tener el mismo mínimo que la glosa general
            'detalles.*.glosa_linea' => ['nullable', 'string', 'min:'.Comprobante::MIN_GLOSA, 'max:'.Comprobante::MAX_GLOSA, 'regex:'.self::TEXTO_DESCRIPTIVO],
            'detalles.*.debe' => ['required', 'string', 'regex:'.Montos::FORMATO],
            'detalles.*.haber' => ['required', 'string', 'regex:'.Montos::FORMATO],
        ];
    }

    // Partida doble: un solo monto por línea, al menos una línea al debe y otra al haber, y totales iguales
    public function after(): array
    {
        return [
            function (Validator $cf3j_validador) {
                // Si algún monto tiene mal formato, primero debe corregirse
                if (collect($cf3j_validador->errors()->keys())->contains(fn (string $cf3j_clave) => str_starts_with($cf3j_clave, 'detalles'))) {
                    return;
                }

                $cf3j_totalDebe = 0;
                $cf3j_totalHaber = 0;
                $cf3j_lineasDebe = 0;
                $cf3j_lineasHaber = 0;

                foreach ($this->input('detalles', []) as $cf3j_indice => $cf3j_linea) {
                    $cf3j_debe = Montos::aCentavos($cf3j_linea['debe']);
                    $cf3j_haber = Montos::aCentavos($cf3j_linea['haber']);

                    if (($cf3j_debe > 0) === ($cf3j_haber > 0)) {
                        $cf3j_validador->errors()->add("detalles.{$cf3j_indice}.debe", 'Línea '.($cf3j_indice + 1).': escriba un monto mayor a cero en el debe o en el haber (solo en uno).');

                        continue;
                    }

                    $cf3j_totalDebe += $cf3j_debe;
                    $cf3j_totalHaber += $cf3j_haber;
                    $cf3j_lineasDebe += $cf3j_debe > 0 ? 1 : 0;
                    $cf3j_lineasHaber += $cf3j_haber > 0 ? 1 : 0;
                }

                if ($cf3j_validador->errors()->isNotEmpty()) {
                    return;
                }

                if ($cf3j_lineasDebe === 0 || $cf3j_lineasHaber === 0) {
                    $cf3j_validador->errors()->add('detalles', 'El comprobante necesita al menos una línea al debe y otra al haber.');
                } elseif ($cf3j_totalDebe !== $cf3j_totalHaber) {
                    $cf3j_validador->errors()->add('detalles', 'La suma del debe ('.Montos::mostrar($cf3j_totalDebe).') no coincide con la del haber ('
                        .Montos::mostrar($cf3j_totalHaber).'). Diferencia: '.Montos::mostrar(abs($cf3j_totalDebe - $cf3j_totalHaber)).'.');
                }
            },
        ];
    }

    // Mensajes propios
    public function messages(): array
    {
        $cf3j_signos = 'Solo se permiten letras, números, espacios y los signos '.self::SIGNOS_DESCRIPTIVOS;

        return [
            'tipo_comprobante.required' => 'Elija el tipo de comprobante.',
            'tipo_comprobante.in' => 'Elija un tipo de comprobante de la lista.',
            'fecha.after_or_equal' => 'La fecha debe ser del mes en curso (desde el día 1).',
            'fecha.before_or_equal' => 'No se permiten fechas futuras.',
            'moneda.in' => 'Elija bolivianos o dólares.',
            'numero_cheque.regex' => 'El número de cheque solo admite números (hasta '.Comprobante::MAX_CHEQUE.' dígitos).',
            'glosa_general.required' => 'Escriba la glosa general.',
            'glosa_general.min' => 'La glosa general debe tener al menos :min caracteres.',
            'glosa_general.regex' => $cf3j_signos,
            'destinatario_tipo.required' => 'Indique si el comprobante es para una entidad o para un empleado.',
            'entidad_id.required_if' => 'Elija la entidad.',
            'entidad_id.exists' => 'La entidad elegida no existe o está desactivada.',
            'entidad_id.prohibited_unless' => 'El comprobante es para un empleado o para una entidad, no para ambos.',
            'empleado_id.required_if' => 'Elija el empleado.',
            'empleado_id.exists' => 'El empleado elegido no existe o está desactivado.',
            'empleado_id.prohibited_unless' => 'El comprobante es para un empleado o para una entidad, no para ambos.',
            'detalles.required' => 'Agregue las líneas del comprobante.',
            'detalles.min' => 'El comprobante necesita al menos :min líneas.',
            'detalles.max' => 'El comprobante admite como máximo :max líneas.',
            'detalles.*.cuenta_id.required' => 'Elija la cuenta de la línea :position.',
            'detalles.*.cuenta_id.exists' => 'La cuenta de la línea :position no existe, está desactivada o no acepta movimientos.',
            'detalles.*.glosa_linea.min' => 'La glosa de la línea :position debe tener al menos :min caracteres (o déjela vacía).',
            'detalles.*.glosa_linea.max' => 'La glosa de la línea :position admite como máximo :max caracteres.',
            'detalles.*.glosa_linea.regex' => 'Glosa de la línea :position: '.mb_strtolower($cf3j_signos),
            'detalles.*.debe.regex' => 'Debe de la línea :position: use solo números con hasta 2 decimales (ej.: 1050.50).',
            'detalles.*.haber.regex' => 'Haber de la línea :position: use solo números con hasta 2 decimales (ej.: 1050.50).',
        ];
    }

    // Nombres de los campos en los mensajes de error
    public function attributes(): array
    {
        return [
            'tipo_comprobante' => 'tipo de comprobante',
            'numero_cheque' => 'número de cheque',
            'glosa_general' => 'glosa general',
            'destinatario_tipo' => 'destinatario',
            'entidad_id' => 'entidad',
            'empleado_id' => 'empleado',
            'detalles' => 'líneas',
        ];
    }

    // Monto sin espacios; vacío o null se toma como 0
    private function montoLimpio(mixed $cf3j_monto): mixed
    {
        if ($cf3j_monto === null || (is_string($cf3j_monto) && trim($cf3j_monto) === '')) {
            return '0';
        }

        return is_int($cf3j_monto) ? (string) $cf3j_monto : (is_string($cf3j_monto) ? str_replace(' ', '', $cf3j_monto) : $cf3j_monto);
    }
}
