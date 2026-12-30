<?php

namespace App\Support;

use App\Models\Comprobante;
use App\Models\ComprobanteEscaneado;
use App\Models\Cotizacion;
use App\Models\DetalleComprobante;
use App\Models\Gestion;
use App\Models\SeguimientoRegistro;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

// Anota quién cambia los comprobantes (con su escaneado) y las gestiones, lo único que se supervisa: compara la «foto» de los datos antes y después del cambio.
// Va siempre en la misma transacción que el cambio: se guardan los dos o ninguno
class Seguimiento
{
    // Módulos del filtro: etiqueta y tablas que abarcan
    public const MODULOS = [
        'todos' => ['etiqueta' => 'Comprobantes y gestiones', 'tablas' => ['comprobantes', 'comprobantes_escaneados', 'gestiones']],
        'comprobantes' => ['etiqueta' => 'Comprobantes', 'tablas' => ['comprobantes', 'comprobantes_escaneados']],
        'gestiones' => ['etiqueta' => 'Gestiones', 'tablas' => ['gestiones']],
    ];

    // Módulo con el que abre la pantalla
    public const MODULO_DEFECTO = 'todos';

    // Nombre visible de cada tabla
    public const TABLAS = [
        'comprobantes' => 'Comprobante',
        'comprobantes_escaneados' => 'Comprobante escaneado',
        'gestiones' => 'Gestión',
    ];

    // Acciones: valor guardado => etiqueta
    public const ACCIONES = [
        'CREAR' => 'Registró',
        'EDITAR' => 'Editó',
        'ANULAR' => 'Anuló',
        'SUBIR' => 'Subió',
        'REEMPLAZAR' => 'Reemplazó',
        'CERRAR' => 'Cerró',
        'REABRIR' => 'Reabrió',
    ];

    // Etiqueta de cada campo
    public const CAMPOS = [
        'archivo' => 'Archivo PDF',
        'clase_asiento' => 'Clase de asiento',
        'destinatario' => 'Razón social',
        'detalles' => 'Líneas del comprobante',
        'escaneado' => 'Escaneado firmado',
        'estado' => 'Estado',
        'fecha' => 'Fecha',
        'glosa_general' => 'Glosa',
        'moneda' => 'Moneda',
        'numero' => 'Número',
        'numero_documento' => 'Número de documento',
        'tipo_cambio' => 'Tipo de cambio',
        'tipo_cierre' => 'Tipo de cierre',
        'tipo_comprobante' => 'Tipo de comprobante',
        'tipo_documento' => 'Tipo de documento',
    ];

    // Guarda algo nuevo y lo anota
    public static function crear(callable $cf3j_guardar, string $cf3j_accion = 'CREAR'): Model
    {
        return DB::transaction(function () use ($cf3j_guardar, $cf3j_accion) {
            $cf3j_modelo = $cf3j_guardar();
            self::registrar($cf3j_accion, $cf3j_modelo, [], self::foto($cf3j_modelo->refresh())); // refresh: trae los valores por defecto de la base

            return $cf3j_modelo;
        });
    }

    // Anota una acción con los campos distintos entre las dos fotos; si nada cambió, no anota nada
    public static function registrar(string $cf3j_accion, Model $cf3j_modelo, array $cf3j_antes, array $cf3j_despues, ?string $cf3j_motivo = null, bool $cf3j_porSistema = false): ?SeguimientoRegistro
    {
        if (! isset(self::ACCIONES[$cf3j_accion])) {
            throw new InvalidArgumentException("Acción de seguimiento desconocida: {$cf3j_accion}.");
        }

        if (DB::transactionLevel() === 0) {
            throw new LogicException('El seguimiento se anota en la misma transacción que el cambio.');
        }

        $cf3j_cambios = [];
        foreach (array_keys($cf3j_antes + $cf3j_despues) as $cf3j_campo) {
            $cf3j_anterior = self::texto($cf3j_antes[$cf3j_campo] ?? null);
            $cf3j_nuevo = self::texto($cf3j_despues[$cf3j_campo] ?? null);

            if ($cf3j_anterior !== $cf3j_nuevo) {
                $cf3j_cambios[] = ['campo' => $cf3j_campo, 'valor_anterior' => $cf3j_anterior, 'valor_nuevo' => $cf3j_nuevo];
            }
        }

        if ($cf3j_cambios === []) {
            return null;
        }

        $cf3j_registro = SeguimientoRegistro::create([
            'usuario_id' => $cf3j_porSistema ? null : Auth::id(),
            'tabla_afectada' => $cf3j_modelo->getTable(),
            'registro_id' => $cf3j_modelo->getKey(),
            'comprobante_id' => match (true) {
                $cf3j_modelo instanceof Comprobante => $cf3j_modelo->id,
                $cf3j_modelo instanceof ComprobanteEscaneado => $cf3j_modelo->comprobante_id,
                default => null,
            },
            'referencia' => mb_substr(self::referencia($cf3j_modelo), 0, 150),
            'accion' => $cf3j_accion,
            'fecha_hora' => now(),
            'ip_address' => $cf3j_porSistema ? null : request()->ip(),
            'motivo' => $cf3j_motivo,
        ]);
        $cf3j_registro->detalles()->createMany($cf3j_cambios);

        return $cf3j_registro;
    }

    // Datos de un modelo tal como se leen en ese momento, con los nombres de lo relacionado (después pueden cambiar)
    public static function foto(Model $cf3j_modelo): array
    {
        return match (true) {
            $cf3j_modelo instanceof Comprobante => self::fotoComprobante($cf3j_modelo),
            $cf3j_modelo instanceof ComprobanteEscaneado => ['archivo' => basename($cf3j_modelo->ruta_archivo)],
            $cf3j_modelo instanceof Gestion => $cf3j_modelo->only(['estado', 'tipo_cierre']),
            default => throw new InvalidArgumentException('El seguimiento no conoce el modelo '.$cf3j_modelo::class.'.'),
        };
    }

    // Cabecera y líneas de un comprobante; la cuenta lleva el código y el nombre que tiene ese día
    private static function fotoComprobante(Comprobante $cf3j_comprobante): array
    {
        $cf3j_destinatario = $cf3j_comprobante->entidad()->first()?->razon_social ?? $cf3j_comprobante->personal()->first()?->nombre_completo;

        return [
            'tipo_comprobante' => $cf3j_comprobante->tipo_comprobante,
            'numero' => $cf3j_comprobante->numeroFormateado(),
            'fecha' => $cf3j_comprobante->fecha->format('d/m/Y'),
            'clase_asiento' => $cf3j_comprobante->clase_asiento,
            'destinatario' => $cf3j_destinatario,
            'moneda' => $cf3j_comprobante->moneda,
            'tipo_cambio' => Cotizacion::sinCeros($cf3j_comprobante->tipo_cambio),
            'tipo_documento' => $cf3j_comprobante->tipo_documento,
            'numero_documento' => $cf3j_comprobante->numero_documento,
            'glosa_general' => $cf3j_comprobante->glosa_general,
            'estado' => $cf3j_comprobante->estado,
            'detalles' => $cf3j_comprobante->detalles()->with('cuenta')->orderBy('orden')->get()
                ->map(fn (DetalleComprobante $cf3j_detalle) => [
                    'cuenta' => "{$cf3j_detalle->cuenta->codigo_cuenta} {$cf3j_detalle->cuenta->nombre_cuenta}",
                    'glosa' => $cf3j_detalle->glosa_linea,
                    'debe' => $cf3j_detalle->debe,
                    'haber' => $cf3j_detalle->haber,
                ])->all(),
        ];
    }

    // Texto con el que se reconoce y se busca lo afectado
    private static function referencia(Model $cf3j_modelo): string
    {
        return match (true) {
            $cf3j_modelo instanceof Comprobante => $cf3j_modelo->numeroFormateado(),
            $cf3j_modelo instanceof ComprobanteEscaneado => $cf3j_modelo->comprobante()->first()->numeroFormateado(),
            $cf3j_modelo instanceof Gestion => "Gestión {$cf3j_modelo->anio}",
            default => (string) $cf3j_modelo->getKey(),
        };
    }

    // Valor como se guarda: lo vacío es nulo y las líneas van en JSON
    private static function texto(mixed $cf3j_valor): ?string
    {
        return match (true) {
            $cf3j_valor === null, $cf3j_valor === '', $cf3j_valor === [] => null,
            is_array($cf3j_valor) => json_encode($cf3j_valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            default => (string) $cf3j_valor,
        };
    }
}
