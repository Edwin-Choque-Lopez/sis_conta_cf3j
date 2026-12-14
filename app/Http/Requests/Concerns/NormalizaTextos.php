<?php

namespace App\Http\Requests\Concerns;

// Utilidades de los Form Requests: limpiar textos y expresiones regulares comunes
trait NormalizaTextos
{
    // Solo letras (con tildes y ñ) y espacios
    public const SOLO_LETRAS = '/^[\pL\s]+$/u';

    // Cédula de identidad: 5 a 10 dígitos y complemento opcional (1234567 o 1234567-1B)
    public const CI = '/^\d{5,10}(-\d[A-Z])?$/';

    // Nombres de cuentas y razones sociales: letras, números, espacios y . , - ( ) " / &
    public const NOMBRE_GENERAL = '/^[\pL\pN\s.,\-()"\/&]+$/u';

    // Descripciones: letras, números, espacios y signos de escritura . , ; : - ( ) " ' / & % ¿ ? ¡ !
    public const TEXTO_DESCRIPTIVO = '/^[\pL\pN\s.,;:\-()"\'\/&%¿?¡!]+$/u';

    // Quita espacios al inicio y al final y deja un solo espacio entre palabras
    protected function textoLimpio(mixed $valor): mixed
    {
        return is_string($valor) ? preg_replace('/\s+/u', ' ', trim($valor)) : $valor;
    }

    // Aplica textoLimpio a varios campos de la petición
    protected function limpiarCampos(array $campos): void
    {
        $this->merge(collect($campos)
            ->filter(fn (string $campo) => $this->has($campo))
            ->mapWithKeys(fn (string $campo) => [$campo => $this->textoLimpio($this->input($campo))])
            ->all());
    }
}
