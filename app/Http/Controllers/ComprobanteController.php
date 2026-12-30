<?php

namespace App\Http\Controllers;

use App\Exports\ComprobantePdf;
use App\Http\Controllers\Concerns\PaginaListados;
use App\Http\Requests\AnularComprobanteRequest;
use App\Http\Requests\StoreComprobanteRequest;
use App\Http\Requests\UpdateComprobanteRequest;
use App\Models\Comprobante;
use App\Models\ComprobanteEscaneado;
use App\Models\ComprobanteEscaneadoHistorial;
use App\Models\Cotizacion;
use App\Models\Cuenta;
use App\Models\CuentaEstadoCuenta;
use App\Models\DetalleComprobante;
use App\Models\Entidad;
use App\Models\Gestion;
use App\Models\Personal;
use App\Models\SeguimientoRegistro;
use App\Support\Busqueda;
use App\Support\EnlacesPartidas;
use App\Support\Montos;
use App\Support\Seguimiento;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;

// Comprobantes contables de la gestión en curso y de la anterior: registrar, editar, anular e imprimir (numeración por tipo y mes)
class ComprobanteController extends Controller implements HasMiddleware
{
    use PaginaListados;

    // Mensaje para los comprobantes de otro año
    public const ERROR_OTRA_GESTION = 'El comprobante pertenece a una gestión antigua: solo se consultan los de la gestión en curso y los de la anterior.';

    // Una cuenta de las líneas cambió mientras se llenaba el formulario
    public const ERROR_CUENTA_NO_DISPONIBLE = 'Una de las cuentas se desactivó o ya no acepta movimientos: revise las líneas y vuelva a guardar.';

    // Permisos de Spatie requeridos por cada acción
    public static function middleware(): array
    {
        return [
            new Middleware('permission:comprobantes.ver', only: ['index', 'show', 'copiar']),
            new Middleware('permission:comprobantes.crear', only: ['create', 'store', 'copiar']),
            new Middleware('permission:comprobantes.copiar', only: ['copiar']),
            new Middleware('permission:comprobantes.editar', only: ['edit', 'update']),
            new Middleware('permission:comprobantes.anular', only: ['anular']),
            new Middleware('permission:comprobantes.imprimir', only: ['pdf']),
        ];
    }

    // Listado de una gestión visible (la en curso por defecto o la anterior) con búsqueda, filtros por tipo, estado y mes, y paginación
    public function index(Request $cf3j_peticion): Response
    {
        $cf3j_gestion = $cf3j_peticion->integer('gestion', Gestion::anioActual());
        $cf3j_gestion = Gestion::esVisible($cf3j_gestion) ? $cf3j_gestion : Gestion::anioActual();
        $cf3j_abiertas = Gestion::aniosAbiertos();
        $cf3j_cerrada = ! in_array($cf3j_gestion, $cf3j_abiertas, true);

        $cf3j_filtros = [
            'buscar' => $this->textoFiltro($cf3j_peticion, 'buscar'),
            'tipo' => $this->textoFiltro($cf3j_peticion, 'tipo'),
            'estado' => $this->textoFiltro($cf3j_peticion, 'estado'),
            'mes' => $this->textoFiltro($cf3j_peticion, 'mes'),
            'gestion' => $cf3j_gestion,
            'por_pagina' => $this->porPaginaElegido($cf3j_peticion),
        ];

        $cf3j_comprobantes = Comprobante::query()
            ->with(['entidad:id,razon_social,nit_ci,tipo_entidad', 'personal:id,nombres,apellidos,ci,cargo', 'detalles:id,comprobante_id,debe'])
            ->withExists('escaneado')
            ->where('gestion', $cf3j_gestion)
            ->when($cf3j_filtros['buscar'], fn ($cf3j_consulta, $cf3j_buscar) => $cf3j_consulta->where(fn ($cf3j_subconsulta) => $cf3j_subconsulta
                ->whereRaw(Busqueda::condicion('glosa_general'), [Busqueda::patron($cf3j_buscar)])
                ->when(ctype_digit($cf3j_buscar), fn ($cf3j_porNumero) => $cf3j_porNumero->orWhere('numero_correlativo', (int) $cf3j_buscar))
                ->when(Comprobante::leerNumero($cf3j_buscar), fn ($cf3j_porDocumento, array $cf3j_documento) => $cf3j_porDocumento->orWhere(fn ($cf3j_grupo) => $cf3j_grupo->where($cf3j_documento)))
                ->orWhereHas('entidad', fn ($cf3j_entidad) => Busqueda::enColumnas($cf3j_entidad, ['razon_social', 'nit_ci'], $cf3j_buscar))
                ->orWhereHas('personal', fn ($cf3j_personal) => Busqueda::enColumnas($cf3j_personal, ['nombres', 'apellidos', 'ci'], $cf3j_buscar))))
            ->when(array_key_exists($cf3j_filtros['tipo'], Comprobante::TIPOS), fn ($cf3j_consulta) => $cf3j_consulta->where('tipo_comprobante', $cf3j_filtros['tipo']))
            ->when(in_array($cf3j_filtros['estado'], [Comprobante::ESTADO_VIGENTE, Comprobante::ESTADO_ANULADO], true), fn ($cf3j_consulta) => $cf3j_consulta->where('estado', $cf3j_filtros['estado']))
            ->when(array_key_exists((int) $cf3j_filtros['mes'], Comprobante::MESES), fn ($cf3j_consulta) => $cf3j_consulta->where('mes', (int) $cf3j_filtros['mes']))
            // Del más reciente al más antiguo; en la misma fecha, por número (tipo, mes y correlativo)
            ->orderByDesc('fecha')
            ->orderBy('tipo_comprobante')
            ->orderByDesc('numero_correlativo')
            ->orderByDesc('id')
            ->paginate($this->porPagina($cf3j_peticion))
            ->withQueryString()
            ->through(fn (Comprobante $cf3j_comprobante) => [
                'id' => $cf3j_comprobante->id,
                'tipo_comprobante' => $cf3j_comprobante->tipo_comprobante,
                'numero' => $cf3j_comprobante->numeroFormateado(),
                'fecha' => $cf3j_comprobante->fecha->format('d/m/Y'),
                'destinatario' => $cf3j_comprobante->destinatario(),
                'glosa_general' => $cf3j_comprobante->glosa_general,
                'moneda' => $cf3j_comprobante->moneda,
                'total' => Montos::mostrar($cf3j_comprobante->totalCentavos()),
                'estado' => $cf3j_comprobante->estado,
                // Solo las que no son normales llevan etiqueta en la lista
                'clase_asiento' => $cf3j_comprobante->clase_asiento === Comprobante::CLASE_NORMAL ? null : Comprobante::CLASES_ASIENTO[$cf3j_comprobante->clase_asiento],
                // Todos son de la misma gestión: se consulta una sola vez si está cerrada
                'modificable' => ! $cf3j_comprobante->esAnulado() && ! $cf3j_cerrada,
                'tiene_escaneado' => (bool) $cf3j_comprobante->escaneado_exists,
            ]);

        return Inertia::render('comprobantes/Index', [
            'comprobantes' => $cf3j_comprobantes,
            'filtros' => $cf3j_filtros,
            'gestion' => $cf3j_gestion,
            'gestionCerrada' => $cf3j_cerrada,
            // Gestiones que se pueden elegir: la en curso y la anterior, con su estado
            'gestiones' => array_map(fn (int $cf3j_anio) => ['anio' => $cf3j_anio, 'cerrada' => ! in_array($cf3j_anio, $cf3j_abiertas, true)], Gestion::aniosVisibles()),
            'tipos' => Comprobante::TIPOS,
            // En la gestión en curso, los meses transcurridos; en la anterior, los doce
            'meses' => $cf3j_gestion === Gestion::anioActual()
                ? array_slice(Comprobante::MESES, 0, Carbon::parse(Comprobante::fechaMaxima())->month, true)
                : Comprobante::MESES,
        ]);
    }

    // Formulario de registro
    public function create(Request $cf3j_peticion): Response
    {
        return Inertia::render('comprobantes/Create', $this->datosRegistro($cf3j_peticion));
    }

    // Formulario de registro lleno con los datos de otro comprobante; no guarda nada hasta que el usuario lo revise y guarde
    public function copiar(Request $cf3j_peticion, Comprobante $comprobante): Response|RedirectResponse
    {
        if ($cf3j_bloqueo = $this->bloqueo($comprobante)) {
            return $cf3j_bloqueo;
        }

        $comprobante->load(['entidad', 'personal', 'detalles.cuenta']);

        return Inertia::render('comprobantes/Create', [
            ...$this->datosRegistro($cf3j_peticion, $comprobante->detalles->pluck('cuenta_id')->all()),
            'copia' => $this->datosCopia($comprobante),
        ]);
    }

    // Lo que se repite del original; la fecha, el correlativo, el tipo de cambio y el número de documento son propios de cada comprobante
    private function datosCopia(Comprobante $cf3j_original): array
    {
        $cf3j_destinatario = $cf3j_original->destinatario();
        $cf3j_activo = (bool) ($cf3j_original->personal ?? $cf3j_original->entidad)?->estado;
        $cf3j_avisos = $cf3j_activo ? [] : ["{$cf3j_destinatario['nombre']} está desactivado: elija otra razón social."];

        foreach ($cf3j_original->detalles as $cf3j_indice => $cf3j_detalle) {
            if (! $cf3j_detalle->cuenta->estado || ! $cf3j_detalle->cuenta->acepta_movimiento) {
                $cf3j_avisos[] = 'Línea '.($cf3j_indice + 1).": la cuenta {$cf3j_detalle->cuenta->codigo_cuenta} {$cf3j_detalle->cuenta->nombre_cuenta} ya no está disponible; cámbiela por otra.";
            }
        }

        return [
            'numero' => $cf3j_original->numeroFormateado(),
            'tipo_comprobante' => $cf3j_original->tipo_comprobante,
            // La apertura y el cierre son únicos de cada gestión: no se repiten por copiar
            'clase_asiento' => in_array($cf3j_original->clase_asiento, ['APERTURA', 'CIERRE'], true) ? Comprobante::CLASE_NORMAL : $cf3j_original->clase_asiento,
            'tipo_documento' => $cf3j_original->tipo_documento,
            'glosa_general' => $cf3j_original->glosa_general,
            'destinatario_tipo' => $cf3j_destinatario['tipo'],
            'entidad_id' => $cf3j_activo ? $cf3j_original->entidad_id : null,
            'personal_id' => $cf3j_activo ? $cf3j_original->personal_id : null,
            'detalles' => $this->lineasFormulario($cf3j_original),
            'avisos' => $cf3j_avisos,
        ];
    }

    // Líneas de un comprobante como las usa el formulario (el lado sin monto va vacío)
    private function lineasFormulario(Comprobante $cf3j_comprobante): array
    {
        return $cf3j_comprobante->detalles->map(fn (DetalleComprobante $cf3j_detalle) => [
            'cuenta_id' => $cf3j_detalle->cuenta_id,
            'glosa_linea' => $cf3j_detalle->glosa_linea ?? '',
            'debe' => Montos::aCentavos($cf3j_detalle->debe) > 0 ? $cf3j_detalle->debe : '',
            'haber' => Montos::aCentavos($cf3j_detalle->haber) > 0 ? $cf3j_detalle->haber : '',
        ])->all();
    }

    // Datos de la página de registro, vacía o con una copia
    private function datosRegistro(Request $cf3j_peticion, array $cf3j_cuentasUsadas = []): array
    {
        return [
            ...$this->datosFormulario($cf3j_cuentasUsadas),
            'cotizacion' => $this->cotizacionDiferida($cf3j_peticion, now()->toDateString()),
            'hoy' => now()->toDateString(),
            'entidades' => Entidad::query()->where('estado', true)->orderBy('razon_social')->get(['id', 'nit_ci', 'tipo_documento', 'razon_social', 'tipo_entidad']),
            'personal' => Personal::query()->where('estado', true)->orderBy('apellidos')->orderBy('nombres')->get()
                ->map(fn (Personal $cf3j_personal) => [
                    'id' => $cf3j_personal->id,
                    'ci' => $cf3j_personal->ci,
                    'nombre' => $cf3j_personal->nombre_completo,
                    'cargo' => $cf3j_personal->cargo,
                ]),
            // Siguiente correlativo de cada tipo en cada mes que admite la fecha, por "AAAA-MM" (el definitivo se asigna al guardar)
            'siguientesCorrelativos' => $this->siguientesCorrelativos(),
            // Fecha del vigente más reciente de cada tipo por "AAAA-MM": desde ella se registra con el siguiente correlativo
            'ultimasFechas' => $this->ultimasFechas(),
            // De la gestión anterior abierta solo se registra diciembre (asientos de cierre)
            'gestionAnteriorAbierta' => Comprobante::registraEnGestionAnterior() ? Gestion::anioAnterior() : null,
        ];
    }

    // Registra la cabecera y sus líneas en una transacción; el número (escrito o el siguiente libre) se asigna dentro del bloqueo
    public function store(StoreComprobanteRequest $cf3j_peticion): RedirectResponse
    {
        $cf3j_datos = $cf3j_peticion->validated();
        $cf3j_escrito = $cf3j_datos['numero_correlativo'] ?? null;

        // Si dos personas guardan a la vez y chocan con el índice único, se reintenta con el número siguiente;
        // si el usuario escribió el número, no se cambia: se le avisa
        $cf3j_fecha = Carbon::parse($cf3j_datos['fecha']);
        $cf3j_comprobante = $this->conNumeroLibre($cf3j_escrito !== null, fn () => Gestion::conBloqueo($cf3j_fecha->year, function (Gestion $cf3j_gestion) use ($cf3j_datos, $cf3j_escrito, $cf3j_fecha, $cf3j_peticion) {
            // Con la gestión bloqueada: otra persona pudo cerrarla mientras se llenaba el formulario
            if ($cf3j_gestion->esCerrada()) {
                throw ValidationException::withMessages(['fecha' => Gestion::errorCerrada($cf3j_fecha->year)]);
            }

            $this->bloquearCuentas($cf3j_datos['detalles']);

            $cf3j_correlativo = $cf3j_escrito !== null ? (int) $cf3j_escrito : (int) Comprobante::query()
                ->where('tipo_comprobante', $cf3j_datos['tipo_comprobante'])
                ->where('gestion', $cf3j_fecha->year)
                ->where('mes', $cf3j_fecha->month)
                ->lockForUpdate()
                ->max('numero_correlativo') + 1;

            if ($cf3j_correlativo > Comprobante::MAX_CORRELATIVO) {
                throw ValidationException::withMessages(['numero_correlativo' => Comprobante::ERROR_SIN_NUMEROS]);
            }

            // Otra persona pudo registrar uno del mismo tipo y mes mientras se llenaba el formulario
            if ($cf3j_errorOrden = Comprobante::errorOrden($cf3j_datos['tipo_comprobante'], $cf3j_fecha, $cf3j_correlativo)) {
                throw ValidationException::withMessages(['fecha' => $cf3j_errorOrden]);
            }

            $cf3j_comprobante = Comprobante::create([
                'tipo_comprobante' => $cf3j_datos['tipo_comprobante'],
                'clase_asiento' => $cf3j_datos['clase_asiento'] ?? Comprobante::CLASE_NORMAL,
                'fecha' => $cf3j_datos['fecha'],
                'gestion' => $cf3j_fecha->year,
                'mes' => $cf3j_fecha->month,
                'numero_correlativo' => $cf3j_correlativo,
                'entidad_id' => $cf3j_datos['destinatario_tipo'] === 'entidad' ? $cf3j_datos['entidad_id'] : null,
                'personal_id' => $cf3j_datos['destinatario_tipo'] === 'personal' ? $cf3j_datos['personal_id'] : null,
                'usuario_id' => $cf3j_peticion->user()->id,
                'moneda' => $cf3j_datos['moneda'],
                'tipo_cambio' => $cf3j_datos['tipo_cambio'] ?? null,
                'glosa_general' => $cf3j_datos['glosa_general'],
                'numero_documento' => $cf3j_datos['numero_documento'] ?? null,
                'tipo_documento' => $cf3j_datos['tipo_documento'] ?? null,
                'estado' => Comprobante::ESTADO_VIGENTE,
            ]);

            $this->guardarLineas($cf3j_comprobante, $cf3j_datos['detalles']);
            Seguimiento::registrar('CREAR', $cf3j_comprobante, [], Seguimiento::foto($cf3j_comprobante->refresh()));

            return $cf3j_comprobante;
        }));

        Inertia::flash('success', $cf3j_comprobante->titulo().' registrado. Imprímalo para su firma.');

        return to_route('comprobantes.show', [$cf3j_comprobante, 'imprimir' => 1]);
    }

    // Ficha de solo lectura
    public function show(Request $cf3j_peticion, Comprobante $comprobante): Response|RedirectResponse
    {
        if ($cf3j_bloqueo = $this->bloqueo($comprobante)) {
            return $cf3j_bloqueo;
        }

        $comprobante->load(['entidad', 'personal', 'usuario.personal', 'anuladoPor.personal', 'detalles.cuenta', 'escaneado.usuario.personal', 'escaneadosAnteriores.usuario.personal', 'escaneadosAnteriores.desvinculadoPor.personal']);
        $cf3j_totalDebe = $comprobante->totalCentavos();
        $cf3j_motivo = $comprobante->motivoNoModificable();
        $cf3j_totalHaber = $comprobante->detalles->sum(fn (DetalleComprobante $cf3j_detalle) => Montos::aCentavos($cf3j_detalle->haber));

        return Inertia::render('comprobantes/Show', [
            'comprobante' => [
                'id' => $comprobante->id,
                'tipo_comprobante' => $comprobante->tipo_comprobante,
                'numero' => $comprobante->numeroFormateado(),
                'fecha' => $comprobante->fecha->format('d/m/Y'),
                'gestion' => $comprobante->gestion,
                'moneda' => $comprobante->moneda,
                'tipo_cambio' => Cotizacion::sinCeros($comprobante->tipo_cambio),
                'clase_asiento' => Comprobante::CLASES_ASIENTO[$comprobante->clase_asiento],
                'glosa_general' => $comprobante->glosa_general,
                'numero_documento' => $comprobante->numero_documento,
                'etiqueta_documento' => Comprobante::etiquetaDocumento($comprobante->tipo_documento),
                'estado' => $comprobante->estado,
                'destinatario' => $comprobante->destinatario(),
                'registrado_por' => $comprobante->usuario?->nombreVisible(),
                'anulacion' => $comprobante->esAnulado() ? [
                    'motivo' => $comprobante->motivo_anulacion,
                    'por' => $comprobante->anuladoPor?->nombreVisible(),
                    'en' => $comprobante->anulado_en?->format('d/m/Y H:i'),
                ] : null,
                'detalles' => $comprobante->detalles->map(fn (DetalleComprobante $cf3j_detalle) => [
                    'id' => $cf3j_detalle->id,
                    'codigo' => $cf3j_detalle->cuenta->codigo_cuenta,
                    'cuenta' => $cf3j_detalle->cuenta->nombre_cuenta,
                    'glosa_linea' => $cf3j_detalle->glosa_linea,
                    'debe' => Montos::aCentavos($cf3j_detalle->debe) > 0 ? Montos::mostrar(Montos::aCentavos($cf3j_detalle->debe)) : '',
                    'haber' => Montos::aCentavos($cf3j_detalle->haber) > 0 ? Montos::mostrar(Montos::aCentavos($cf3j_detalle->haber)) : '',
                ]),
                'total_debe' => Montos::mostrar($cf3j_totalDebe),
                'total_haber' => Montos::mostrar($cf3j_totalHaber),
                'literal' => Montos::literal($cf3j_totalDebe, $comprobante->moneda),
                'modificable' => $cf3j_motivo === null,
                'motivo_no_modificable' => $cf3j_motivo,
                // En una gestión cerrada tampoco se sube ni se reemplaza el escaneado
                'gestion_cerrada' => $comprobante->esDeGestionCerrada(),
                // Escaneado firmado (null si aún no se subió)
                'escaneado' => $comprobante->escaneado ? ['subido_por' => $comprobante->escaneado->usuario?->nombreVisible()] : null,
                // Sin el permiso ver_historial no se envían los escaneados anteriores
                'escaneados_anteriores' => ! $cf3j_peticion->user()->can('comprobantes_escaneados.ver_historial') ? [] : $comprobante->escaneadosAnteriores->map(fn (ComprobanteEscaneadoHistorial $cf3j_anterior) => [
                    'id' => $cf3j_anterior->id,
                    'motivo' => ComprobanteEscaneadoHistorial::MOTIVOS[$cf3j_anterior->motivo] ?? $cf3j_anterior->motivo,
                    'fecha' => $cf3j_anterior->desvinculado_en->format('d/m/Y H:i'),
                    'subido_por' => $cf3j_anterior->usuario?->nombreVisible(),
                    'desvinculado_por' => $cf3j_anterior->desvinculadoPor?->nombreVisible(),
                ])->all(),
            ],
            'tipos' => Comprobante::TIPOS,
            'monedas' => Comprobante::MONEDAS,
            'abrirPdf' => $cf3j_peticion->boolean('imprimir'),
            'porCobrar' => $this->enlacesPorCobrar($cf3j_peticion, $comprobante),
            // Historial de cambios (seguimiento), del más reciente al más antiguo; null sin el permiso
            'historial' => $cf3j_peticion->user()->can('seguimiento.ver')
                ? SeguimientoRegistro::query()->where('comprobante_id', $comprobante->id)->with(['usuario.personal', 'detalles:id,seguimiento_id,campo'])->orderByDesc('id')->get()->map->resumen()
                : null,
        ]);
    }

    // Lo que falta relacionar con el Estado de Cuenta: deuda sin registrar (debe) o cobro sin su deuda (haber); null si no le corresponde
    private function enlacesPorCobrar(Request $cf3j_peticion, Comprobante $cf3j_comprobante): ?array
    {
        $cf3j_usuario = $cf3j_peticion->user();

        if (! ($cf3j_usuario->can('partidas.crear') || $cf3j_usuario->can('partidas.cobrar')) || EnlacesPartidas::motivoNoEnlazable($cf3j_comprobante)) {
            return null;
        }

        $cf3j_movimientos = EnlacesPartidas::movimientos(CuentaEstadoCuenta::ids())->where('comprobantes.id', $cf3j_comprobante->id)->get();

        return $cf3j_movimientos->isEmpty() ? null : [
            'deuda' => $cf3j_usuario->can('partidas.crear') && $cf3j_movimientos->contains(fn (DetalleComprobante $cf3j_movimiento) => $cf3j_movimiento->total_debe > $cf3j_movimiento->registrado),
            'cobro' => $cf3j_usuario->can('partidas.cobrar') && $cf3j_movimientos->contains(fn (DetalleComprobante $cf3j_movimiento) => $cf3j_movimiento->total_haber > $cf3j_movimiento->enlazado),
        ];
    }

    // Formulario de edición (vigente y de la gestión en curso; la fecha no sale de su mes)
    public function edit(Request $cf3j_peticion, Comprobante $comprobante): Response|RedirectResponse
    {
        if ($cf3j_bloqueo = $this->bloqueo($comprobante, cf3j_modificar: true)) {
            return $cf3j_bloqueo;
        }

        $comprobante->load(['entidad', 'personal', 'detalles.cuenta']);
        [$cf3j_fechaMinima, $cf3j_fechaMaxima] = UpdateComprobanteRequest::rangoFechaEdicion($comprobante);

        return Inertia::render('comprobantes/Edit', [
            ...$this->datosFormulario($comprobante->detalles->pluck('cuenta_id')->all()),
            'cotizacion' => $this->cotizacionDiferida($cf3j_peticion, $comprobante->fecha->toDateString()),
            'fechaMinima' => $cf3j_fechaMinima,
            'fechaMaxima' => $cf3j_fechaMaxima,
            // Fechas entre las que su número actual respeta el orden (null: sin límite de ese lado)
            'limitesOrden' => array_map(fn (?Comprobante $cf3j_limite) => $cf3j_limite?->fecha->toDateString(),
                Comprobante::limitesOrden($comprobante->tipo_comprobante, $comprobante->gestion, $comprobante->mes, $comprobante->numero_correlativo, $comprobante->id)),
            'comprobante' => [
                'id' => $comprobante->id,
                'tipo_comprobante' => $comprobante->tipo_comprobante,
                'numero' => $comprobante->numeroFormateado(),
                'gestion' => $comprobante->gestion,
                'mes' => $comprobante->mes,
                'numero_correlativo' => str_pad((string) $comprobante->numero_correlativo, Comprobante::DIGITOS_NUMERO, '0', STR_PAD_LEFT),
                'fecha' => $comprobante->fecha->toDateString(),
                'moneda' => $comprobante->moneda,
                'tipo_cambio' => Cotizacion::sinCeros($comprobante->tipo_cambio),
                'clase_asiento' => $comprobante->clase_asiento,
                'glosa_general' => $comprobante->glosa_general,
                'numero_documento' => $comprobante->numero_documento,
                'tipo_documento' => $comprobante->tipo_documento,
                'destinatario' => $comprobante->destinatario(),
                'tiene_escaneado' => $comprobante->escaneado()->exists(),
                'detalles' => $this->lineasFormulario($comprobante),
            ],
        ]);
    }

    // Actualiza la cabecera (nunca el tipo, el mes del número ni el destinatario) y reemplaza las líneas
    public function update(UpdateComprobanteRequest $cf3j_peticion, Comprobante $comprobante): RedirectResponse
    {
        if ($cf3j_bloqueo = $this->bloqueo($comprobante, cf3j_modificar: true)) {
            return $cf3j_bloqueo;
        }

        $cf3j_datos = $cf3j_peticion->validated();

        $cf3j_escrito = $cf3j_datos['numero_correlativo'] ?? null;

        // Escaneado que pasó al historial (para devolver el PDF a su lugar si la transacción falla)
        $cf3j_archivado = null;
        $cf3j_rutaOriginal = null;

        try {
            $cf3j_resultado = $this->conNumeroLibre(true, function () use ($comprobante, $cf3j_datos, $cf3j_escrito, $cf3j_peticion, &$cf3j_archivado, &$cf3j_rutaOriginal) {
                return Gestion::conBloqueo($comprobante->gestion, function () use ($comprobante, $cf3j_datos, $cf3j_escrito, $cf3j_peticion, &$cf3j_archivado, &$cf3j_rutaOriginal) {
                    // Vuelve a revisar con las filas bloqueadas: otra persona pudo anularlo o cerrar su gestión mientras se editaba
                    $cf3j_actual = Comprobante::query()->lockForUpdate()->findOrFail($comprobante->id);
                    $this->bloquearCuentas($cf3j_datos['detalles']);

                    if (! $cf3j_actual->esModificable()) {
                        return $cf3j_actual->motivoNoModificable();
                    }

                    // La fecha y el número siguen el orden del tipo y mes (también si otra persona registró uno mientras se editaba)
                    $cf3j_fecha = Carbon::parse($cf3j_datos['fecha']);
                    $cf3j_correlativo = $cf3j_escrito !== null ? (int) $cf3j_escrito : $cf3j_actual->numero_correlativo;

                    if ($cf3j_actual->cambiaOrden($cf3j_fecha, $cf3j_correlativo)
                        && ($cf3j_errorOrden = Comprobante::errorOrden($cf3j_actual->tipo_comprobante, $cf3j_fecha, $cf3j_correlativo, $cf3j_actual->id))) {
                        throw ValidationException::withMessages(['fecha' => $cf3j_errorOrden]);
                    }

                    $cf3j_antes = $cf3j_actual->datosImpresos();
                    $cf3j_fotoAntes = Seguimiento::foto($cf3j_actual);

                    // El correlativo puede corregirse (vacío: se conserva); el mes queda fijo porque la fecha no sale de él
                    $cf3j_actual->update([
                        'fecha' => $cf3j_datos['fecha'],
                        'numero_correlativo' => $cf3j_correlativo,
                        'clase_asiento' => $cf3j_datos['clase_asiento'] ?? $cf3j_actual->clase_asiento,
                        'moneda' => $cf3j_datos['moneda'],
                        'tipo_cambio' => $cf3j_datos['tipo_cambio'] ?? null,
                        'glosa_general' => $cf3j_datos['glosa_general'],
                        'numero_documento' => $cf3j_datos['numero_documento'] ?? null,
                        'tipo_documento' => $cf3j_datos['tipo_documento'] ?? null,
                    ]);

                    $cf3j_actual->detalles()->delete();
                    $this->guardarLineas($cf3j_actual, $cf3j_datos['detalles']);

                    // Si cambió lo que se imprime, el escaneado firmado ya no coincide: pasa al historial (al final, para no dejar el PDF movido)
                    $cf3j_escaneado = ComprobanteEscaneado::query()->where('comprobante_id', $cf3j_actual->id)->lockForUpdate()->first();

                    $cf3j_fotoDespues = Seguimiento::foto($cf3j_actual->refresh());

                    if ($cf3j_escaneado && $cf3j_antes !== $cf3j_actual->datosImpresos()) {
                        $cf3j_rutaOriginal = $cf3j_escaneado->ruta_archivo;
                        $cf3j_archivado = ComprobanteEscaneadoHistorial::archivar($cf3j_escaneado, $cf3j_actual, $cf3j_peticion->user()->id, ComprobanteEscaneadoHistorial::MOTIVO_EDITADO);
                        $cf3j_escaneado->delete();
                        $cf3j_fotoAntes['escaneado'] = 'SUBIDO';
                        $cf3j_fotoDespues['escaneado'] = 'PASÓ AL HISTORIAL';
                    }

                    Seguimiento::registrar('EDITAR', $cf3j_actual, $cf3j_fotoAntes, $cf3j_fotoDespues);

                    return null;
                });
            });
        } catch (\Throwable $cf3j_error) {
            $cf3j_archivado?->deshacerMovimiento($cf3j_rutaOriginal);

            throw $cf3j_error;
        }

        if ($cf3j_resultado !== null) {
            Inertia::flash('error', $cf3j_resultado);

            return to_route('comprobantes.show', $comprobante);
        }

        $cf3j_aviso = $cf3j_archivado ? ' El escaneado firmado anterior pasó al historial: imprímalo, hágalo firmar y suba el nuevo escaneado.' : ' Vuelva a imprimirlo para su firma.';
        Inertia::flash('success', $comprobante->refresh()->titulo().' actualizado.'.$cf3j_aviso);

        return to_route('comprobantes.show', [$comprobante, 'imprimir' => 1]);
    }

    // Anula el comprobante: conserva su número y sus líneas, con el motivo y quién lo anuló
    public function anular(AnularComprobanteRequest $cf3j_peticion, Comprobante $comprobante): RedirectResponse
    {
        if ($cf3j_bloqueo = $this->bloqueo($comprobante, cf3j_modificar: true)) {
            return $cf3j_bloqueo;
        }

        // Vuelve a revisar con las filas bloqueadas: otra persona pudo anularlo o cerrar su gestión en ese momento
        $cf3j_error = Gestion::conBloqueo($comprobante->gestion, function () use ($comprobante, $cf3j_peticion) {
            $cf3j_actual = Comprobante::query()->lockForUpdate()->findOrFail($comprobante->id);

            if ($cf3j_motivo = $cf3j_actual->motivoNoModificable()) {
                return $cf3j_motivo;
            }

            $cf3j_fotoAntes = Seguimiento::foto($cf3j_actual);
            $cf3j_actual->update([
                'estado' => Comprobante::ESTADO_ANULADO,
                'motivo_anulacion' => $cf3j_peticion->validated('motivo'),
                'anulado_por' => $cf3j_peticion->user()->id,
                'anulado_en' => now(),
            ]);
            Seguimiento::registrar('ANULAR', $cf3j_actual, $cf3j_fotoAntes, Seguimiento::foto($cf3j_actual), $cf3j_actual->motivo_anulacion);

            return null;
        });

        if ($cf3j_error !== null) {
            Inertia::flash('error', $cf3j_error);

            return back();
        }

        Inertia::flash('success', $comprobante->titulo().' anulado.');

        return back();
    }

    // PDF del comprobante para imprimir y firmar (se abre en el navegador)
    public function pdf(Comprobante $comprobante): RespuestaHttp
    {
        if ($cf3j_bloqueo = $this->bloqueo($comprobante)) {
            return $cf3j_bloqueo;
        }

        return (new ComprobantePdf)->mostrar($comprobante);
    }

    // Redirección con error si el comprobante es de otra gestión o, al modificar, si ya no se puede; null si pasa
    private function bloqueo(Comprobante $cf3j_comprobante, bool $cf3j_modificar = false): ?RedirectResponse
    {
        if (! $cf3j_comprobante->esDeGestionVisible()) {
            Inertia::flash('error', self::ERROR_OTRA_GESTION);

            return to_route('comprobantes.index');
        }

        if ($cf3j_modificar && ($cf3j_motivo = $cf3j_comprobante->motivoNoModificable())) {
            Inertia::flash('error', $cf3j_motivo);

            return to_route('comprobantes.show', $cf3j_comprobante);
        }

        return null;
    }

    // Ejecuta el guardado; si el número choca con el índice único: con número escrito avisa al usuario, si no reintenta con el siguiente
    private function conNumeroLibre(bool $cf3j_numeroEscrito, callable $cf3j_guardar): mixed
    {
        try {
            return retry($cf3j_numeroEscrito ? 1 : 3, $cf3j_guardar, 0, fn ($cf3j_error) => $cf3j_error instanceof UniqueConstraintViolationException);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['numero_correlativo' => Comprobante::ERROR_NUMERO_OCUPADO]);
        }
    }

    // Retiene las cuentas de las líneas hasta guardar: nadie las desactiva ni les crea subcuentas mientras tanto
    private function bloquearCuentas(array $cf3j_lineas): void
    {
        $cf3j_ids = array_unique(array_map(fn (array $cf3j_linea) => (int) $cf3j_linea['cuenta_id'], $cf3j_lineas));

        $cf3j_disponibles = Cuenta::query()
            ->whereKey($cf3j_ids)
            ->where('estado', true)
            ->where('acepta_movimiento', true)
            ->sharedLock()
            ->pluck('id');

        if ($cf3j_disponibles->count() !== count($cf3j_ids)) {
            throw ValidationException::withMessages(['detalles' => self::ERROR_CUENTA_NO_DISPONIBLE]);
        }
    }

    // Inserta las líneas en orden, con los montos normalizados desde centavos (sin float)
    private function guardarLineas(Comprobante $cf3j_comprobante, array $cf3j_lineas): void
    {
        $cf3j_comprobante->detalles()->createMany(array_map(fn (array $cf3j_linea, int $cf3j_indice) => [
            'cuenta_id' => $cf3j_linea['cuenta_id'],
            'orden' => $cf3j_indice + 1,
            'glosa_linea' => $cf3j_linea['glosa_linea'] ?? null,
            'debe' => Montos::desdeCentavos(Montos::aCentavos($cf3j_linea['debe'])),
            'haber' => Montos::desdeCentavos(Montos::aCentavos($cf3j_linea['haber'])),
        ], $cf3j_lineas, array_keys($cf3j_lineas)));
    }

    // Meses en que se puede registrar: diciembre de la gestión anterior si sigue abierta y los transcurridos de la en curso
    private function mesesRegistrables(): array
    {
        $cf3j_meses = Comprobante::registraEnGestionAnterior()
            ? [Carbon::create(Gestion::anioAnterior(), Gestion::MES_REGISTRO_ANTERIOR, 1)]
            : [];

        foreach (range(1, Carbon::parse(Comprobante::fechaMaxima())->month) as $cf3j_mes) {
            $cf3j_meses[] = Carbon::create(Gestion::anioActual(), $cf3j_mes, 1);
        }

        return $cf3j_meses;
    }

    // Siguiente correlativo por tipo y mes, contando anulados: { INGRESO: { '2026-07': 16 } }; una sola consulta para todos
    private function siguientesCorrelativos(): array
    {
        $cf3j_mayores = Comprobante::query()->toBase()
            ->whereIn('gestion', Gestion::aniosVisibles())
            ->groupBy('tipo_comprobante', 'gestion', 'mes')
            ->selectRaw('tipo_comprobante, gestion, mes, max(numero_correlativo) as mayor')
            ->get()
            ->mapWithKeys(fn (object $cf3j_fila) => [
                sprintf('%s %d-%02d', $cf3j_fila->tipo_comprobante, $cf3j_fila->gestion, $cf3j_fila->mes) => (int) $cf3j_fila->mayor,
            ]);
        $cf3j_meses = array_map(fn (Carbon $cf3j_mes) => $cf3j_mes->format('Y-m'), $this->mesesRegistrables());

        return collect(Comprobante::TIPOS)->map(fn (string $cf3j_etiqueta, string $cf3j_tipo) => collect($cf3j_meses)
            ->mapWithKeys(fn (string $cf3j_mes) => [$cf3j_mes => ($cf3j_mayores["{$cf3j_tipo} {$cf3j_mes}"] ?? 0) + 1])->all())->all();
    }

    // Fecha del comprobante vigente más reciente por tipo y mes: { INGRESO: { '2026-07': '2026-07-10' } }
    private function ultimasFechas(): array
    {
        return Comprobante::query()
            ->where('estado', Comprobante::ESTADO_VIGENTE)
            ->whereIn('gestion', Gestion::aniosVisibles())
            ->groupBy('tipo_comprobante', 'gestion', 'mes')
            ->selectRaw('tipo_comprobante, gestion, mes, max(fecha) as fecha')
            ->get()
            ->groupBy('tipo_comprobante')
            ->map(fn ($cf3j_filas) => $cf3j_filas->mapWithKeys(fn (Comprobante $cf3j_fila) => [
                $cf3j_fila->fecha->format('Y-m') => $cf3j_fila->fecha->toDateString(),
            ]))
            ->toArray();
    }

    // Catálogos y cuentas de movimiento que usan Create y Edit
    private function datosFormulario(array $cf3j_cuentasUsadas = []): array
    {
        return [
            'tipos' => Comprobante::TIPOS,
            'clasesAsiento' => Comprobante::CLASES_ASIENTO,
            'fechaMinima' => Comprobante::fechaMinima(),
            'fechaMaxima' => Comprobante::fechaMaxima(),
            'codigosTipo' => Comprobante::CODIGOS_TIPO,
            'tiposDocumento' => Comprobante::TIPOS_DOCUMENTO,
            'maxCorrelativo' => Comprobante::MAX_CORRELATIVO,
            'maxDocumento' => Comprobante::MAX_DOCUMENTO,
            'cuentas' => $this->cuentasDeMovimiento($cf3j_cuentasUsadas),
            'maxGlosa' => Comprobante::MAX_GLOSA,
            'minGlosa' => Comprobante::MIN_GLOSA,
            'maxCheque' => Comprobante::MAX_CHEQUE,
        ];
    }

    // Dólar de la fecha del formulario (?fecha_cotizacion=, que Vue envía al cambiarla). Diferida: si la API demora, el formulario ya está abierto
    private function cotizacionDiferida(Request $cf3j_peticion, string $cf3j_defecto): DeferProp
    {
        $cf3j_pedida = $this->textoFiltro($cf3j_peticion, 'fecha_cotizacion');
        $cf3j_valida = Carbon::canBeCreatedFromFormat($cf3j_pedida, 'Y-m-d') && $cf3j_pedida >= Gestion::anioAnterior().'-01-01';
        $cf3j_fecha = $cf3j_valida ? $cf3j_pedida : $cf3j_defecto;

        return Inertia::defer(fn () => [
            'fecha' => $cf3j_fecha,
            'valor_usd' => Cotizacion::sinCeros(Cotizacion::delDia($cf3j_fecha)?->valor_usd),
        ]);
    }

    // Cuentas activas que aceptan movimiento, con la ruta de sus padres; incluye las ya usadas aunque ya no estén disponibles
    private function cuentasDeMovimiento(array $cf3j_cuentasUsadas): array
    {
        $cf3j_todas = Cuenta::query()->get(['id', 'codigo_cuenta', 'nombre_cuenta', 'descripcion_uso', 'cuenta_padre_id', 'acepta_movimiento', 'estado'])->keyBy('id');

        return $cf3j_todas
            ->filter(fn (Cuenta $cf3j_cuenta) => ($cf3j_cuenta->estado && $cf3j_cuenta->acepta_movimiento) || in_array($cf3j_cuenta->id, $cf3j_cuentasUsadas, true))
            ->sortBy('codigo_cuenta')
            ->map(function (Cuenta $cf3j_cuenta) use ($cf3j_todas) {
                $cf3j_ruta = [];
                $cf3j_padre = $cf3j_todas->get($cf3j_cuenta->cuenta_padre_id);

                while ($cf3j_padre) {
                    array_unshift($cf3j_ruta, $cf3j_padre->nombre_cuenta);
                    $cf3j_padre = $cf3j_todas->get($cf3j_padre->cuenta_padre_id);
                }

                return [
                    'id' => $cf3j_cuenta->id,
                    'codigo' => $cf3j_cuenta->codigo_cuenta,
                    'nombre' => $cf3j_cuenta->nombre_cuenta,
                    'descripcion' => $cf3j_cuenta->descripcion_uso,
                    'ruta' => implode(' › ', $cf3j_ruta),
                    'disponible' => $cf3j_cuenta->estado && $cf3j_cuenta->acepta_movimiento,
                ];
            })
            ->values()
            ->all();
    }
}
