<?php

namespace App\Models;

use App\Support\Auditoria;
use App\Support\CotizacionesApi;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

// Valor del dólar y de la UFV de un día. Se obtiene una sola vez de la API y queda guardado; si falla, se registra a mano
#[Table('cotizaciones', timestamps: false)]
#[Fillable(['fecha', 'valor_ufv', 'valor_usd', 'origen'])]
class Cotizacion extends Model
{
    public const ORIGEN_API = 'API';

    public const ORIGEN_MANUAL = 'MANUAL';

    // Minutos que se espera para volver a consultar sola una fecha que falló (el botón de la pantalla no espera)
    public const MINUTOS_ESPERA = 5;

    // Conversión de tipos de las columnas
    protected function casts(): array
    {
        return [
            'valor_ufv' => 'decimal:5',
            'valor_usd' => 'decimal:4',
        ];
    }

    // La fecha se guarda siempre sin hora, para que el índice único la compare igual en cualquier base de datos
    protected function fecha(): Attribute
    {
        return Attribute::make(
            get: fn (string $cf3j_valor) => Carbon::parse($cf3j_valor),
            set: fn (mixed $cf3j_valor) => Carbon::parse($cf3j_valor)->toDateString(),
        );
    }

    // Cotización guardada de una fecha "AAAA-MM-DD" (null si no hay)
    public static function guardada(string $cf3j_fecha): ?self
    {
        return self::query()->where('fecha', $cf3j_fecha)->first();
    }

    // Cotización de una fecha: la guardada o, si falta, la de la API; null si es futura o la API no respondió
    public static function delDia(string $cf3j_fecha): ?self
    {
        $cf3j_cotizacion = self::guardada($cf3j_fecha);
        $cf3j_claveFallo = "cotizaciones.fallo.{$cf3j_fecha}";

        if ($cf3j_cotizacion || $cf3j_fecha > now()->toDateString() || Cache::has($cf3j_claveFallo)) {
            return $cf3j_cotizacion;
        }

        try {
            return self::traerDeApi($cf3j_fecha);
        } catch (RuntimeException $cf3j_error) {
            Log::warning("Cotización del {$cf3j_fecha}: {$cf3j_error->getMessage()}");
            Cache::put($cf3j_claveFallo, true, now()->addMinutes(self::MINUTOS_ESPERA));

            return null;
        }
    }

    // Consulta la API y guarda la cotización de la fecha; lanza RuntimeException si no se pudo. Con $cf3j_reemplazar la pidió
    // un usuario con el botón: cambia la que hubiera y queda en la auditoría
    public static function traerDeApi(string $cf3j_fecha, bool $cf3j_reemplazar = false): self
    {
        $cf3j_datos = [...(new CotizacionesApi)->obtener($cf3j_fecha), 'origen' => self::ORIGEN_API];

        // createOrFirst: si dos personas la piden a la vez, el índice único deja una sola fila
        if (! $cf3j_reemplazar) {
            return self::guardada($cf3j_fecha) ?? self::createOrFirst(['fecha' => $cf3j_fecha], $cf3j_datos);
        }

        // Si otra persona la registra en ese momento, el índice único lo rechaza y el segundo intento ya la encuentra
        return retry(2, fn () => DB::transaction(function () use ($cf3j_fecha, $cf3j_datos) {
            $cf3j_cotizacion = self::query()->where('fecha', $cf3j_fecha)->lockForUpdate()->first();
            $cf3j_fotoAntes = $cf3j_cotizacion ? Auditoria::foto($cf3j_cotizacion) : [];
            $cf3j_cotizacion ? $cf3j_cotizacion->update($cf3j_datos) : $cf3j_cotizacion = self::create(['fecha' => $cf3j_fecha, ...$cf3j_datos]);
            Auditoria::registrar($cf3j_fotoAntes === [] ? 'CREAR' : 'EDITAR', $cf3j_cotizacion, $cf3j_fotoAntes, Auditoria::foto($cf3j_cotizacion));

            return $cf3j_cotizacion;
        }), 0, fn ($cf3j_error) => $cf3j_error instanceof UniqueConstraintViolationException);
    }

    // Valor sin ceros de sobra, con 2 decimales como mínimo: 11.7100 → 11.71
    public static function sinCeros(?string $cf3j_valor): string
    {
        return $cf3j_valor === null ? '' : preg_replace('/(\.\d{2}\d*?)0+$/', '$1', $cf3j_valor);
    }
}
