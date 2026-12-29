<?php

namespace App\Support;

use App\Models\AuditoriaRegistro;
use App\Models\Comprobante;
use App\Models\ComprobanteEscaneado;
use App\Models\Cotizacion;
use App\Models\Cuenta;
use App\Models\DetalleComprobante;
use App\Models\DocumentoGeneral;
use App\Models\DocumentoIdentidad;
use App\Models\Entidad;
use App\Models\Gestion;
use App\Models\Personal;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Spatie\Permission\Models\Role;

// Anota en la auditoría lo que hace cada usuario: compara la «foto» de los datos antes y después del cambio.
// Va siempre en la misma transacción que el cambio: se guardan los dos o ninguno
class Auditoria
{
    // Módulos del filtro: etiqueta y tablas que abarcan
    public const MODULOS = [
        'comprobantes' => ['etiqueta' => 'Comprobantes', 'tablas' => ['comprobantes', 'comprobantes_escaneados']],
        'gestiones' => ['etiqueta' => 'Gestiones', 'tablas' => ['gestiones']],
        'plan_cuentas' => ['etiqueta' => 'Plan de cuentas', 'tablas' => ['plan_cuentas']],
        'entidades' => ['etiqueta' => 'Entidades', 'tablas' => ['entidades', 'documentos_identidad_entidad']],
        'documentos_generales' => ['etiqueta' => 'Documentos generales', 'tablas' => ['documentos_generales']],
        'cotizaciones' => ['etiqueta' => 'Cotizaciones', 'tablas' => ['cotizaciones']],
        'personal' => ['etiqueta' => 'Personal', 'tablas' => ['personal']],
        'usuarios' => ['etiqueta' => 'Usuarios', 'tablas' => ['usuarios']],
        'roles' => ['etiqueta' => 'Roles', 'tablas' => ['roles']],
    ];

    // Módulo con el que abre la pantalla y valor del filtro para verlos todos
    public const MODULO_DEFECTO = 'comprobantes';

    public const TODOS = 'todos';

    // Nombre visible de cada tabla
    public const TABLAS = [
        'comprobantes' => 'Comprobante',
        'comprobantes_escaneados' => 'Comprobante escaneado',
        'gestiones' => 'Gestión',
        'plan_cuentas' => 'Cuenta',
        'entidades' => 'Entidad',
        'documentos_identidad_entidad' => 'Documento de identidad',
        'documentos_generales' => 'Documento general',
        'cotizaciones' => 'Cotización',
        'personal' => 'Personal',
        'usuarios' => 'Usuario',
        'roles' => 'Rol',
    ];

    // Acciones: valor guardado => etiqueta
    public const ACCIONES = [
        'CREAR' => 'Registró',
        'EDITAR' => 'Editó',
        'ANULAR' => 'Anuló',
        'ELIMINAR' => 'Eliminó',
        'ACTIVAR' => 'Activó',
        'DESACTIVAR' => 'Desactivó',
        'SUBIR' => 'Subió',
        'REEMPLAZAR' => 'Reemplazó',
        'CERRAR' => 'Cerró',
        'REABRIR' => 'Reabrió',
        'RESTABLECER' => 'Restableció contraseña',
    ];

    // Etiqueta de cada campo
    public const CAMPOS = [
        'acepta_movimiento' => 'Acepta movimiento',
        'apellidos' => 'Apellidos',
        'archivo' => 'Archivo PDF',
        'cargo' => 'Cargo',
        'ci' => 'CI',
        'clase_asiento' => 'Clase de asiento',
        'codigo_cuenta' => 'Código',
        'cuenta_padre' => 'Cuenta padre',
        'datos_adicionales' => 'Datos adicionales',
        'descripcion' => 'Descripción',
        'descripcion_uso' => 'Descripción de uso',
        'destinatario' => 'Razón social',
        'detalles' => 'Líneas del comprobante',
        'email' => 'Correo',
        'escaneado' => 'Escaneado firmado',
        'estado' => 'Estado',
        'fecha' => 'Fecha',
        'fecha_documento' => 'Fecha del documento',
        'flujo_efectivo' => 'Flujo de efectivo',
        'glosa_general' => 'Glosa',
        'moneda' => 'Moneda',
        'nit_ci' => 'NIT o CI',
        'nivel' => 'Nivel',
        'nombre' => 'Nombre',
        'nombre_cuenta' => 'Nombre de la cuenta',
        'nombres' => 'Nombres',
        'numero' => 'Número',
        'numero_documento' => 'Número de documento',
        'origen' => 'Origen',
        'password' => 'Contraseña',
        'permisos' => 'Permisos',
        'personal' => 'Personal',
        'razon_social' => 'Razón social',
        'relacionado' => 'Persona o empresa',
        'rol' => 'Rol',
        'subcuentas' => 'Subcuentas incluidas',
        'subido_por' => 'Subido por',
        'tipo' => 'Tipo',
        'tipo_cambio' => 'Tipo de cambio',
        'tipo_cierre' => 'Tipo de cierre',
        'tipo_comprobante' => 'Tipo de comprobante',
        'tipo_documento' => 'Tipo de documento',
        'tipo_entidad' => 'Tipo de entidad',
        'titulo' => 'Título',
        'valor_ufv' => 'UFV',
        'valor_usd' => 'Dólar',
    ];

    // Campos que se guardan como lista en JSON
    public const CAMPOS_LISTA = ['detalles', 'permisos'];

    // Guarda algo nuevo y lo anota
    public static function crear(callable $cf3j_guardar, string $cf3j_accion = 'CREAR'): Model
    {
        return DB::transaction(function () use ($cf3j_guardar, $cf3j_accion) {
            $cf3j_modelo = $cf3j_guardar();
            self::registrar($cf3j_accion, $cf3j_modelo, [], self::foto($cf3j_modelo->refresh())); // refresh: trae los valores por defecto de la base

            return $cf3j_modelo;
        });
    }

    // Guarda un cambio en un modelo que ya existe y anota lo que cambió
    public static function editar(Model $cf3j_modelo, callable $cf3j_guardar, string $cf3j_accion = 'EDITAR'): void
    {
        DB::transaction(function () use ($cf3j_modelo, $cf3j_guardar, $cf3j_accion) {
            // Se lee otra vez y bloqueado: el modelo de la petición pudo quedar viejo si otra persona lo cambió
            $cf3j_antes = self::foto($cf3j_modelo->newQuery()->lockForUpdate()->findOrFail($cf3j_modelo->getKey()));
            $cf3j_guardar();
            self::registrar($cf3j_accion, $cf3j_modelo, $cf3j_antes, self::foto($cf3j_modelo->refresh()));
        });
    }

    // Anota una acción con los campos distintos entre las dos fotos; si nada cambió, no anota nada
    public static function registrar(string $cf3j_accion, Model $cf3j_modelo, array $cf3j_antes, array $cf3j_despues, ?string $cf3j_motivo = null, bool $cf3j_porSistema = false): ?AuditoriaRegistro
    {
        if (! isset(self::ACCIONES[$cf3j_accion])) {
            throw new InvalidArgumentException("Acción de auditoría desconocida: {$cf3j_accion}.");
        }

        if (DB::transactionLevel() === 0) {
            throw new LogicException('La auditoría se anota en la misma transacción que el cambio.');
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

        $cf3j_registro = AuditoriaRegistro::create([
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
            $cf3j_modelo instanceof Cuenta => [
                ...$cf3j_modelo->only(['codigo_cuenta', 'nombre_cuenta', 'descripcion_uso', 'nivel']),
                'cuenta_padre' => ($cf3j_padre = $cf3j_modelo->padre()->first()) ? "{$cf3j_padre->codigo_cuenta} {$cf3j_padre->nombre_cuenta}" : null,
                'flujo_efectivo' => $cf3j_modelo->flujo_efectivo,
                'acepta_movimiento' => $cf3j_modelo->acepta_movimiento ? 'SÍ' : 'NO',
                'estado' => self::estado($cf3j_modelo->estado),
            ],
            $cf3j_modelo instanceof Entidad => [
                ...$cf3j_modelo->only(['tipo_entidad', 'tipo_documento', 'nit_ci', 'razon_social']),
                'estado' => self::estado($cf3j_modelo->estado),
            ],
            $cf3j_modelo instanceof DocumentoIdentidad => ['tipo' => $cf3j_modelo->tipo, 'archivo' => basename($cf3j_modelo->ruta_archivo)],
            $cf3j_modelo instanceof DocumentoGeneral => [
                'tipo' => $cf3j_modelo->nombreTipo(),
                ...$cf3j_modelo->only(['titulo', 'numero']),
                'fecha_documento' => $cf3j_modelo->fecha_documento?->format('d/m/Y'),
                ...$cf3j_modelo->only(['relacionado', 'descripcion']),
                'datos_adicionales' => implode('; ', array_map(fn (array $cf3j_dato) => "{$cf3j_dato['dato']}: {$cf3j_dato['valor']}", $cf3j_modelo->datos_adicionales ?? [])),
                'archivo' => basename($cf3j_modelo->ruta_archivo),
                'subido_por' => $cf3j_modelo->usuario()->first()?->email,
            ],
            $cf3j_modelo instanceof Cotizacion => [
                'fecha' => $cf3j_modelo->fecha->format('d/m/Y'),
                ...$cf3j_modelo->only(['valor_usd', 'valor_ufv', 'origen']),
            ],
            $cf3j_modelo instanceof Personal => [
                ...$cf3j_modelo->only(['ci', 'nombres', 'apellidos', 'cargo']),
                'estado' => self::estado($cf3j_modelo->estado),
            ],
            // La contraseña nunca entra en la foto
            $cf3j_modelo instanceof Usuario => [
                'personal' => $cf3j_modelo->personal()->first()?->nombre_completo,
                'email' => $cf3j_modelo->email,
                'rol' => $cf3j_modelo->roles()->value('name'),
                'estado' => self::estado($cf3j_modelo->estado),
            ],
            $cf3j_modelo instanceof Role => ['nombre' => $cf3j_modelo->name, 'permisos' => $cf3j_modelo->permissions()->orderBy('name')->pluck('name')->all()],
            default => throw new InvalidArgumentException('La auditoría no conoce el modelo '.$cf3j_modelo::class.'.'),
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
            $cf3j_modelo instanceof Cuenta => "{$cf3j_modelo->codigo_cuenta} {$cf3j_modelo->nombre_cuenta}",
            $cf3j_modelo instanceof Entidad => $cf3j_modelo->razon_social,
            $cf3j_modelo instanceof DocumentoIdentidad => "{$cf3j_modelo->tipo} de ".$cf3j_modelo->entidad()->first()->razon_social,
            $cf3j_modelo instanceof DocumentoGeneral => $cf3j_modelo->titulo,
            $cf3j_modelo instanceof Cotizacion => 'Cotización del '.$cf3j_modelo->fecha->format('d/m/Y'),
            $cf3j_modelo instanceof Personal => $cf3j_modelo->nombre_completo,
            $cf3j_modelo instanceof Usuario => $cf3j_modelo->email,
            $cf3j_modelo instanceof Role => $cf3j_modelo->name,
            default => (string) $cf3j_modelo->getKey(),
        };
    }

    // Estado de las tablas que se activan y desactivan
    private static function estado(bool $cf3j_activo): string
    {
        return $cf3j_activo ? 'ACTIVO' : 'INACTIVO';
    }

    // Valor como se guarda: lo vacío es nulo y las listas van en JSON
    private static function texto(mixed $cf3j_valor): ?string
    {
        return match (true) {
            $cf3j_valor === null, $cf3j_valor === '', $cf3j_valor === [] => null,
            is_array($cf3j_valor) => json_encode($cf3j_valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            default => (string) $cf3j_valor,
        };
    }
}
