<?php

namespace App\Reportes;

use App\Models\Comprobante;
use App\Models\Gestion;
use Illuminate\Support\Carbon;
use Throwable;

// Período de un reporte: del día "desde" al día "hasta", dentro de una sola gestión visible; por defecto, el mes actual
class Periodo
{
    private function __construct(
        public readonly int $gestion,
        public readonly Carbon $desde,
        public readonly Carbon $hasta,
    ) {}

    // Período pedido en la dirección; si falta una fecha o no existe, el mes actual completo
    public static function desdeFiltros(string $cf3j_desde = '', string $cf3j_hasta = ''): self
    {
        $cf3j_fechas = [self::fecha($cf3j_desde), self::fecha($cf3j_hasta)];

        if (in_array(null, $cf3j_fechas, true)) {
            $cf3j_fechas = [now()->startOfMonth(), now()->endOfMonth()->startOfDay()];
        }

        // Si llegan al revés se ordenan, y se recortan a las gestiones visibles
        sort($cf3j_fechas);
        [$cf3j_inicio, $cf3j_fin] = array_map(
            fn (Carbon $cf3j_fecha) => $cf3j_fecha->copy()->max(self::fechaMinima())->min(self::fechaMaxima()),
            $cf3j_fechas,
        );

        // Un libro no mezcla gestiones: vale la de la última fecha
        return new self($cf3j_fin->year, $cf3j_inicio->max($cf3j_fin->copy()->startOfYear()), $cf3j_fin);
    }

    // Del 1 de enero al día indicado de la misma gestión; sin una fecha válida, hasta hoy
    public static function desdeInicioDeGestion(string $cf3j_hasta = ''): self
    {
        $cf3j_fin = (self::fecha($cf3j_hasta) ?? now()->startOfDay())->max(self::fechaMinima())->min(self::fechaMaxima());

        return new self($cf3j_fin->year, $cf3j_fin->copy()->startOfYear(), $cf3j_fin);
    }

    // Corte de un estado financiero: del 1 de enero a la fecha indicada; sin ella, el 31 de diciembre de la gestión anterior si se pide, o hoy
    public static function alCorte(string $cf3j_hasta = '', string $cf3j_gestion = ''): self
    {
        if (self::fecha($cf3j_hasta) === null && $cf3j_gestion === (string) Gestion::anioAnterior()) {
            $cf3j_hasta = "{$cf3j_gestion}-12-31";
        }

        return self::desdeInicioDeGestion($cf3j_hasta);
    }

    // Una gestión completa, aunque ya no sea visible (para arrastrar sus saldos)
    public static function gestionCompleta(int $cf3j_anio): self
    {
        return new self($cf3j_anio, Carbon::create($cf3j_anio, 1, 1)->startOfDay(), Carbon::create($cf3j_anio, 12, 31)->startOfDay());
    }

    // ¿Termina el 31 de diciembre?
    public function esAnual(): bool
    {
        return $this->hasta->format('m-d') === '12-31';
    }

    // Primer día que se puede elegir: el 1 de enero de la gestión anterior
    public static function fechaMinima(): Carbon
    {
        return Carbon::create(Gestion::anioAnterior(), 1, 1)->startOfDay();
    }

    // Último día que se puede elegir: el 31 de diciembre de la gestión en curso
    public static function fechaMaxima(): Carbon
    {
        return Carbon::create(Gestion::anioActual(), 12, 31)->startOfDay();
    }

    // Texto del encabezado: "Del 05/04/2026 al 13/05/2026"
    public function texto(): string
    {
        return 'Del '.$this->desde->format('d/m/Y').' al '.$this->hasta->format('d/m/Y');
    }

    // Texto con los meses en letras: "Del 1 de Enero de 2026 al 10 de Diciembre de 2026"
    public function textoLargo(): string
    {
        return 'Del '.self::enLetras($this->desde).' al '.self::enLetras($this->hasta);
    }

    // Fecha de corte de un estado financiero: "Al 31 de Diciembre de 2026"
    public function textoCorte(): string
    {
        return 'Al '.self::enLetras($this->hasta);
    }

    // Fecha de un estado que resume la gestión: "Por el periodo terminado al 31 de Diciembre de 2026"
    public function textoTerminado(): string
    {
        return 'Por el periodo terminado al '.self::enLetras($this->hasta);
    }

    // Parte del nombre del archivo: "2026-04-05-a-2026-05-13"
    public function paraArchivo(): string
    {
        return $this->desde->format('Y-m-d').'-a-'.$this->hasta->format('Y-m-d');
    }

    // Fecha con el mes en letras: "31 de Diciembre de 2026"
    private static function enLetras(Carbon $cf3j_fecha): string
    {
        return $cf3j_fecha->day.' de '.Comprobante::MESES[$cf3j_fecha->month].' de '.$cf3j_fecha->year;
    }

    // Fecha "AAAA-MM-DD" que exista en el calendario; null si no lo es
    private static function fecha(string $cf3j_texto): ?Carbon
    {
        try {
            $cf3j_fecha = Carbon::createFromFormat('!Y-m-d', $cf3j_texto);
        } catch (Throwable) {
            return null;
        }

        return $cf3j_fecha?->format('Y-m-d') === $cf3j_texto ? $cf3j_fecha : null;
    }
}
