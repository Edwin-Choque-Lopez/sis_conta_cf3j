<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CambiaEstado;
use App\Http\Controllers\Concerns\PaginaListados;
use App\Http\Requests\StoreEntidadRequest;
use App\Http\Requests\UpdateEntidadRequest;
use App\Models\DocumentoIdentidad;
use App\Models\Entidad;
use App\Models\Personal;
use App\Support\Auditoria;
use App\Support\Busqueda;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

// Registro de entidades (personas o empresas); no se eliminan, se desactivan y siguen en la lista
class EntidadController extends Controller implements HasMiddleware
{
    use CambiaEstado, PaginaListados;

    // Permisos de Spatie requeridos por cada acción
    public static function middleware(): array
    {
        return [
            new Middleware('permission:entidades.ver', only: ['index', 'show']),
            new Middleware('permission:entidades.crear', only: ['create', 'store']),
            new Middleware('permission:entidades.editar', only: ['edit', 'update']),
            new Middleware('permission:entidades.desactivar', only: ['cambiarEstado']),
        ];
    }

    // Listado con búsqueda, filtros por tipo y estado, y paginación
    public function index(Request $cf3j_peticion): Response
    {
        $cf3j_filtros = [
            'buscar' => $this->textoFiltro($cf3j_peticion, 'buscar'),
            'tipo_entidad' => $this->textoFiltro($cf3j_peticion, 'tipo_entidad'),
            'estado' => $this->textoFiltro($cf3j_peticion, 'estado'),
            'por_pagina' => $this->porPaginaElegido($cf3j_peticion),
        ];

        $cf3j_entidades = Entidad::query()
            ->when($cf3j_filtros['buscar'], fn ($cf3j_consulta, $cf3j_buscar) => Busqueda::enColumnas($cf3j_consulta, ['nit_ci', 'razon_social'], $cf3j_buscar))
            ->when(array_key_exists($cf3j_filtros['tipo_entidad'], Entidad::TIPOS_ENTIDAD), fn ($cf3j_consulta) => $cf3j_consulta->where('tipo_entidad', $cf3j_filtros['tipo_entidad']))
            ->when($cf3j_filtros['estado'] === 'activas', fn ($cf3j_consulta) => $cf3j_consulta->where('estado', true))
            ->when($cf3j_filtros['estado'] === 'inactivas', fn ($cf3j_consulta) => $cf3j_consulta->where('estado', false))
            ->orderBy('razon_social')
            ->paginate($this->porPagina($cf3j_peticion))
            ->withQueryString();

        return Inertia::render('entidades/Index', [
            'entidades' => $cf3j_entidades,
            'filtros' => $cf3j_filtros,
            ...$this->catalogos(),
        ]);
    }

    // Ficha de la entidad con sus documentos de identidad escaneados (CI o NIT)
    public function show(Request $cf3j_peticion, Entidad $entidad): Response
    {
        // Solo quien puede ver los documentos recibe la lista
        $cf3j_documentos = $cf3j_peticion->user()->can('documentos_identidad.ver')
            ? $entidad->documentosIdentidad()->with('usuario.personal')->orderBy('tipo')->orderBy('id')->get()
                ->map(fn (DocumentoIdentidad $cf3j_documento) => [
                    'id' => $cf3j_documento->id,
                    'tipo' => $cf3j_documento->tipo,
                    'subido_por' => $cf3j_documento->usuario->personal->nombre_completo,
                ])->all()
            : null;

        return Inertia::render('entidades/Show', [
            'entidad' => $entidad,
            'documentos' => $cf3j_documentos,
            'tiposDocumentoIdentidad' => DocumentoIdentidad::TIPOS,
            'maxMb' => DocumentoIdentidad::MAX_KB / 1024,
            ...$this->catalogos(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('entidades/Create', $this->catalogos());
    }

    public function store(StoreEntidadRequest $cf3j_peticion): RedirectResponse
    {
        $cf3j_entidadNueva = Auditoria::crear(fn () => Entidad::create($cf3j_peticion->validated()));

        Inertia::flash('success', "Entidad {$cf3j_entidadNueva->razon_social} registrada correctamente.");

        return to_route('entidades.show', $cf3j_entidadNueva);
    }

    public function edit(Entidad $entidad): Response
    {
        return Inertia::render('entidades/Edit', [
            'entidad' => $entidad,
            ...$this->catalogos(),
        ]);
    }

    public function update(UpdateEntidadRequest $cf3j_peticion, Entidad $entidad): RedirectResponse
    {
        Auditoria::editar($entidad, fn () => $entidad->update($cf3j_peticion->validated()));

        Inertia::flash('success', "Entidad {$entidad->razon_social} actualizada correctamente.");

        return to_route('entidades.show', $entidad);
    }

    // Activa o desactiva la entidad (nunca se elimina)
    public function cambiarEstado(Request $cf3j_peticion, Entidad $entidad): RedirectResponse
    {
        if ($this->yaTieneEstado($cf3j_peticion, $entidad)) {
            return back();
        }

        // Al activar tampoco se repite una persona que ya está activa en Personal
        if (! $entidad->estado && $entidad->tipo_documento === 'CI' && Personal::activoConCi($entidad->nit_ci)) {
            Inertia::flash('error', 'No se puede activar: esa persona ya está activa en Personal con el mismo CI.');

            return back();
        }

        Auditoria::editar($entidad, fn () => $entidad->update(['estado' => ! $entidad->estado]), $entidad->estado ? 'DESACTIVAR' : 'ACTIVAR');

        Inertia::flash('success', $entidad->estado
            ? "Entidad {$entidad->razon_social} activada."
            : "Entidad {$entidad->razon_social} desactivada; seguirá visible en la lista.");

        return back();
    }

    // Listas de tipos para los selects y las etiquetas
    private function catalogos(): array
    {
        return [
            'tiposEntidad' => Entidad::TIPOS_ENTIDAD,
            'tiposDocumento' => Entidad::TIPOS_DOCUMENTO,
        ];
    }
}
