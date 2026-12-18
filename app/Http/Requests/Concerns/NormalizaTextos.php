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

    // Descripciones y glosas: letras, números, espacios y signos de escritura . , ; : - ( ) " ' / & % ¡ ! (sin ¿ ?)
    public const TEXTO_DESCRIPTIVO = '/^[\pL\pN\s.,;:\-()"\'\/&%¡!°]+$/u';

    // Signos que admite TEXTO_DESCRIPTIVO, para los mensajes de error
    public const SIGNOS_DESCRIPTIVOS = '. , ; : - ( ) " \' / & % ¡ ! °';

    // Quita espacios al inicio y al final y deja un solo espacio entre palabras
    protected function textoLimpio(mixed $cf3j_valorTexto): mixed
    {
        return is_string($cf3j_valorTexto) ? preg_replace('/\s+/u', ' ', trim($cf3j_valorTexto)) : $cf3j_valorTexto;
    }

    // Aplica textoLimpio a varios campos de la petición
    protected function limpiarCampos(array $cf3j_campos): void
    {
        $this->merge(collect($cf3j_campos)
            ->filter(fn (string $cf3j_campo) => $this->has($cf3j_campo))
            ->mapWithKeys(fn (string $cf3j_campo) => [$cf3j_campo => $this->textoLimpio($this->input($cf3j_campo))])
            ->all());
    }
}
