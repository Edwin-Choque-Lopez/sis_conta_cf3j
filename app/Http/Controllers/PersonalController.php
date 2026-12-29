<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\PaginaListados;
use App\Http\Requests\StorePersonalRequest;
use App\Http\Requests\UpdatePersonalRequest;
use App\Models\Entidad;
use App\Models\Personal;
use App\Models\Usuario;
use App\Support\Auditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

// Registro del personal del Campo Ferial (no se eliminan: se desactivan)
class PersonalController extends Controller implements HasMiddleware
{
    use PaginaListados;

    // Permisos de Spatie requeridos por cada acción
    public static function middleware(): array
    {
        return [
            new Middleware('permission:personal.ver', only: ['index', 'show']),
            new Middleware('permission:personal.crear', only: ['create', 'store']),
            new Middleware('permission:personal.editar', only: ['edit', 'update']),
            new Middleware('permission:personal.desactivar', only: ['cambiarEstado']),
        ];
    }

    // Listado con búsqueda, filtro por estado y paginación
    public function index(Request $cf3j_peticion): Response
    {
        $cf3j_buscar = $this->textoFiltro($cf3j_peticion, 'buscar');
        $cf3j_estado = $this->textoFiltro($cf3j_peticion, 'estado');

        $cf3j_usuarioActual = $cf3j_peticion->user();

        $cf3j_listaPersonal = Personal::query()
            ->with(['usuario.roles.permissions', 'usuario.permissions'])
            ->when($cf3j_buscar, fn ($cf3j_consulta) => $cf3j_consulta->where(fn ($cf3j_subconsulta) => $cf3j_subconsulta
                ->where('ci', 'like', "%{$cf3j_buscar}%")
                ->orWhere('nombres', 'like', "%{$cf3j_buscar}%")
                ->orWhere('apellidos', 'like', "%{$cf3j_buscar}%")
                ->orWhere('cargo', 'like', "%{$cf3j_buscar}%")))
            ->when($cf3j_estado === 'activos', fn ($cf3j_consulta) => $cf3j_consulta->where('estado', true))
            ->when($cf3j_estado === 'inactivos', fn ($cf3j_consulta) => $cf3j_consulta->where('estado', false))
            ->orderBy('apellidos')
            ->orderBy('nombres')
            ->paginate($this->porPagina($cf3j_peticion))
            ->withQueryString()
            ->through(fn (Personal $cf3j_personalFila) => [
                ...$cf3j_personalFila->only('id', 'ci', 'nombres', 'apellidos', 'cargo', 'estado'),
                'tiene_usuario' => $cf3j_personalFila->usuario !== null,
                // false: su usuario tiene más permisos que el usuario actual, así que no lo puede modificar
                'administrable' => $this->puedeModificar($cf3j_usuarioActual, $cf3j_personalFila),
                // true: es el personal del súper administrador y no se desactiva
                'protegido' => (bool) $cf3j_personalFila->usuario?->esSuperAdministrador(),
            ]);

        return Inertia::render('personal/Index', [
            'personal' => $cf3j_listaPersonal,
            'filtros' => ['buscar' => $cf3j_buscar, 'estado' => $cf3j_estado, 'por_pagina' => $this->porPaginaElegido($cf3j_peticion)],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('personal/Create');
    }

    public function store(StorePersonalRequest $cf3j_peticion): RedirectResponse
    {
        $cf3j_personalNuevo = Auditoria::crear(fn () => Personal::create($cf3j_peticion->validated()));

        Inertia::flash('success', "Personal {$cf3j_personalNuevo->nombre_completo} registrado correctamente.");

        return to_route('personal.index');
    }

    // Ficha de solo lectura del personal y de su usuario, si tiene
    public function show(Request $cf3j_peticion, Personal $personal): Response
    {
        $personal->load('usuario.roles:id,name');

        return Inertia::render('personal/Show', [
            'personal' => [
                ...$personal->only('id', 'ci', 'nombres', 'apellidos', 'cargo', 'estado'),
                'nombre_completo' => $personal->nombre_completo,
            ],
            'usuario' => $personal->usuario ? [
                'id' => $personal->usuario->id,
                'email' => $personal->usuario->email,
                'estado' => $personal->usuario->estado,
                'rol' => $personal->usuario->roles->first()?->name,
            ] : null,
            'administrable' => $this->puedeModificar($cf3j_peticion->user(), $personal),
            'esPropio' => $cf3j_peticion->user()->personal_id === $personal->id,
            'protegido' => (bool) $personal->usuario?->esSuperAdministrador(),
        ]);
    }

    public function edit(Request $cf3j_peticion, Personal $personal): Response|RedirectResponse
    {
        if (! $this->puedeModificar($cf3j_peticion->user(), $personal)) {
            return $this->sinPermisoSobre();
        }

        return Inertia::render('personal/Edit', [
            'personal' => $personal->only('id', 'ci', 'nombres', 'apellidos', 'cargo', 'estado'),
        ]);
    }

    public function update(UpdatePersonalRequest $cf3j_peticion, Personal $personal): RedirectResponse
    {
        // Nadie cambia los datos de la persona detrás de un usuario con más permisos que él
        if (! $this->puedeModificar($cf3j_peticion->user(), $personal)) {
            return $this->sinPermisoSobre();
        }

        Auditoria::editar($personal, fn () => $personal->update($cf3j_peticion->validated()));

        Inertia::flash('success', "Personal {$personal->nombre_completo} actualizado correctamente.");

        return to_route('personal.index');
    }

    // Activa o desactiva al personal; si está inactivo, su usuario no puede iniciar sesión
    public function cambiarEstado(Request $cf3j_peticion, Personal $personal): RedirectResponse
    {
        // El personal del súper administrador nunca se desactiva
        if ($personal->estado && $personal->usuario?->esSuperAdministrador()) {
            Inertia::flash('error', Usuario::ERROR_SUPER_ADMINISTRADOR_PROTEGIDO);

            return back();
        }

        // Nadie puede desactivarse a sí mismo y quedarse fuera del sistema
        if ($personal->estado && $cf3j_peticion->user()->personal_id === $personal->id) {
            Inertia::flash('error', 'No puede desactivar su propio registro de personal.');

            return back();
        }

        // Nadie bloquea ni devuelve el acceso a un usuario con más permisos que él
        if (! $this->puedeModificar($cf3j_peticion->user(), $personal)) {
            Inertia::flash('error', 'No puede cambiar el estado de esta persona: su usuario tiene más permisos que usted.');

            return back();
        }

        // Al activar tampoco se repite una persona que ya está activa en Entidades
        if (! $personal->estado && Entidad::activaConCi($personal->ci)) {
            Inertia::flash('error', 'No se puede activar: esa persona ya está activa en Entidades con el mismo CI. Desactive primero esa entidad.');

            return back();
        }

        Auditoria::editar($personal, fn () => $personal->update(['estado' => ! $personal->estado]), $personal->estado ? 'DESACTIVAR' : 'ACTIVAR');

        Inertia::flash('success', $personal->estado
            ? "Personal {$personal->nombre_completo} activado."
            : "Personal {$personal->nombre_completo} desactivado; su usuario ya no podrá iniciar sesión.");

        return back();
    }

    // ¿Puede editar o cambiar el estado de este personal? No si su usuario tiene más permisos que quien actúa
    private function puedeModificar(Usuario $cf3j_usuarioActual, Personal $cf3j_personal): bool
    {
        return ! $cf3j_personal->usuario || $cf3j_usuarioActual->puedeAdministrar($cf3j_personal->usuario);
    }

    // Respuesta cuando se intenta modificar al personal de un usuario con más permisos que el actual
    private function sinPermisoSobre(): RedirectResponse
    {
        Inertia::flash('error', 'No puede modificar a esta persona: su usuario tiene más permisos que usted.');

        return to_route('personal.index');
    }
}
