<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\PaginaListados;
use App\Http\Requests\StoreCotizacionRequest;
use App\Http\Requests\UpdateCotizacionRequest;
use App\Models\Comprobante;
use App\Models\Cotizacion;
use App\Support\Auditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

// Cotizaciones del dólar y la UFV: se obtienen de la API del día y, si falla, se registran o corrigen a mano
class CotizacionController extends Controller implements HasMiddleware
{
    use PaginaListados;

    // Reemplazar un valor ya guardado es editarlo
    public const ERROR_YA_REGISTRADA = 'Esa fecha ya tiene su cotización y no tiene permiso para reemplazarla.';

    // Permisos de Spatie requeridos por cada acción
    public static function middleware(): array
    {
        return [
            new Middleware('permission:cotizaciones.ver', only: ['index']),
            new Middleware('permission:cotizaciones.crear', only: ['store', 'obtener']),
            new Middleware('permission:cotizaciones.editar', only: ['update']),
        ];
    }

    // Listado por fecha, de la más reciente a la más antigua, con filtro por año y mes
    public function index(Request $cf3j_peticion): Response
    {
        $cf3j_filtros = [
            'anio' => $this->textoFiltro($cf3j_peticion, 'anio'),
            'mes' => $this->textoFiltro($cf3j_peticion, 'mes'),
            'por_pagina' => $this->porPaginaElegido($cf3j_peticion),
        ];

        return Inertia::render('cotizaciones/Index', [
            'cotizaciones' => fn () => Cotizacion::query()
                ->when(ctype_digit($cf3j_filtros['anio']), fn ($cf3j_consulta) => $cf3j_consulta->whereYear('fecha', $cf3j_filtros['anio']))
                ->when(array_key_exists((int) $cf3j_filtros['mes'], Comprobante::MESES), fn ($cf3j_consulta) => $cf3j_consulta->whereMonth('fecha', (int) $cf3j_filtros['mes']))
                ->orderByDesc('fecha')
                ->paginate($this->porPagina($cf3j_peticion))
                ->withQueryString()
                ->through($this->datos(...)),
            // Diferida: la página abre enseguida y el valor de hoy llega después, aunque la API demore
            'deHoy' => Inertia::defer(fn () => ($cf3j_hoy = Cotizacion::delDia(now()->toDateString())) ? $this->datos($cf3j_hoy) : null),
            'hoy' => now()->toDateString(),
            'filtros' => $cf3j_filtros,
            'meses' => Comprobante::MESES,
        ]);
    }

    // Registra a mano la cotización de un día
    public function store(StoreCotizacionRequest $cf3j_peticion): RedirectResponse
    {
        $cf3j_cotizacion = DB::transaction(function () use ($cf3j_peticion) {
            $cf3j_cotizacion = Cotizacion::createOrFirst(
                ['fecha' => $cf3j_peticion->validated('fecha')],
                [...$cf3j_peticion->safe(['valor_usd', 'valor_ufv']), 'origen' => Cotizacion::ORIGEN_MANUAL],
            );

            if ($cf3j_cotizacion->wasRecentlyCreated) {
                Auditoria::registrar('CREAR', $cf3j_cotizacion, [], Auditoria::foto($cf3j_cotizacion));
            }

            return $cf3j_cotizacion;
        });

        // Otra persona (o la API) la guardó en ese mismo momento
        if (! $cf3j_cotizacion->wasRecentlyCreated) {
            Inertia::flash('error', 'Esa fecha acaba de registrarse: revise el valor en la lista.');

            return back();
        }

        Inertia::flash('success', 'Cotización del '.$cf3j_cotizacion->fecha->format('d/m/Y').' registrada.');

        return back();
    }

    // Corrige los valores de un día (los comprobantes ya registrados conservan su tipo de cambio)
    public function update(UpdateCotizacionRequest $cf3j_peticion, Cotizacion $cotizacion): RedirectResponse
    {
        Auditoria::editar($cotizacion, fn () => $cotizacion->update([...$cf3j_peticion->validated(), 'origen' => Cotizacion::ORIGEN_MANUAL]));
        Inertia::flash('success', 'Cotización del '.$cotizacion->fecha->format('d/m/Y').' actualizada.');

        return back();
    }

    // Botón «Obtener del BCB»: consulta la API en ese momento para la fecha elegida
    public function obtener(Request $cf3j_peticion): RedirectResponse
    {
        $cf3j_fecha = $cf3j_peticion->validate(
            ['fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.now()->toDateString()]],
            ['fecha.before_or_equal' => 'La fecha no puede ser posterior a hoy.'],
        )['fecha'];

        if (Cotizacion::guardada($cf3j_fecha) && ! $cf3j_peticion->user()->can('cotizaciones.editar')) {
            Inertia::flash('error', self::ERROR_YA_REGISTRADA);

            return back();
        }

        try {
            $cf3j_cotizacion = Cotizacion::traerDeApi($cf3j_fecha, cf3j_reemplazar: true);
            Inertia::flash('success', 'Cotización del '.$cf3j_cotizacion->fecha->format('d/m/Y').' obtenida: dólar '
                .Cotizacion::sinCeros($cf3j_cotizacion->valor_usd).' y UFV '.$cf3j_cotizacion->valor_ufv.'.');
        } catch (RuntimeException $cf3j_error) {
            Inertia::flash('error', $cf3j_error->getMessage().' Puede registrarla a mano.');
        }

        return back();
    }

    // Datos de una cotización para Vue
    private function datos(Cotizacion $cf3j_cotizacion): array
    {
        return [
            'id' => $cf3j_cotizacion->id,
            'fecha' => $cf3j_cotizacion->fecha->toDateString(),
            'fecha_texto' => $cf3j_cotizacion->fecha->format('d/m/Y'),
            'valor_usd' => Cotizacion::sinCeros($cf3j_cotizacion->valor_usd),
            'valor_ufv' => $cf3j_cotizacion->valor_ufv,
            'origen' => $cf3j_cotizacion->origen,
        ];
    }
}
