<?php

namespace App\Support;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

// Consulta el dólar oficial y la UFV de una fecha en la API de cucu, que republica los datos del BCB (config/services.php)
class CotizacionesApi
{
    // Días hacia atrás que puede tener el dólar publicado: rige también en fines de semana y feriados largos
    public const DIAS_VIGENCIA = 7;

    // Valores de la fecha como texto decimal; si algo falla o no es confiable, lanza RuntimeException con el motivo en español
    public function obtener(string $cf3j_fecha): array
    {
        // Las fechas pasadas van en ?fecha=; la de hoy se pide sin él porque así la API avisa si su dato está desactualizado
        $cf3j_parametros = $cf3j_fecha === now()->toDateString() ? [] : ['fecha' => $cf3j_fecha];
        $cf3j_url = rtrim(config('services.cotizaciones.url'), '/');

        // Las dos consultas a la vez, con poco tiempo de espera para no detener la pantalla
        $cf3j_respuestas = Http::pool(fn (Pool $cf3j_grupo) => [
            $cf3j_grupo->as('oficial')->acceptJson()->connectTimeout(3)->timeout(6)->get("{$cf3j_url}/tc/oficial", $cf3j_parametros),
            $cf3j_grupo->as('ufv')->acceptJson()->connectTimeout(3)->timeout(6)->get("{$cf3j_url}/tc/ufv", $cf3j_parametros),
        ]);

        $cf3j_dolar = $this->datos($cf3j_respuestas['oficial'], 'tc_oficial', 'el dólar');
        $cf3j_ufv = $this->datos($cf3j_respuestas['ufv'], 'ufv', 'la UFV');

        // Antes del 29/06/2026 el BCB fijaba compra y venta, y la API solo tiene la compra: no se adivina cuál usar
        if (($cf3j_dolar['regimen'] ?? null) !== 'flexible') {
            throw new RuntimeException('Para esa fecha la API solo tiene el dólar de compra ('.$cf3j_dolar['valor'].') y la UFV ('.$cf3j_ufv['valor'].'). Registre la cotización a mano.');
        }

        // La UFV es de cada día exacto; el dólar puede venir del último día hábil
        $cf3j_masAntigua = Carbon::parse($cf3j_fecha)->subDays(self::DIAS_VIGENCIA)->toDateString();
        $cf3j_fechaDolar = $cf3j_dolar['fecha'] ?? '';

        if (($cf3j_ufv['fecha'] ?? '') !== $cf3j_fecha || $cf3j_fechaDolar > $cf3j_fecha || $cf3j_fechaDolar < $cf3j_masAntigua) {
            throw new RuntimeException('La API todavía no tiene los valores de esa fecha.');
        }

        return [
            'valor_usd' => sprintf('%.4F', $cf3j_dolar['valor']),
            'valor_ufv' => sprintf('%.5F', $cf3j_ufv['valor']),
        ];
    }

    // Bloque de datos de una respuesta, ya revisado: número mayor a cero y vigente
    private function datos(mixed $cf3j_respuesta, string $cf3j_clave, string $cf3j_nombre): array
    {
        // Sin conexión, Http::pool devuelve la excepción en lugar de la respuesta
        if (! $cf3j_respuesta instanceof Response) {
            throw new RuntimeException('No hay conexión con la API de cotizaciones.');
        }

        if (! $cf3j_respuesta->successful()) {
            throw new RuntimeException($cf3j_respuesta->status() === 404
                ? "La API no tiene {$cf3j_nombre} de esa fecha."
                : 'La API de cotizaciones no está disponible (error '.$cf3j_respuesta->status().').');
        }

        $cf3j_datos = $cf3j_respuesta->json($cf3j_clave);
        $cf3j_valor = $cf3j_datos['valor'] ?? null;

        if ((! is_int($cf3j_valor) && ! is_float($cf3j_valor)) || $cf3j_valor <= 0 || $cf3j_valor >= 100000) {
            throw new RuntimeException("La API devolvió un valor no válido para {$cf3j_nombre}.");
        }

        if (($cf3j_datos['desactualizado'] ?? false) === true) {
            throw new RuntimeException("La API todavía no tiene {$cf3j_nombre} de hoy.");
        }

        return $cf3j_datos;
    }
}
