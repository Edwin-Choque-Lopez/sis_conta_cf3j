<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\PaginaListados;
use App\Models\Comprobante;
use App\Support\Montos;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

// Página de inicio después del login (ruta /dashboard)
class DashboardController extends Controller
{
    use PaginaListados;

    // Página de inicio: por ahora, los comprobantes vigentes de la gestión que aún no tienen su escaneado firmado
    public function __invoke(Request $cf3j_peticion): Response
    {
        return Inertia::render('Dashboard', [
            // Solo para quien puede subir escaneados (null: no se muestra la tabla)
            'sinEscaneado' => $cf3j_peticion->user()->can('comprobantes_escaneados.subir') ? $this->sinEscaneado($cf3j_peticion) : null,
        ]);
    }

    // Vigentes de la gestión en curso sin escaneado, los más antiguos primero
    private function sinEscaneado(Request $cf3j_peticion)
    {
        return Comprobante::query()
            ->with(['entidad:id,razon_social,nit_ci,tipo_entidad', 'personal:id,nombres,apellidos,ci,cargo', 'detalles:id,comprobante_id,debe'])
            ->where('gestion', now()->year)
            ->where('estado', Comprobante::ESTADO_VIGENTE)
            ->whereDoesntHave('escaneado')
            ->orderBy('fecha')
            ->orderBy('id')
            ->paginate($this->porPagina($cf3j_peticion), pageName: 'pagina')
            ->withQueryString()
            ->through(fn (Comprobante $cf3j_comprobante) => [
                'id' => $cf3j_comprobante->id,
                'tipo_comprobante' => $cf3j_comprobante->tipo_comprobante,
                'numero' => $cf3j_comprobante->numeroFormateado(),
                'titulo' => $cf3j_comprobante->titulo(),
                'fecha' => $cf3j_comprobante->fecha->format('d/m/Y'),
                'destinatario' => $cf3j_comprobante->destinatario()['nombre'],
                'glosa_general' => $cf3j_comprobante->glosa_general,
                'moneda' => $cf3j_comprobante->moneda,
                'total' => Montos::mostrar($cf3j_comprobante->totalCentavos()),
            ]);
    }
}
