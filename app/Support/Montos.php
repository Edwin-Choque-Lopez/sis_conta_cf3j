<?php

namespace App\Support;

use InvalidArgumentException;

// Montos de dinero como centavos enteros (nunca float) y su escritura en letras para los comprobantes
class Montos
{
    // Monto con hasta 13 dígitos enteros y 2 decimales, sin separador de miles (1234.5 o 1234.50)
    public const FORMATO = '/^\d{1,13}(\.\d{1,2})?$/';

    // Nombre de cada moneda en el literal
    public const MONEDAS_LITERAL = ['BOB' => 'BOLIVIANOS', 'USD' => 'DÓLARES AMERICANOS'];

    private const UNIDADES = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ',
        'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE', 'VEINTE',
        'VEINTIUNO', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO', 'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE'];

    private const DECENAS = [3 => 'TREINTA', 4 => 'CUARENTA', 5 => 'CINCUENTA', 6 => 'SESENTA', 7 => 'SETENTA', 8 => 'OCHENTA', 9 => 'NOVENTA'];

    private const CENTENAS = [1 => 'CIENTO', 2 => 'DOSCIENTOS', 3 => 'TRESCIENTOS', 4 => 'CUATROCIENTOS', 5 => 'QUINIENTOS',
        6 => 'SEISCIENTOS', 7 => 'SETECIENTOS', 8 => 'OCHOCIENTOS', 9 => 'NOVECIENTOS'];

    // Convierte "1234.5" en 123450 centavos solo con operaciones de texto y enteros
    public static function aCentavos(string|int|null $cf3j_monto): int
    {
        $cf3j_texto = trim((string) ($cf3j_monto ?? ''));

        if ($cf3j_texto === '') {
            return 0;
        }

        if (! preg_match(self::FORMATO, $cf3j_texto)) {
            throw new InvalidArgumentException("Monto inválido: {$cf3j_texto}");
        }

        [$cf3j_enteros, $cf3j_decimales] = array_pad(explode('.', $cf3j_texto), 2, '');

        return (int) $cf3j_enteros * 100 + (int) str_pad($cf3j_decimales, 2, '0');
    }

    // Convierte centavos en el texto decimal que guarda la base de datos (105000 → "1050.00")
    public static function desdeCentavos(int $cf3j_centavos): string
    {
        $cf3j_absoluto = abs($cf3j_centavos);

        return ($cf3j_centavos < 0 ? '-' : '').intdiv($cf3j_absoluto, 100).'.'.str_pad((string) ($cf3j_absoluto % 100), 2, '0', STR_PAD_LEFT);
    }

    // Formato para mostrar: coma de miles y punto decimal (1,050.00; un saldo negativo, -1,050.00)
    public static function mostrar(int $cf3j_centavos): string
    {
        $cf3j_absoluto = abs($cf3j_centavos);

        return ($cf3j_centavos < 0 ? '-' : '').number_format(intdiv($cf3j_absoluto, 100), 0, '.', ',').'.'.str_pad((string) ($cf3j_absoluto % 100), 2, '0', STR_PAD_LEFT);
    }

    // Literal del monto: 105050 centavos en BOB → "UN MIL CINCUENTA 50/100 BOLIVIANOS"
    public static function literal(int $cf3j_centavos, string $cf3j_moneda = 'BOB'): string
    {
        $cf3j_enteros = intdiv($cf3j_centavos, 100);
        $cf3j_texto = $cf3j_enteros === 0 ? 'CERO' : self::numeroEnLetras($cf3j_enteros);
        $cf3j_fraccion = str_pad((string) ($cf3j_centavos % 100), 2, '0', STR_PAD_LEFT);

        return trim("{$cf3j_texto} {$cf3j_fraccion}/100 ".(self::MONEDAS_LITERAL[$cf3j_moneda] ?? $cf3j_moneda));
    }

    // Número entero (hasta billones) en letras
    private static function numeroEnLetras(int $cf3j_numero): string
    {
        $cf3j_billones = intdiv($cf3j_numero, 10 ** 12);
        $cf3j_millones = intdiv($cf3j_numero % 10 ** 12, 10 ** 6);
        $cf3j_resto = $cf3j_numero % 10 ** 6;

        $cf3j_partes = [];

        if ($cf3j_billones > 0) {
            $cf3j_partes[] = $cf3j_billones === 1 ? 'UN BILLÓN' : self::hastaMillon($cf3j_billones, true).' BILLONES';
        }

        if ($cf3j_millones > 0) {
            $cf3j_partes[] = $cf3j_millones === 1 ? 'UN MILLÓN' : self::hastaMillon($cf3j_millones, true).' MILLONES';
        }

        if ($cf3j_resto > 0) {
            $cf3j_partes[] = self::hastaMillon($cf3j_resto, false);
        }

        return implode(' ', $cf3j_partes);
    }

    // Número de 1 a 999.999 (con apócope "UN" cuando le sigue un sustantivo)
    private static function hastaMillon(int $cf3j_numero, bool $cf3j_apocope): string
    {
        $cf3j_miles = intdiv($cf3j_numero, 1000);
        $cf3j_resto = $cf3j_numero % 1000;
        $cf3j_partes = [];

        if ($cf3j_miles > 0) {
            // En los documentos contables se escribe "UN MIL" para que no se pueda anteponer otra cifra
            $cf3j_partes[] = self::hastaMil($cf3j_miles, true).' MIL';
        }

        if ($cf3j_resto > 0) {
            $cf3j_partes[] = self::hastaMil($cf3j_resto, $cf3j_apocope);
        }

        return implode(' ', $cf3j_partes);
    }

    // Número de 1 a 999
    private static function hastaMil(int $cf3j_numero, bool $cf3j_apocope): string
    {
        if ($cf3j_numero === 100) {
            return 'CIEN';
        }

        $cf3j_centena = intdiv($cf3j_numero, 100);
        $cf3j_resto = $cf3j_numero % 100;
        $cf3j_partes = [];

        if ($cf3j_centena > 0) {
            $cf3j_partes[] = self::CENTENAS[$cf3j_centena];
        }

        if ($cf3j_resto > 0) {
            $cf3j_partes[] = self::hastaCien($cf3j_resto, $cf3j_apocope);
        }

        return implode(' ', $cf3j_partes);
    }

    // Número de 1 a 99
    private static function hastaCien(int $cf3j_numero, bool $cf3j_apocope): string
    {
        if ($cf3j_numero < 30) {
            $cf3j_texto = self::UNIDADES[$cf3j_numero];
        } else {
            $cf3j_unidad = $cf3j_numero % 10;
            $cf3j_texto = self::DECENAS[intdiv($cf3j_numero, 10)].($cf3j_unidad > 0 ? ' Y '.self::UNIDADES[$cf3j_unidad] : '');
        }

        if ($cf3j_apocope) {
            $cf3j_texto = preg_replace(['/VEINTIUNO$/u', '/UNO$/u'], ['VEINTIÚN', 'UN'], $cf3j_texto);
        }

        return $cf3j_texto;
    }
}
