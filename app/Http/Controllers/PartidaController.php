<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\PaginaListados;
use App\Http\Requests\StorePartidaRequest;
use App\Http\Requests\UpdatePartidaRequest;
use App\Models\CobroPartida;
use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Models\CuentaEstadoCuenta;
use App\Models\DetalleComprobante;
use App\Models\Entidad;
use App\Models\Gestion;
use App\Models\PartidaPorCobrar;
use App\Models\Personal;
use App\Support\Busqueda;
use App\Support\EnlacesPartidas;
use App\Support\Montos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

// Partidas por cobrar: cada deuda con la empresa, registrada desde su comprobante o a mano si es anterior al sistema
class PartidaController extends Controller implements HasMiddleware
{
    use PaginaListados;

    // Filtro del listado: valor => etiqueta (la primera, por defecto)
    public const ESTADOS = ['pendientes' => 'Por cobrar', 'cobradas' => 'Cobradas', 'anuladas' => 'Con comprobante anulado', 'todas' => 'Todas'];

    // Motivo de bloqueo de cada gestión, consultado una sola vez por petición
    private array $motivosGestion = [];

    // Permisos de Spatie requeridos por cada acción
    public static function middleware(): array
    {
        return [
            new Middleware('permission:partidas.ver', only: ['index', 'show', 'pendientes']),
            new Middleware('permission:partidas.crear', only: ['create', 'store']),
            new Middleware('permission:partidas.editar', only: ['edit', 'update']),
            new Middleware('permission:partidas.eliminar', only: ['destroy']),
            new Middleware('permission:partidas.crear|partidas.cobrar', only: ['enlazar']),
        ];
    }

    // Listado con búsqueda y filtros por cuenta y estado
    public function index(Request $cf3j_peticion): Response
    {
        $cf3j_estado = $this->textoFiltro($cf3j_peticion, 'estado');
        $cf3j_filtros = [
            'buscar' => $this->textoFiltro($cf3j_peticion, 'buscar'),
            'cuenta' => $this->textoFiltro($cf3j_peticion, 'cuenta'),
            'estado' => array_key_exists($cf3j_estado, self::ESTADOS) ? $cf3j_estado : array_key_first(self::ESTADOS),
            'por_pagina' => $this->porPaginaElegido($cf3j_peticion),
        ];

        $cf3j_consulta = PartidaPorCobrar::query()->conSaldo()
            ->when($cf3j_filtros['buscar'], fn ($cf3j_partidas, $cf3j_buscar) => $cf3j_partidas->where(fn ($cf3j_grupo) => $cf3j_grupo
                ->whereRaw(Busqueda::condicion('partidas_por_cobrar.detalle'), [Busqueda::patron($cf3j_buscar)])
                ->orWhereRaw(Busqueda::condicion('partidas_por_cobrar.nombre'), [Busqueda::patron($cf3j_buscar)])
                ->orWhereHas('entidad', fn ($cf3j_entidad) => Busqueda::enColumnas($cf3j_entidad, ['razon_social', 'nit_ci'], $cf3j_buscar))
                ->orWhereHas('personal', fn ($cf3j_personal) => Busqueda::enColumnas($cf3j_personal, ['nombres', 'apellidos', 'ci'], $cf3j_buscar))))
            ->when(ctype_digit($cf3j_filtros['cuenta']), fn ($cf3j_partidas) => $cf3j_partidas->where('partidas_por_cobrar.cuenta_id', (int) $cf3j_filtros['cuenta']));

        match ($cf3j_filtros['estado']) {
            'pendientes' => $cf3j_consulta->vigentes()->pendientes(),
            'cobradas' => $cf3j_consulta->vigentes()->pendientes(false),
            'anuladas' => $cf3j_consulta->where('comprobantes.estado', Comprobante::ESTADO_ANULADO),
            default => null,
        };

        return Inertia::render('partidas/Index', [
            'partidas' => $cf3j_consulta->with(['cuenta', 'comprobante', 'entidad', 'personal'])->withCount('cobros')
                ->orderByDesc('fecha_documento')->orderByDesc('partidas_por_cobrar.id')
                ->paginate($this->porPagina($cf3j_peticion))
                ->withQueryString()
                ->through($this->resumen(...)),
            'filtros' => $cf3j_filtros,
            'estados' => self::ESTADOS,
            // Las del reporte y las que se quitaron de él, si todavía tienen deudas
            'cuentas' => Cuenta::query()
                ->whereKey([...CuentaEstadoCuenta::ids(), ...PartidaPorCobrar::query()->distinct()->pluck('cuenta_id')])
                ->orderBy('codigo_cuenta')->get()->map($this->datosCuenta(...)),
            'sinEnlazar' => $this->sinEnlazar()->toBase()->getCountForPagination(),
        ]);
    }

    // Comprobantes con cuentas del reporte a los que les falta registrar la deuda o elegir qué se cobra
    public function pendientes(Request $cf3j_peticion): Response
    {
        $cf3j_cuentas = CuentaEstadoCuenta::cuentas()->keyBy('id');
        $cf3j_pagina = $this->sinEnlazar()
            ->with('comprobante.entidad', 'comprobante.personal')
            ->addSelect('comprobantes.fecha')->groupBy('comprobantes.fecha')
            ->orderBy('comprobantes.fecha')->orderBy('detalle_comprobantes.comprobante_id')->orderBy('detalle_comprobantes.cuenta_id')
            ->paginate($this->porPagina($cf3j_peticion))
            ->withQueryString();

        return Inertia::render('partidas/Pendientes', [
            'movimientos' => $cf3j_pagina->through(fn (DetalleComprobante $cf3j_movimiento) => [
                'comprobante_id' => $cf3j_movimiento->comprobante_id,
                'cuenta' => $cf3j_cuentas[$cf3j_movimiento->cuenta_id]->nombre_cuenta,
                'cuenta_id' => $cf3j_movimiento->cuenta_id,
                'numero' => $cf3j_movimiento->comprobante->numeroFormateado(),
                'fecha' => $cf3j_movimiento->comprobante->fecha->format('d/m/Y'),
                'destinatario' => $cf3j_movimiento->comprobante->destinatario()['nombre'],
                'glosa' => $cf3j_movimiento->comprobante->glosa_general,
                'por_registrar' => $this->siQueda($cf3j_movimiento->total_debe - $cf3j_movimiento->registrado),
                'por_cobrar' => $this->siQueda($cf3j_movimiento->total_haber - $cf3j_movimiento->enlazado),
            ]),
        ]);
    }

    // Formulario para cargar a mano una deuda anterior al sistema
    public function create(): Response
    {
        return Inertia::render('partidas/Create', $this->datosFormulario());
    }

    // Registra la deuda; si nace de un comprobante, no supera lo que tiene al debe en la cuenta
    public function store(StorePartidaRequest $cf3j_peticion): RedirectResponse
    {
        $cf3j_datos = [...$cf3j_peticion->datosPartida(), 'usuario_id' => $cf3j_peticion->user()->id, 'registrada_en' => now()];

        if (($cf3j_datos['comprobante_id'] ?? null) === null) {
            $cf3j_partida = PartidaPorCobrar::create($cf3j_datos);
            Inertia::flash('success', 'Deuda registrada.');

            return to_route('partidas.index', ['cuenta' => $cf3j_partida->cuenta_id]);
        }

        $cf3j_gestion = Comprobante::query()->whereKey($cf3j_datos['comprobante_id'])->value('gestion');
        Gestion::conBloqueo($cf3j_gestion, function () use ($cf3j_datos) {
            $cf3j_comprobante = Comprobante::query()->lockForUpdate()->findOrFail($cf3j_datos['comprobante_id']);

            if ($cf3j_motivo = EnlacesPartidas::motivoNoEnlazable($cf3j_comprobante)) {
                throw ValidationException::withMessages(['comprobante_id' => $cf3j_motivo]);
            }

            $this->revisarDisponible($cf3j_datos['monto'], EnlacesPartidas::disponible($cf3j_comprobante->id, $cf3j_datos['cuenta_id'])['debe']);
            PartidaPorCobrar::create($cf3j_datos);
        });
        Inertia::flash('success', 'Deuda registrada.');

        return to_route('partidas.enlazar', $cf3j_datos['comprobante_id']);
    }

    // Ficha de la deuda con sus cobros y los comprobantes que podrían cobrarla
    public function show(Request $cf3j_peticion, PartidaPorCobrar $partida): Response
    {
        $partida->load(['cuenta', 'comprobante', 'entidad', 'personal', 'usuario.personal', 'cobros.comprobante', 'cobros.usuario.personal']);
        $cf3j_cobrable = $partida->saldoCentavos() > 0 && ! $partida->comprobante?->esAnulado() && $cf3j_peticion->user()->can('partidas.cobrar');

        return Inertia::render('partidas/Show', [
            'partida' => [
                ...$this->resumen($partida),
                'registrada_por' => $partida->usuario?->nombreVisible(),
                'registrada_en' => $partida->registrada_en->format('d/m/Y H:i'),
                'cobros' => $partida->cobros->sortBy(fn (CobroPartida $cf3j_cobro) => [$cf3j_cobro->comprobante->fecha->toDateString(), $cf3j_cobro->id])->values()
                    ->map(fn (CobroPartida $cf3j_cobro) => [
                        'id' => $cf3j_cobro->id,
                        'comprobante' => $this->datosComprobante($cf3j_cobro->comprobante),
                        'monto' => Montos::mostrar(Montos::aCentavos($cf3j_cobro->monto)),
                        'anulado' => $cf3j_cobro->comprobante->esAnulado(),
                        'por' => $cf3j_cobro->usuario?->nombreVisible(),
                        'motivo_bloqueo' => PartidaPorCobrar::motivoGestion($cf3j_cobro->comprobante->gestion),
                    ]),
            ],
            // Comprobantes con la cuenta al haber y algo sin enlazar, desde la fecha de la deuda; null si no se puede cobrar
            'candidatos' => $cf3j_cobrable ? EnlacesPartidas::pendientes([$partida->cuenta_id], Gestion::aniosAbiertos())
                ->havingRaw('total_haber > enlazado')
                ->whereDate('comprobantes.fecha', '>=', $partida->fechaDeuda())
                ->when($partida->comprobante_id, fn ($cf3j_consulta, $cf3j_propio) => $cf3j_consulta->where('comprobantes.id', '!=', $cf3j_propio))
                ->with('comprobante.entidad', 'comprobante.personal')->get()
                ->sortBy(fn (DetalleComprobante $cf3j_movimiento) => $cf3j_movimiento->comprobante->fecha)->values()
                ->map(fn (DetalleComprobante $cf3j_movimiento) => [
                    ...$this->datosComprobante($cf3j_movimiento->comprobante),
                    'nombre' => $cf3j_movimiento->comprobante->destinatario()['nombre'],
                    'glosa' => $cf3j_movimiento->comprobante->glosa_general,
                    'disponible' => Montos::desdeCentavos($cf3j_movimiento->total_haber - $cf3j_movimiento->enlazado),
                ]) : null,
        ]);
    }

    // Formulario de edición
    public function edit(PartidaPorCobrar $partida): Response|RedirectResponse
    {
        if ($cf3j_motivo = $this->motivoNoEditable($partida)) {
            Inertia::flash('error', $cf3j_motivo);

            return back();
        }

        return Inertia::render('partidas/Edit', [
            ...$this->datosFormulario(),
            'partida' => [
                ...$this->resumen($partida),
                'deudor_tipo' => $partida->entidad_id ? 'entidad' : ($partida->personal_id ? 'personal' : 'nombre'),
                ...$partida->only(['entidad_id', 'personal_id', 'nombre', 'documento', 'detalle', 'monto', 'observaciones']),
                'fecha' => $partida->fecha?->toDateString(),
                'con_comprobante' => $partida->comprobante_id !== null,
            ],
        ]);
    }

    // Actualiza la deuda: el monto no baja de lo cobrado ni supera lo que respalda su comprobante
    public function update(UpdatePartidaRequest $cf3j_peticion, PartidaPorCobrar $partida): RedirectResponse
    {
        $cf3j_datos = $cf3j_peticion->datosPartida();

        $cf3j_error = $this->conPartidaBloqueada($partida, function (PartidaPorCobrar $cf3j_actual) use ($cf3j_datos) {
            if ($cf3j_motivo = $this->motivoNoEditable($cf3j_actual)) {
                return $cf3j_motivo;
            }

            $cf3j_monto = Montos::aCentavos($cf3j_datos['monto']);
            $cf3j_cobrado = $cf3j_actual->cobradoCentavos();

            if ($cf3j_monto < $cf3j_cobrado) {
                throw ValidationException::withMessages(['monto' => 'Ya se cobraron '.Montos::mostrar($cf3j_cobrado).' Bs.: el monto no puede ser menor.']);
            }

            if ($cf3j_actual->comprobante_id !== null && $cf3j_monto !== $cf3j_actual->montoCentavos()) {
                // Lo que ya usaba esta misma deuda también está disponible para ella
                $this->revisarDisponible($cf3j_datos['monto'], EnlacesPartidas::disponible($cf3j_actual->comprobante_id, $cf3j_actual->cuenta_id)['debe'] + $cf3j_actual->montoCentavos());
            }

            $cf3j_primerCobro = isset($cf3j_datos['fecha'])
                ? Comprobante::query()->whereIn('id', $cf3j_actual->cobros()->vigentes()->select('comprobante_id'))->min('fecha') : null;
            if ($cf3j_primerCobro !== null && $cf3j_datos['fecha'] > substr($cf3j_primerCobro, 0, 10)) {
                throw ValidationException::withMessages(['fecha' => 'La deuda ya tiene un cobro anterior a esa fecha.']);
            }

            $cf3j_actual->update($cf3j_datos);

            return null;
        });

        Inertia::flash($cf3j_error ? 'error' : 'success', $cf3j_error ?? 'Deuda actualizada.');

        return to_route('partidas.show', $partida);
    }

    // Elimina una deuda sin cobros; el comprobante no cambia
    public function destroy(PartidaPorCobrar $partida): RedirectResponse
    {
        $cf3j_error = $this->conPartidaBloqueada($partida, function (PartidaPorCobrar $cf3j_actual) {
            if ($cf3j_motivo = $cf3j_actual->motivoBloqueada()) {
                return $cf3j_motivo;
            }

            if ($cf3j_actual->cobros()->exists()) {
                return PartidaPorCobrar::ERROR_CON_COBROS;
            }

            $cf3j_actual->delete();

            return null;
        });

        if ($cf3j_error) {
            Inertia::flash('error', $cf3j_error);

            return back();
        }

        Inertia::flash('success', 'Deuda eliminada.');

        return to_route('partidas.index');
    }

    // Enlaza un comprobante: registra las deudas que nacen de él (debe) y elige las que cobra (haber)
    public function enlazar(Comprobante $comprobante): Response|RedirectResponse
    {
        if ($cf3j_motivo = EnlacesPartidas::motivoNoEnlazable($comprobante)) {
            Inertia::flash('error', $cf3j_motivo);

            return to_route('partidas.index');
        }

        $comprobante->load(['entidad', 'personal', 'detalles']);
        $cf3j_cuentas = CuentaEstadoCuenta::cuentas()->keyBy('id');
        $cf3j_movimientos = EnlacesPartidas::movimientos($cf3j_cuentas->modelKeys())->where('comprobantes.id', $comprobante->id)->orderBy('detalle_comprobantes.cuenta_id')->get();
        $cf3j_destinatario = $comprobante->destinatario();

        return Inertia::render('partidas/Enlazar', [
            ...$this->datosFormulario(),
            'comprobante' => [
                ...$this->datosComprobante($comprobante),
                'titulo' => $comprobante->titulo(),
                'glosa' => $comprobante->glosa_general,
                'destinatario' => ['tipo' => $cf3j_destinatario['tipo'], 'id' => $cf3j_destinatario['id'], 'nombre' => $cf3j_destinatario['nombre']],
            ],
            'movimientos' => $cf3j_movimientos->map(function (DetalleComprobante $cf3j_movimiento) use ($comprobante, $cf3j_cuentas) {
                $cf3j_porRegistrar = max($cf3j_movimiento->total_debe - $cf3j_movimiento->registrado, 0);
                $cf3j_porCobrar = max($cf3j_movimiento->total_haber - $cf3j_movimiento->enlazado, 0);
                $cf3j_lineas = $comprobante->detalles->where('cuenta_id', $cf3j_movimiento->cuenta_id);

                return [
                    'cuenta' => $this->datosCuenta($cf3j_cuentas[$cf3j_movimiento->cuenta_id]),
                    'por_registrar' => Montos::desdeCentavos($cf3j_porRegistrar),
                    'por_cobrar' => Montos::desdeCentavos($cf3j_porCobrar),
                    // Con una sola línea se propone su glosa; si no, la general
                    'detalle' => ($cf3j_lineas->count() === 1 ? $cf3j_lineas->first()->glosa_linea : null) ?? $comprobante->glosa_general,
                    'registradas' => PartidaPorCobrar::query()->conSaldo()->with(['comprobante', 'entidad', 'personal', 'cuenta'])
                        ->where('partidas_por_cobrar.comprobante_id', $comprobante->id)->where('partidas_por_cobrar.cuenta_id', $cf3j_movimiento->cuenta_id)
                        ->orderBy('partidas_por_cobrar.id')->get()->map($this->resumen(...)),
                    'cobradas' => CobroPartida::query()->where('comprobante_id', $comprobante->id)
                        ->whereHas('partida', fn ($cf3j_partida) => $cf3j_partida->where('cuenta_id', $cf3j_movimiento->cuenta_id))
                        ->with(['partida.comprobante', 'partida.entidad', 'partida.personal'])->orderBy('id')->get()
                        ->map(fn (CobroPartida $cf3j_cobro) => [
                            'id' => $cf3j_cobro->id,
                            'partida_id' => $cf3j_cobro->partida_id,
                            'documento' => $cf3j_cobro->partida->textoDocumento(),
                            'nombre' => $cf3j_cobro->partida->nombreDeudor(),
                            'monto' => Montos::mostrar(Montos::aCentavos($cf3j_cobro->monto)),
                        ]),
                    'deudas' => $cf3j_porCobrar > 0 ? $this->deudasCobrables($comprobante, $cf3j_movimiento->cuenta_id) : [],
                ];
            }),
        ]);
    }

    // Deudas pendientes de la cuenta que el comprobante puede cobrar: primero las de la misma persona, luego las más antiguas
    private function deudasCobrables(Comprobante $cf3j_comprobante, int $cf3j_cuentaId): iterable
    {
        $cf3j_esSuya = fn (PartidaPorCobrar $cf3j_partida) => ($cf3j_comprobante->entidad_id !== null && $cf3j_partida->entidad_id === $cf3j_comprobante->entidad_id)
            || ($cf3j_comprobante->personal_id !== null && $cf3j_partida->personal_id === $cf3j_comprobante->personal_id);

        return PartidaPorCobrar::query()->conSaldo()->vigentes()->pendientes()->nacidasHasta($cf3j_comprobante->fecha->toDateString())
            ->where('partidas_por_cobrar.cuenta_id', $cf3j_cuentaId)
            ->where(fn ($cf3j_grupo) => $cf3j_grupo->whereNull('partidas_por_cobrar.comprobante_id')->orWhere('partidas_por_cobrar.comprobante_id', '!=', $cf3j_comprobante->id))
            ->with(['comprobante', 'entidad', 'personal', 'cuenta'])
            ->orderBy('fecha_documento')->orderBy('partidas_por_cobrar.id')->get()
            ->sortBy(fn (PartidaPorCobrar $cf3j_partida) => $cf3j_esSuya($cf3j_partida) ? 0 : 1)->values()
            ->map(fn (PartidaPorCobrar $cf3j_partida) => [...$this->resumen($cf3j_partida), 'misma_persona' => $cf3j_esSuya($cf3j_partida)]);
    }

    // Comprobantes de las gestiones abiertas con algo sin enlazar en las cuentas del reporte
    private function sinEnlazar(): Builder
    {
        return EnlacesPartidas::pendientes(CuentaEstadoCuenta::ids(), Gestion::aniosAbiertos());
    }

    // Ejecuta la acción con la partida bloqueada y recién leída (y la gestión de su comprobante, si lo tiene)
    private function conPartidaBloqueada(PartidaPorCobrar $cf3j_partida, callable $cf3j_accion): mixed
    {
        $cf3j_bloquear = fn () => $cf3j_accion(PartidaPorCobrar::query()->lockForUpdate()->findOrFail($cf3j_partida->id));

        return $cf3j_partida->comprobante_id === null
            ? DB::transaction($cf3j_bloquear)
            : Gestion::conBloqueo($cf3j_partida->comprobante->gestion, $cf3j_bloquear);
    }

    // Motivo por el que no se edita: su gestión se cerró o su comprobante se anuló
    private function motivoNoEditable(PartidaPorCobrar $cf3j_partida): ?string
    {
        return $cf3j_partida->comprobante?->esAnulado() ? PartidaPorCobrar::ERROR_ANULADO : $cf3j_partida->motivoBloqueada();
    }

    // Rechaza un monto mayor a lo que respalda el comprobante
    private function revisarDisponible(string $cf3j_monto, int $cf3j_disponible): void
    {
        if (Montos::aCentavos($cf3j_monto) > $cf3j_disponible) {
            throw ValidationException::withMessages(['monto' => 'El comprobante solo respalda '.Montos::mostrar($cf3j_disponible).' Bs. más en esta cuenta.']);
        }
    }

    // Una deuda como la muestran las páginas
    private function resumen(PartidaPorCobrar $cf3j_partida): array
    {
        $cf3j_anio = $cf3j_partida->comprobante?->gestion;
        // Un saldo cargado a mano no depende de ninguna gestión; vacío: está abierta
        $cf3j_motivo = $cf3j_anio === null ? '' : ($this->motivosGestion[$cf3j_anio] ??= PartidaPorCobrar::motivoGestion($cf3j_anio) ?? '');
        $cf3j_anulada = (bool) $cf3j_partida->comprobante?->esAnulado();

        return [
            'id' => $cf3j_partida->id,
            'cuenta' => $this->datosCuenta($cf3j_partida->cuenta),
            'comprobante' => $cf3j_partida->comprobante ? $this->datosComprobante($cf3j_partida->comprobante) : null,
            'texto_documento' => $cf3j_partida->textoDocumento(),
            'fecha_texto' => $cf3j_partida->fechaDeuda()->format('d/m/Y'),
            'nombre_deudor' => $cf3j_partida->nombreDeudor(),
            'detalle' => $cf3j_partida->detalle,
            'observaciones' => $cf3j_partida->observaciones,
            'monto_texto' => Montos::mostrar($cf3j_partida->montoCentavos()),
            'cobrado_texto' => Montos::mostrar($cf3j_partida->cobradoCentavos()),
            'saldo' => Montos::desdeCentavos($cf3j_partida->saldoCentavos()),
            'saldo_texto' => Montos::mostrar($cf3j_partida->saldoCentavos()),
            'anulada' => $cf3j_anulada,
            'tiene_cobros' => ($cf3j_partida->cobros_count ?? $cf3j_partida->cobros()->count()) > 0,
            'motivo_bloqueo' => $cf3j_motivo,
            'editable' => $cf3j_motivo === '' && ! $cf3j_anulada,
        ];
    }

    // Comprobante para enlazarlo; solo se abre el de una gestión visible
    private function datosComprobante(Comprobante $cf3j_comprobante): array
    {
        return [
            'id' => $cf3j_comprobante->id,
            'numero' => $cf3j_comprobante->numeroFormateado(),
            'fecha' => $cf3j_comprobante->fecha->format('d/m/Y'),
            'visible' => $cf3j_comprobante->esDeGestionVisible(),
        ];
    }

    private function datosCuenta(Cuenta $cf3j_cuenta): array
    {
        return ['id' => $cf3j_cuenta->id, 'codigo' => $cf3j_cuenta->codigo_cuenta, 'nombre' => $cf3j_cuenta->nombre_cuenta];
    }

    // Importe para mostrar; null si no queda nada
    private function siQueda(int $cf3j_centavos): ?string
    {
        return $cf3j_centavos > 0 ? Montos::mostrar($cf3j_centavos) : null;
    }

    // Opciones del formulario; se listan también los desactivados, porque pueden seguir debiendo
    private function datosFormulario(): array
    {
        return [
            'cuentas' => CuentaEstadoCuenta::cuentas()->map($this->datosCuenta(...)),
            'entidades' => Entidad::query()->orderBy('razon_social')->get(['id', 'nit_ci', 'razon_social', 'estado']),
            'personal' => Personal::query()->orderBy('apellidos')->orderBy('nombres')->get()->map(fn (Personal $cf3j_personal) => [
                'id' => $cf3j_personal->id, 'ci' => $cf3j_personal->ci, 'nombre' => $cf3j_personal->nombre_completo, 'estado' => $cf3j_personal->estado,
            ]),
            'documentos' => collect(PartidaPorCobrar::DOCUMENTOS)->map(fn (string $cf3j_tipo) => Comprobante::TIPOS[$cf3j_tipo]),
            'hoy' => now()->toDateString(),
        ];
    }
}
