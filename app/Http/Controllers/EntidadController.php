<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEntidadRequest;
use App\Http\Requests\UpdateEntidadRequest;
use App\Models\Entidad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

// Registro de entidades (personas o empresas); no se eliminan, se desactivan y siguen en la lista
class EntidadController extends Controller implements HasMiddleware
{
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
            'buscar' => $cf3j_peticion->string('buscar')->trim()->value(),
            'tipo_entidad' => $cf3j_peticion->string('tipo_entidad')->value(),
            'tipo_persona' => $cf3j_peticion->string('tipo_persona')->value(),
            'estado' => $cf3j_peticion->string('estado')->value(),
        ];

        $cf3j_entidades = Entidad::query()
            ->when($cf3j_filtros['buscar'], fn ($cf3j_consulta, $cf3j_buscar) => $cf3j_consulta->where(fn ($cf3j_subconsulta) => $cf3j_subconsulta
                ->where('nit_ci', 'like', "%{$cf3j_buscar}%")
                ->orWhere('razon_social', 'like', "%{$cf3j_buscar}%")))
            ->when(array_key_exists($cf3j_filtros['tipo_entidad'], Entidad::TIPOS_ENTIDAD), fn ($cf3j_consulta) => $cf3j_consulta->where('tipo_entidad', $cf3j_filtros['tipo_entidad']))
            ->when(array_key_exists($cf3j_filtros['tipo_persona'], Entidad::TIPOS_PERSONA), fn ($cf3j_consulta) => $cf3j_consulta->where('tipo_persona', $cf3j_filtros['tipo_persona']))
            ->when($cf3j_filtros['estado'] === 'activas', fn ($cf3j_consulta) => $cf3j_consulta->where('estado', true))
            ->when($cf3j_filtros['estado'] === 'inactivas', fn ($cf3j_consulta) => $cf3j_consulta->where('estado', false))
            ->orderBy('razon_social')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('entidades/Index', [
            'entidades' => $cf3j_entidades,
            'filtros' => $cf3j_filtros,
            ...$this->catalogos(),
        ]);
    }

    // Ficha de la entidad (los documentos se agregarán en otro módulo)
    public function show(Entidad $entidad): Response
    {
        return Inertia::render('entidades/Show', [
            'entidad' => $entidad,
            ...$this->catalogos(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('entidades/Create', $this->catalogos());
    }

    public function store(StoreEntidadRequest $cf3j_peticion): RedirectResponse
    {
        $cf3j_entidadNueva = Entidad::create($cf3j_peticion->validated());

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
        $entidad->update($cf3j_peticion->validated());

        Inertia::flash('success', "Entidad {$entidad->razon_social} actualizada correctamente.");

        return to_route('entidades.show', $entidad);
    }

    // Activa o desactiva la entidad (nunca se elimina)
    public function cambiarEstado(Entidad $entidad): RedirectResponse
    {
        $entidad->update(['estado' => ! $entidad->estado]);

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
            'tiposPersona' => Entidad::TIPOS_PERSONA,
        ];
    }
}
