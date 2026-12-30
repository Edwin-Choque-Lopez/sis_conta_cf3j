<?php

namespace App\Http\Controllers;

use App\Exports\SeguimientoExportador;
use App\Http\Controllers\Concerns\PaginaListados;
use App\Models\SeguimientoDetalle;
use App\Models\SeguimientoRegistro;
use App\Models\Usuario;
use App\Support\Seguimiento;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;

// Seguimiento: consulta de lo que hizo cada usuario; no hay acciones para editar ni eliminar
class SeguimientoController extends Controller implements HasMiddleware
{
    use PaginaListados;

    // Permisos de Spatie requeridos por cada acción (exportar también necesita ver)
    public static function middleware(): array
    {
        return [
            new Middleware('permission:seguimiento.ver'),
            new Middleware('permission:seguimiento.exportar', only: ['exportar']),
        ];
    }

    // Listado del más reciente al más antiguo; abre con los comprobantes y las gestiones
    public function index(Request $cf3j_peticion): Response
    {
        $cf3j_filtros = $this->filtros($cf3j_peticion);

        return Inertia::render('seguimiento/Index', [
            'registros' => SeguimientoRegistro::query()
                ->filtrar($cf3j_filtros)
                ->with(['usuario.personal', 'comprobante:id,gestion', 'detalles:id,seguimiento_id,campo'])
                ->orderByDesc('id')
                ->paginate($this->porPagina($cf3j_peticion))
                ->withQueryString()
                ->through(fn (SeguimientoRegistro $cf3j_registro) => [...$cf3j_registro->resumen(), 'gestion' => $cf3j_registro->comprobante?->gestion]),
            'filtros' => [...$cf3j_filtros, 'por_pagina' => $this->porPaginaElegido($cf3j_peticion)],
            'modulos' => array_map(fn (array $cf3j_modulo) => $cf3j_modulo['etiqueta'], Seguimiento::MODULOS),
            'moduloDefecto' => Seguimiento::MODULO_DEFECTO,
            'acciones' => Seguimiento::ACCIONES,
            'usuarios' => [
                ...Usuario::query()->with('personal')->get()
                    ->map(fn (Usuario $cf3j_usuario) => ['valor' => (string) $cf3j_usuario->id, 'nombre' => $cf3j_usuario->nombreVisible()])
                    ->sortBy('nombre')->values(),
                ['valor' => SeguimientoRegistro::FILTRO_SISTEMA, 'nombre' => 'Sistema (automático)'],
            ],
        ]);
    }

    // Una acción con el valor de antes y el nuevo de cada campo que cambió
    public function show(Request $cf3j_peticion, SeguimientoRegistro $registro): Response
    {
        $registro->load(['usuario.personal', 'comprobante', 'detalles']);
        $cf3j_comprobante = $registro->comprobante;

        return Inertia::render('seguimiento/Show', [
            'registro' => [
                ...$registro->resumen(),
                'correo' => $registro->usuario?->email,
                'ip' => $registro->ip_address,
                'cambios' => $registro->detalles->map(fn (SeguimientoDetalle $cf3j_detalle) => [
                    'campo' => $cf3j_detalle->campo,
                    'etiqueta' => $cf3j_detalle->etiqueta(),
                    'anterior' => $cf3j_detalle->valor('valor_anterior'),
                    'nuevo' => $cf3j_detalle->valor('valor_nuevo'),
                ]),
            ],
            'comprobante' => $cf3j_comprobante ? [
                'id' => $cf3j_comprobante->id,
                'titulo' => $cf3j_comprobante->titulo(),
                'gestion' => $cf3j_comprobante->gestion,
                // Los de gestiones antiguas ya no se abren, pero su seguimiento sí se consulta
                'visible' => $cf3j_comprobante->esDeGestionVisible() && $cf3j_peticion->user()->can('comprobantes.ver'),
            ] : null,
        ]);
    }

    // Descarga en Excel o PDF lo que muestran los filtros
    public function exportar(Request $cf3j_peticion, string $formato): RespuestaHttp
    {
        $cf3j_exportador = new SeguimientoExportador($this->filtros($cf3j_peticion));

        if ($cf3j_error = $cf3j_exportador->error($formato)) {
            Inertia::flash('error', $cf3j_error);

            return to_route('seguimiento.index', $cf3j_peticion->query());
        }

        return $formato === 'pdf' ? $cf3j_exportador->pdf() : $cf3j_exportador->excel();
    }

    // Filtros de la dirección; los valores que no existen se ignoran
    private function filtros(Request $cf3j_peticion): array
    {
        $cf3j_modulo = $this->textoFiltro($cf3j_peticion, 'modulo');
        $cf3j_usuario = $this->textoFiltro($cf3j_peticion, 'usuario');
        $cf3j_accion = $this->textoFiltro($cf3j_peticion, 'accion');

        return [
            'modulo' => isset(Seguimiento::MODULOS[$cf3j_modulo]) ? $cf3j_modulo : Seguimiento::MODULO_DEFECTO,
            'usuario' => ctype_digit($cf3j_usuario) || $cf3j_usuario === SeguimientoRegistro::FILTRO_SISTEMA ? $cf3j_usuario : '',
            'accion' => isset(Seguimiento::ACCIONES[$cf3j_accion]) ? $cf3j_accion : '',
            'desde' => $this->fechaFiltro($cf3j_peticion, 'desde'),
            'hasta' => $this->fechaFiltro($cf3j_peticion, 'hasta'),
            'buscar' => $this->textoFiltro($cf3j_peticion, 'buscar'),
        ];
    }
}
