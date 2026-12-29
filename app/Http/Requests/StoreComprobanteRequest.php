<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use App\Http\Requests\Concerns\PideConfirmacion;
use App\Models\Comprobante;
use App\Models\Gestion;
use App\Support\Montos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Validación al registrar un comprobante (UpdateComprobanteRequest reutiliza estas reglas)
class StoreComprobanteRequest extends FormRequest
{
    use NormalizaTextos, PideConfirmacion;

    // Número de cheque: solo dígitos, de 1 a 8 (Comprobante::MAX_CHEQUE)
    public const NUMERO_CHEQUE = '/^\d{1,8}$/';

    // Número de recibo o de banco: letras, números y guiones, de 1 a 15 (Comprobante::MAX_DOCUMENTO)
    public const NUMERO_DOCUMENTO = '/^[A-Z0-9][A-Z0-9-]{0,14}$/';

    // Correlativo escrito por el usuario: de 1 a 4 dígitos (Comprobante::DIGITOS_NUMERO)
    public const CORRELATIVO = '/^\d{1,4}$/';

    // Líneas permitidas por comprobante
    public const MIN_LINEAS = 2;

    public const MAX_LINEAS = 100;

    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Limpia los textos, el número de documento (sin espacios, en mayúsculas; vacío → null), el correlativo y los montos
    protected function prepareForValidation(): void
    {
        $this->limpiarCampos(['glosa_general', 'tipo_cambio']);

        if (is_string($this->input('numero_documento'))) {
            $cf3j_documento = mb_strtoupper(preg_replace('/\s+/u', '', $this->input('numero_documento')));
            $this->merge(['numero_documento' => $cf3j_documento === '' ? null : $cf3j_documento]);
        }

        // Vacío: el sistema asigna el siguiente correlativo libre al guardar
        if (is_scalar($this->input('numero_correlativo')) || $this->input('numero_correlativo') === null) {
            $cf3j_correlativo = trim((string) $this->input('numero_correlativo'));
            $this->merge(['numero_correlativo' => $cf3j_correlativo === '' ? null : $cf3j_correlativo]);
        }

        // El tipo de documento describe al número: sin número no se guarda
        if ($this->input('numero_documento') === null) {
            $this->merge(['tipo_documento' => null]);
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
            // Sin enviarla: normal al registrar y la que ya tenía al editar
            'clase_asiento' => ['sometimes', 'required', 'string', Rule::in(array_keys(Comprobante::CLASES_ASIENTO))],
            // De la gestión en curso y hasta Comprobante::DIAS_MARGEN días después de hoy
            'fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->fechaMinima(), 'before_or_equal:'.$this->fechaMaxima()],
            'numero_correlativo' => ['nullable', 'string', 'regex:'.self::CORRELATIVO],
            'moneda' => ['required', 'string', Rule::in([Comprobante::MONEDA])],
            'tipo_cambio' => ['nullable', 'string', 'regex:'.StoreCotizacionRequest::VALOR_USD],
            'tipo_documento' => ['nullable', 'string', Rule::requiredIf($this->input('numero_documento') !== null), Rule::in(array_keys(Comprobante::TIPOS_DOCUMENTO))],
            'numero_documento' => ['nullable', 'string', 'regex:'.($this->esNumeroCheque() ? self::NUMERO_CHEQUE : self::NUMERO_DOCUMENTO)],
            'glosa_general' => ['required', ...$cf3j_glosa],
            'destinatario_tipo' => ['required', Rule::in(['entidad', 'personal'])],
            'entidad_id' => ['nullable', 'integer', 'required_if:destinatario_tipo,entidad', 'prohibited_unless:destinatario_tipo,entidad',
                Rule::exists('entidades', 'id')->where('estado', true)],
            'personal_id' => ['nullable', 'integer', 'required_if:destinatario_tipo,personal', 'prohibited_unless:destinatario_tipo,personal',
                Rule::exists('personal', 'id')->where('estado', true)],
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

    // Tipo del comprobante (al editar lo da el comprobante, no la petición)
    public function tipoComprobante(): ?string
    {
        $cf3j_tipo = $this->input('tipo_comprobante');

        return is_string($cf3j_tipo) && array_key_exists($cf3j_tipo, Comprobante::TIPOS) ? $cf3j_tipo : null;
    }

    // Comprobante que se edita (null al registrar): el correlativo no choca consigo mismo
    protected function comprobanteActual(): ?Comprobante
    {
        return null;
    }

    // Primera fecha aceptada
    protected function fechaMinima(): string
    {
        return Comprobante::fechaMinima();
    }

    // Última fecha aceptada
    protected function fechaMaxima(): string
    {
        return Comprobante::fechaMaxima();
    }

    // Gestión y mes de la fecha enviada (null si la fecha no es válida)
    public function periodo(): ?array
    {
        $cf3j_fecha = $this->input('fecha');

        if (! is_string($cf3j_fecha) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $cf3j_fecha) || ! strtotime($cf3j_fecha)) {
            return null;
        }

        $cf3j_dia = Carbon::parse($cf3j_fecha);

        return ['gestion' => $cf3j_dia->year, 'mes' => $cf3j_dia->month];
    }

    // ¿El número de documento es de cheque (solo dígitos)?
    protected function esNumeroCheque(): bool
    {
        return $this->input('tipo_documento') === 'CHEQUE';
    }

    // Tipo de documento enviado (null si no es de la lista)
    private function tipoDocumento(): ?string
    {
        $cf3j_tipo = $this->input('tipo_documento');

        return is_string($cf3j_tipo) && array_key_exists($cf3j_tipo, Comprobante::TIPOS_DOCUMENTO) ? $cf3j_tipo : null;
    }

    // Correlativo escrito: dentro del rango y libre en el tipo y mes de la fecha
    private function validarCorrelativo(Validator $cf3j_validador): void
    {
        $cf3j_correlativo = $this->input('numero_correlativo');
        $cf3j_periodo = $this->periodo();
        $cf3j_tipo = $this->tipoComprobante();

        if ($cf3j_correlativo === null || $cf3j_validador->errors()->hasAny(['numero_correlativo', 'fecha', 'tipo_comprobante'])
            || $cf3j_periodo === null || $cf3j_tipo === null) {
            return;
        }

        if ((int) $cf3j_correlativo < 1 || (int) $cf3j_correlativo > Comprobante::MAX_CORRELATIVO) {
            $cf3j_validador->errors()->add('numero_correlativo', 'El número debe estar entre 1 y '.Comprobante::MAX_CORRELATIVO.'.');
        } elseif (Comprobante::numeroOcupado($cf3j_tipo, $cf3j_periodo['gestion'], $cf3j_periodo['mes'], (int) $cf3j_correlativo, $this->comprobanteActual()?->id)) {
            $cf3j_validador->errors()->add('numero_correlativo', Comprobante::ERROR_NUMERO_OCUPADO);
        }
    }

    // La fecha respeta el orden de los números del tipo y mes (el controlador lo repite con la gestión bloqueada)
    private function validarOrden(Validator $cf3j_validador): void
    {
        $cf3j_periodo = $this->periodo();
        $cf3j_tipo = $this->tipoComprobante();

        if ($cf3j_periodo === null || $cf3j_tipo === null
            || $cf3j_validador->errors()->hasAny(['numero_correlativo', 'fecha', 'tipo_comprobante'])) {
            return;
        }

        $cf3j_fecha = Carbon::parse($this->input('fecha'));
        $cf3j_actual = $this->comprobanteActual();
        // Sin número escrito: el que ya tiene al editar o el siguiente del mes al registrar
        $cf3j_correlativo = (int) ($this->input('numero_correlativo') ?? $cf3j_actual?->numero_correlativo
            ?? Comprobante::siguienteNumero($cf3j_tipo, $cf3j_periodo['gestion'], $cf3j_periodo['mes']));

        // Sin números libres lo avisa el controlador; al editar, solo importa si cambió la fecha o el número
        if ($cf3j_correlativo > Comprobante::MAX_CORRELATIVO || ($cf3j_actual && ! $cf3j_actual->cambiaOrden($cf3j_fecha, $cf3j_correlativo))) {
            return;
        }

        if ($cf3j_error = Comprobante::errorOrden($cf3j_tipo, $cf3j_fecha, $cf3j_correlativo, $cf3j_actual?->id)) {
            $cf3j_validador->errors()->add('fecha', $cf3j_error);
        }
    }

    // Número libre, fecha en orden y partida doble: un solo monto por línea, al menos una línea al debe y otra al haber, y totales iguales
    public function after(): array
    {
        return [
            fn (Validator $cf3j_validador) => $this->validarCorrelativo($cf3j_validador),
            fn (Validator $cf3j_validador) => $this->validarOrden($cf3j_validador),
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
            fn (Validator $cf3j_validador) => $this->pedirConfirmacion($cf3j_validador, fn () => $this->avisoCheque()),
        ];
    }

    // Aviso si el cheque de un egreso ya está en otro egreso vigente (al editar, solo si el número cambió)
    private function avisoCheque(): ?string
    {
        $cf3j_numero = $this->input('numero_documento');
        $cf3j_actual = $this->comprobanteActual();

        if ($this->tipoComprobante() !== 'EGRESO' || ! $this->esNumeroCheque() || $cf3j_numero === null
            || ($cf3j_actual?->tipo_documento === 'CHEQUE' && $cf3j_actual->numero_documento === $cf3j_numero)) {
            return null;
        }

        return Comprobante::avisoChequeRepetido($cf3j_numero, $cf3j_actual?->id);
    }

    // Mensajes propios
    public function messages(): array
    {
        $cf3j_signos = 'Solo se permiten letras, números, espacios y los signos '.self::SIGNOS_DESCRIPTIVOS;

        return [
            'tipo_comprobante.required' => 'Elija el tipo de comprobante.',
            'tipo_comprobante.in' => 'Elija un tipo de comprobante de la lista.',
            'fecha.after_or_equal' => Comprobante::registraEnGestionAnterior()
                ? 'La fecha debe ser desde el '.Carbon::parse($this->fechaMinima())->format('d/m/Y').': de la gestión '.Gestion::anioAnterior().' solo se registran comprobantes de diciembre.'
                : 'La fecha debe ser de la gestión en curso (desde el '.Carbon::parse($this->fechaMinima())->format('d/m/Y').').',
            'fecha.before_or_equal' => 'La fecha no puede ser posterior al '.Carbon::parse($this->fechaMaxima())->format('d/m/Y').'.',
            'numero_correlativo.regex' => 'El número solo admite dígitos (hasta '.Comprobante::DIGITOS_NUMERO.'); déjelo vacío para usar el siguiente.',
            'moneda.in' => 'El sistema solo trabaja en bolivianos: anule el comprobante en otra moneda y regístrelo en bolivianos.',
            'clase_asiento.in' => 'Elija una clase de asiento de la lista.',
            'tipo_cambio.regex' => 'Escriba un valor mayor a cero con hasta 4 decimales (ej.: 11.71).',
            'tipo_documento.required' => 'Indique si el número es de un cheque, un recibo o del banco.',
            'tipo_documento.in' => 'Elija cheque, recibo o banco.',
            'numero_documento.regex' => $this->esNumeroCheque()
                ? 'El número de cheque solo admite números (hasta '.Comprobante::MAX_CHEQUE.' dígitos).'
                : 'El número solo admite letras, números y guiones (hasta '.Comprobante::MAX_DOCUMENTO.' caracteres).',
            'glosa_general.required' => 'Escriba la glosa general.',
            'glosa_general.min' => 'La glosa general debe tener al menos :min caracteres.',
            'glosa_general.regex' => $cf3j_signos,
            'destinatario_tipo.required' => 'Indique si el comprobante es para una entidad o para el personal.',
            'entidad_id.required_if' => 'Elija la entidad.',
            'entidad_id.exists' => 'La entidad elegida no existe o está desactivada.',
            'entidad_id.prohibited_unless' => 'El comprobante es para el personal o para una entidad, no para ambos.',
            'personal_id.required_if' => 'Elija a la persona del personal.',
            'personal_id.exists' => 'La persona elegida no existe o está desactivada.',
            'personal_id.prohibited_unless' => 'El comprobante es para el personal o para una entidad, no para ambos.',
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
            'numero_correlativo' => 'número',
            'clase_asiento' => 'clase de asiento',
            'tipo_cambio' => 'tipo de cambio',
            'tipo_documento' => 'tipo de documento',
            'numero_documento' => mb_strtolower(Comprobante::etiquetaDocumento($this->tipoDocumento())),
            'glosa_general' => 'glosa general',
            'destinatario_tipo' => 'destinatario',
            'entidad_id' => 'entidad',
            'personal_id' => 'personal',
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
