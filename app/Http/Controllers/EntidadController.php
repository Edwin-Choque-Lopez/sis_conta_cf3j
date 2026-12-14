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
    public function index(Request $request): Response
    {
        $filtros = [
            'buscar' => $request->string('buscar')->trim()->value(),
            'tipo_entidad' => $request->string('tipo_entidad')->value(),
            'tipo_persona' => $request->string('tipo_persona')->value(),
            'estado' => $request->string('estado')->value(),
        ];

        $entidades = Entidad::query()
            ->when($filtros['buscar'], fn ($query, $buscar) => $query->where(fn ($q) => $q
                ->where('nit_ci', 'like', "%{$buscar}%")
                ->orWhere('razon_social', 'like', "%{$buscar}%")))
            ->when(array_key_exists($filtros['tipo_entidad'], Entidad::TIPOS_ENTIDAD), fn ($query) => $query->where('tipo_entidad', $filtros['tipo_entidad']))
            ->when(array_key_exists($filtros['tipo_persona'], Entidad::TIPOS_PERSONA), fn ($query) => $query->where('tipo_persona', $filtros['tipo_persona']))
            ->when($filtros['estado'] === 'activas', fn ($query) => $query->where('estado', true))
            ->when($filtros['estado'] === 'inactivas', fn ($query) => $query->where('estado', false))
            ->orderBy('razon_social')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('entidades/Index', [
            'entidades' => $entidades,
            'filtros' => $filtros,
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

    public function store(StoreEntidadRequest $request): RedirectResponse
    {
        $entidad = Entidad::create($request->validated());

        Inertia::flash('success', "Entidad {$entidad->razon_social} registrada correctamente.");

        return to_route('entidades.show', $entidad);
    }

    public function edit(Entidad $entidad): Response
    {
        return Inertia::render('entidades/Edit', [
            'entidad' => $entidad,
            ...$this->catalogos(),
        ]);
    }

    public function update(UpdateEntidadRequest $request, Entidad $entidad): RedirectResponse
    {
        $entidad->update($request->validated());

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
