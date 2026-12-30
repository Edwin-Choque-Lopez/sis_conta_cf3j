<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CobroPartidaController;
use App\Http\Controllers\ComprobanteController;
use App\Http\Controllers\CotizacionController;
use App\Http\Controllers\CuentaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentoGeneralController;
use App\Http\Controllers\DocumentoIdentidadController;
use App\Http\Controllers\EntidadController;
use App\Http\Controllers\EscaneadoController;
use App\Http\Controllers\GestionController;
use App\Http\Controllers\PartidaController;
use App\Http\Controllers\PersonalController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\SeguimientoController;
use App\Http\Controllers\UsuarioController;
use Illuminate\Support\Facades\Route;

// La raíz redirige al dashboard (si no hay sesión, el middleware auth manda a /login)
Route::redirect('/', '/dashboard');

// Rutas solo para invitados (no autenticados)
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:login'); // límite en AppServiceProvider
});

// Rutas protegidas: requieren sesión iniciada con usuario y personal activos
Route::middleware(['auth', 'activo'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    // Plan de cuentas (los permisos se validan dentro del controlador)
    Route::resource('plan-cuentas', CuentaController::class)
        ->names('plan_cuentas')
        ->parameters(['plan-cuentas' => 'cuenta']);
    Route::patch('/plan-cuentas/{cuenta}/estado', [CuentaController::class, 'cambiarEstado'])
        ->name('plan_cuentas.estado');
    Route::get('/plan-cuentas/exportar/{formato}', [CuentaController::class, 'exportar'])
        ->whereIn('formato', ['csv', 'xlsx', 'pdf'])
        ->name('plan_cuentas.exportar');

    // Gestiones (años contables): la anterior se cierra a mano o sola el 1 de julio, y se puede reabrir
    Route::get('/gestiones', [GestionController::class, 'index'])->name('gestiones.index');
    Route::patch('/gestiones/{anio}/cerrar', [GestionController::class, 'cerrar'])
        ->where('anio', '[0-9]{4}')
        ->name('gestiones.cerrar');
    Route::patch('/gestiones/{anio}/reabrir', [GestionController::class, 'reabrir'])
        ->where('anio', '[0-9]{4}')
        ->name('gestiones.reabrir');

    // Comprobantes contables de la gestión en curso y de la anterior (no se eliminan, se anulan)
    Route::resource('comprobantes', ComprobanteController::class)->except('destroy');
    Route::get('/comprobantes/{comprobante}/copiar', [ComprobanteController::class, 'copiar'])
        ->name('comprobantes.copiar');
    Route::patch('/comprobantes/{comprobante}/anular', [ComprobanteController::class, 'anular'])
        ->name('comprobantes.anular');
    Route::get('/comprobantes/{comprobante}/pdf', [ComprobanteController::class, 'pdf'])
        ->name('comprobantes.pdf');

    // Comprobante escaneado y firmado (uno por comprobante)
    Route::get('/comprobantes/{comprobante}/escaneado', [EscaneadoController::class, 'ver'])
        ->name('comprobantes.escaneado.ver');
    Route::post('/comprobantes/{comprobante}/escaneado', [EscaneadoController::class, 'subir'])
        ->name('comprobantes.escaneado.subir');
    Route::post('/comprobantes/{comprobante}/escaneado/reemplazar', [EscaneadoController::class, 'reemplazar'])
        ->name('comprobantes.escaneado.reemplazar');
    Route::get('/comprobantes/{comprobante}/escaneado/historial/{historial}', [EscaneadoController::class, 'verHistorial'])
        ->name('comprobantes.escaneado.historial');

    // Partidas por cobrar (deudas) y los comprobantes que las cobran
    Route::get('/partidas/pendientes', [PartidaController::class, 'pendientes'])->name('partidas.pendientes');
    Route::get('/partidas/enlazar/{comprobante}', [PartidaController::class, 'enlazar'])->name('partidas.enlazar');
    Route::post('/partidas/cobros', [CobroPartidaController::class, 'store'])->name('partidas.cobros.store');
    Route::delete('/partidas/cobros/{cobro}', [CobroPartidaController::class, 'destroy'])->name('partidas.cobros.destroy');
    Route::resource('partidas', PartidaController::class)->except('create');

    // Cotizaciones del dólar y la UFV: de la API o registradas a mano (no se eliminan)
    Route::resource('cotizaciones', CotizacionController::class)
        ->only(['index', 'store', 'update'])
        ->parameters(['cotizaciones' => 'cotizacion']);
    Route::post('/cotizaciones/obtener', [CotizacionController::class, 'obtener'])
        ->name('cotizaciones.obtener');

    // Reportes contables (solo lectura), con descarga en Excel y PDF
    Route::get('/reportes/libro-diario', [ReporteController::class, 'libroDiario'])->name('reportes.libro_diario');
    Route::get('/reportes/libro-diario/exportar/{formato}', [ReporteController::class, 'exportarLibroDiario'])
        ->whereIn('formato', ['xlsx', 'pdf'])
        ->name('reportes.libro_diario.exportar');
    Route::get('/reportes/libro-mayor', [ReporteController::class, 'libroMayor'])->name('reportes.libro_mayor');
    Route::get('/reportes/libro-mayor/exportar/{formato}', [ReporteController::class, 'exportarLibroMayor'])
        ->whereIn('formato', ['xlsx', 'pdf'])
        ->name('reportes.libro_mayor.exportar');
    Route::get('/reportes/sumas-y-saldos', [ReporteController::class, 'sumasYSaldos'])->name('reportes.sumas_y_saldos');
    Route::get('/reportes/sumas-y-saldos/exportar/{formato}', [ReporteController::class, 'exportarSumasYSaldos'])
        ->whereIn('formato', ['xlsx', 'pdf'])
        ->name('reportes.sumas_y_saldos.exportar');
    Route::get('/reportes/balance-general', [ReporteController::class, 'balanceGeneral'])->name('reportes.balance_general');
    Route::get('/reportes/balance-general/exportar/{formato}', [ReporteController::class, 'exportarBalanceGeneral'])
        ->whereIn('formato', ['xlsx', 'pdf'])
        ->name('reportes.balance_general.exportar');
    Route::get('/reportes/estado-de-resultados', [ReporteController::class, 'estadoResultados'])->name('reportes.estado_resultados');
    Route::get('/reportes/estado-de-resultados/exportar/{formato}', [ReporteController::class, 'exportarEstadoResultados'])
        ->whereIn('formato', ['xlsx', 'pdf'])
        ->name('reportes.estado_resultados.exportar');
    Route::get('/reportes/evolucion-del-patrimonio', [ReporteController::class, 'evolucionPatrimonio'])->name('reportes.evolucion_patrimonio');
    Route::get('/reportes/evolucion-del-patrimonio/exportar/{formato}', [ReporteController::class, 'exportarEvolucionPatrimonio'])
        ->whereIn('formato', ['xlsx', 'pdf'])
        ->name('reportes.evolucion_patrimonio.exportar');
    Route::get('/reportes/flujo-de-efectivo', [ReporteController::class, 'flujoEfectivo'])->name('reportes.flujo_efectivo');
    Route::get('/reportes/flujo-de-efectivo/exportar/{formato}', [ReporteController::class, 'exportarFlujoEfectivo'])
        ->whereIn('formato', ['xlsx', 'pdf'])
        ->name('reportes.flujo_efectivo.exportar');
    Route::get('/reportes/archivo-siat', [ReporteController::class, 'archivoSiat'])->name('reportes.archivo_siat');
    Route::get('/reportes/archivo-siat/exportar', [ReporteController::class, 'exportarArchivoSiat'])->name('reportes.archivo_siat.exportar');

    Route::get('/reportes/estado-de-cuenta', [ReporteController::class, 'estadoCuenta'])->name('reportes.estado_cuenta');
    Route::put('/reportes/estado-de-cuenta/cuentas', [ReporteController::class, 'guardarCuentasEstadoCuenta'])->name('reportes.estado_cuenta.cuentas');
    Route::get('/reportes/estado-de-cuenta/exportar/{formato}', [ReporteController::class, 'exportarEstadoCuenta'])
        ->whereIn('formato', ['xlsx', 'pdf'])
        ->name('reportes.estado_cuenta.exportar');

    // Entidades: personas o empresas (no se eliminan, se desactivan)
    Route::resource('entidades', EntidadController::class)
        ->except('destroy')
        ->parameters(['entidades' => 'entidad']);
    Route::patch('/entidades/{entidad}/estado', [EntidadController::class, 'cambiarEstado'])
        ->name('entidades.estado');

    // Documentos de identidad escaneados de la entidad (CI o NIT; varios, no se eliminan)
    Route::post('/entidades/{entidad}/documentos', [DocumentoIdentidadController::class, 'subir'])
        ->name('entidades.documentos.subir');
    Route::get('/entidades/{entidad}/documentos/{documento}', [DocumentoIdentidadController::class, 'ver'])
        ->name('entidades.documentos.ver');
    Route::get('/entidades/{entidad}/documentos/{documento}/descargar', [DocumentoIdentidadController::class, 'descargar'])
        ->name('entidades.documentos.descargar');
    Route::post('/entidades/{entidad}/documentos/{documento}/reemplazar', [DocumentoIdentidadController::class, 'reemplazar'])
        ->name('entidades.documentos.reemplazar');

    // Documentos generales: contratos, solicitudes, reglamentos... (editar va por POST porque los archivos no viajan por PUT)
    Route::resource('documentos_generales', DocumentoGeneralController::class)
        ->except('update')
        ->parameters(['documentos_generales' => 'documento']);
    Route::post('/documentos_generales/{documento}', [DocumentoGeneralController::class, 'update'])
        ->name('documentos_generales.update');
    Route::get('/documentos_generales/{documento}/pdf', [DocumentoGeneralController::class, 'ver'])
        ->name('documentos_generales.ver');
    Route::get('/documentos_generales/{documento}/descargar', [DocumentoGeneralController::class, 'descargar'])
        ->name('documentos_generales.descargar');

    // Personal (no se eliminan, se desactivan)
    Route::resource('personal', PersonalController::class)->except(['destroy']);
    Route::patch('/personal/{personal}/estado', [PersonalController::class, 'cambiarEstado'])
        ->name('personal.estado');

    // Usuarios de los personal (no se eliminan, se desactivan)
    Route::resource('usuarios', UsuarioController::class)->except(['destroy']);
    Route::patch('/usuarios/{usuario}/estado', [UsuarioController::class, 'cambiarEstado'])
        ->name('usuarios.estado');
    Route::patch('/usuarios/{usuario}/password', [UsuarioController::class, 'restablecerPassword'])
        ->name('usuarios.password');

    // Roles y sus permisos
    Route::resource('roles', RolController::class)
        ->except('show')
        ->parameters(['roles' => 'rol']);

    // Seguimiento: solo consulta y exportación (los registros no se editan ni se eliminan)
    Route::get('/seguimiento', [SeguimientoController::class, 'index'])->name('seguimiento.index');
    Route::get('/seguimiento/exportar/{formato}', [SeguimientoController::class, 'exportar'])
        ->whereIn('formato', ['xlsx', 'pdf'])
        ->name('seguimiento.exportar');
    Route::get('/seguimiento/{registro}', [SeguimientoController::class, 'show'])
        ->whereNumber('registro')
        ->name('seguimiento.show');
});
