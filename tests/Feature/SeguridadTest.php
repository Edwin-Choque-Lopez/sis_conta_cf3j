<?php

// Seguridad (Auditorías 3 y 4): cabeceras, registro de accesos, peticiones mal formadas, archivos que no se guardan, cambios simultáneos,
// pantallas antiguas, comodines en las búsquedas y consultas repetidas

use App\Http\Controllers\ComprobanteController;
use App\Http\Controllers\EscaneadoController;
use App\Models\AuditoriaRegistro;
use App\Models\Comprobante;
use App\Models\ComprobanteEscaneado;
use App\Models\Cuenta;
use App\Models\DetalleComprobante;
use App\Models\DocumentoIdentidad;
use App\Models\Entidad;
use App\Models\Gestion;
use App\Models\Personal;
use App\Models\Usuario;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Monolog\Handler\TestHandler;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class]);
    $this->admin = Usuario::where('email', 'admin@campoferial3dejulio.com')->first();
    $this->contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    $this->entidad = Entidad::factory()->create();

    $cf3j_activo = Cuenta::create(['codigo_cuenta' => '1', 'nombre_cuenta' => 'ACTIVO', 'nivel' => 1, 'acepta_movimiento' => false, 'estado' => true]);
    $this->caja = Cuenta::create(['codigo_cuenta' => '101', 'nombre_cuenta' => 'CAJA', 'nivel' => 2, 'cuenta_padre_id' => $cf3j_activo->id, 'acepta_movimiento' => true, 'estado' => true]);
    $this->banco = Cuenta::create(['codigo_cuenta' => '102', 'nombre_cuenta' => 'BANCO', 'nivel' => 2, 'cuenta_padre_id' => $cf3j_activo->id, 'acepta_movimiento' => true, 'estado' => true]);

    Storage::fake(ComprobanteEscaneado::DISCO);
    $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
});

// Datos válidos de un comprobante de diciembre de la gestión anterior (abierta)
function datosSeguridad($cf3j_prueba, array $cf3j_cambios = []): array
{
    return [...[
        'tipo_comprobante' => 'EGRESO',
        'fecha' => '2026-12-20',
        'moneda' => 'BOB',
        'glosa_general' => 'Pago de servicios básicos',
        'destinatario_tipo' => 'entidad',
        'entidad_id' => $cf3j_prueba->entidad->id,
        'detalles' => [
            ['cuenta_id' => $cf3j_prueba->caja->id, 'debe' => '10', 'haber' => ''],
            ['cuenta_id' => $cf3j_prueba->banco->id, 'debe' => '', 'haber' => '10'],
        ],
    ], ...$cf3j_cambios];
}

// Registra ese comprobante como administrador
function comprobanteSeguridad($cf3j_prueba, array $cf3j_cambios = []): Comprobante
{
    $cf3j_prueba->actingAs($cf3j_prueba->admin)->post(route('comprobantes.store'), datosSeguridad($cf3j_prueba, $cf3j_cambios))->assertSessionHasNoErrors();

    return Comprobante::latest('id')->first();
}

// Simula que otra persona hace un cambio justo cuando empieza a guardarse (una sola vez)
function alGuardar(callable $cf3j_cambio): void
{
    $cf3j_hecho = false;
    Event::listen(TransactionBeginning::class, function () use (&$cf3j_hecho, $cf3j_cambio) {
        if (! $cf3j_hecho) {
            $cf3j_hecho = true;
            $cf3j_cambio();
        }
    });
}

// Disco que falla al escribir (lleno o sin permisos): putFileAs devuelve false sin lanzar error
function discoQueFalla(): void
{
    $cf3j_disco = Mockery::mock(Storage::disk(ComprobanteEscaneado::DISCO))->makePartial();
    $cf3j_disco->shouldReceive('putFileAs')->andReturn(false);
    Storage::set(ComprobanteEscaneado::DISCO, $cf3j_disco);
}

function pdfSeguridad(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('escaneado.pdf', "%PDF-1.4\n%%EOF");
}

test('las páginas llevan las cabeceras de seguridad y con sesión no se guardan copias', function () {
    $this->get('/login')->assertOk()
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'same-origin')
        ->assertHeader('Content-Security-Policy')
        ->assertHeaderMissing('Strict-Transport-Security'); // solo con HTTPS

    $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
    $this->get('/no-existe')->assertNotFound()->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($this->actingAs($this->admin)->get(route('dashboard'))->headers->get('Cache-Control'))->toContain('no-store');
});

test('un PDF no lleva la política de contenido, para que el visor del navegador lo muestre', function () {
    $this->get(route('comprobantes.pdf', comprobanteSeguridad($this)))->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeaderMissing('Content-Security-Policy');
});

test('no existe la ruta storage y las páginas del historial se cifran', function () {
    expect(Route::has('storage.local'))->toBeFalse()
        ->and(config('inertia.history.encrypt'))->toBeTrue();

    $this->actingAs($this->admin)->post(route('logout'))->assertSessionHas('inertia.clear_history', true);
});

test('el registro de seguridad anota entradas, fallos, bloqueos y salidas sin la contraseña', function () {
    $cf3j_registro = new TestHandler;
    Log::channel('seguridad')->getLogger()->setHandlers([$cf3j_registro]);

    $this->post('/login', ['email' => 'contador@campoferial3dejulio.com', 'password' => 'contador123'])->assertRedirect('/dashboard');
    $this->post('/logout');
    foreach (range(1, 6) as $cf3j_intento) {
        $this->post('/login', ['email' => 'contador@campoferial3dejulio.com', 'password' => 'ClaveMala999']);
    }

    $cf3j_mensajes = collect($cf3j_registro->getRecords())->map(fn ($cf3j_linea) => $cf3j_linea->message)->countBy();
    expect($cf3j_mensajes->all())->toBe([
        'Inicio de sesión' => 1,
        'Cierre de sesión' => 1,
        'Inicio de sesión fallido' => 4,
        'Inicio de sesión bloqueado por demasiados intentos' => 2,
    ])
        ->and($cf3j_registro->getRecords()[0]->context['usuario_id'])->toBe($this->contador->id)
        ->and(json_encode($cf3j_registro->getRecords()))->not->toContain('ClaveMala999')->not->toContain('contador123');
});

test('los filtros enviados como arreglo se ignoran en lugar de dar error 500', function (string $cf3j_ruta, string $cf3j_filtro) {
    $this->actingAs($this->admin)->get(route($cf3j_ruta).'?'.$cf3j_filtro.'[]=x')->assertOk();
})->with([
    ['comprobantes.index', 'buscar'], ['comprobantes.index', 'tipo'], ['comprobantes.index', 'mes'], ['comprobantes.index', 'estado'],
    ['entidades.index', 'buscar'], ['entidades.index', 'tipo_entidad'], ['entidades.index', 'estado'],
    ['personal.index', 'buscar'], ['personal.index', 'estado'], ['usuarios.index', 'buscar'], ['usuarios.index', 'estado'],
]);

test('otras peticiones mal formadas responden con un aviso o 404, no con error 500', function () {
    $this->post('/login', ['email' => ['x'], 'password' => 'x'])->assertSessionHasErrors('email');

    $this->actingAs($this->admin);
    $this->post(route('entidades.store'), ['tipo_entidad' => ['x'], 'nit_ci' => '1234567', 'razon_social' => 'X'])->assertSessionHasErrors('tipo_entidad');
    $this->get(route('plan_cuentas.exportar', 'csv').'?alcance[]=x')->assertNotFound();
    $this->patch('/gestiones/99999999999999999999/cerrar')->assertNotFound();
});

test('si el disco falla al subir un escaneado, avisa y no registra nada', function () {
    $cf3j_comprobante = comprobanteSeguridad($this);
    discoQueFalla();

    $this->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), ['archivo' => pdfSeguridad()])
        ->assertSessionHasErrors(['archivo' => EscaneadoController::ERROR_NO_GUARDADO]);

    expect(ComprobanteEscaneado::count())->toBe(0);
});

test('si el disco falla al reemplazar, se conserva el PDF anterior', function () {
    $cf3j_comprobante = comprobanteSeguridad($this);
    $this->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), ['archivo' => pdfSeguridad()]);
    $this->post(route('entidades.documentos.subir', $this->entidad), ['tipo' => 'NIT', 'archivo' => pdfSeguridad()]);
    $cf3j_escaneado = ComprobanteEscaneado::first()->ruta_archivo;
    $cf3j_documento = DocumentoIdentidad::first();

    discoQueFalla();
    $this->post(route('comprobantes.escaneado.reemplazar', $cf3j_comprobante), ['archivo' => pdfSeguridad()])->assertSessionHasErrors('archivo');
    $this->post(route('entidades.documentos.reemplazar', [$this->entidad, $cf3j_documento]), ['archivo' => pdfSeguridad()])->assertSessionHasErrors('archivo');

    expect(ComprobanteEscaneado::first()->ruta_archivo)->toBe($cf3j_escaneado)
        ->and(DocumentoIdentidad::first()->ruta_archivo)->toBe($cf3j_documento->ruta_archivo)
        ->and(Storage::disk(ComprobanteEscaneado::DISCO)->exists($cf3j_escaneado))->toBeTrue()
        ->and(Storage::disk(DocumentoIdentidad::DISCO)->exists($cf3j_documento->ruta_archivo))->toBeTrue();
});

test('si la gestión se cierra mientras se guarda, no se anula, edita, registra ni sube nada', function (string $cf3j_accion) {
    $cf3j_comprobante = comprobanteSeguridad($this);
    Gestion::delAnio(2026);
    alGuardar(fn () => DB::table('gestiones')->where('anio', 2026)->update(['estado' => 'CERRADA']));

    match ($cf3j_accion) {
        'anular' => $this->patch(route('comprobantes.anular', $cf3j_comprobante), ['motivo' => 'Se registró dos veces']),
        'editar' => $this->put(route('comprobantes.update', $cf3j_comprobante), datosSeguridad($this, ['glosa_general' => 'Glosa cambiada a destiempo'])),
        'registrar' => $this->post(route('comprobantes.store'), datosSeguridad($this))->assertSessionHasErrors('fecha'),
        'subir' => $this->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), ['archivo' => pdfSeguridad()]),
    };

    expect(Gestion::estaCerrada(2026))->toBe($cf3j_accion !== 'registrar') // al registrar, el error deshace también el cambio simulado
        ->and(Comprobante::count())->toBe(1)
        ->and($cf3j_comprobante->fresh()->estado)->toBe(Comprobante::ESTADO_VIGENTE)
        ->and($cf3j_comprobante->fresh()->glosa_general)->toBe('Pago de servicios básicos')
        ->and(ComprobanteEscaneado::count())->toBe(0)
        ->and(Storage::disk(ComprobanteEscaneado::DISCO)->allFiles())->toBe([]);
})->with(['anular', 'editar', 'registrar', 'subir']);

test('si otra persona lo anuló primero, se conserva su motivo', function () {
    $cf3j_comprobante = comprobanteSeguridad($this);
    alGuardar(fn () => DB::table('comprobantes')->update(['estado' => 'ANULADO', 'motivo_anulacion' => 'Motivo de la primera persona', 'anulado_por' => $this->contador->id]));

    $this->patch(route('comprobantes.anular', $cf3j_comprobante), ['motivo' => 'Motivo de la segunda persona']);

    expect($cf3j_comprobante->fresh()->motivo_anulacion)->toBe('Motivo de la primera persona')
        ->and($cf3j_comprobante->fresh()->anulado_por)->toBe($this->contador->id);
});

test('no se registra en una cuenta que dejó de aceptar movimientos mientras se guardaba', function () {
    alGuardar(fn () => DB::table('plan_cuentas')->where('id', $this->caja->id)->update(['acepta_movimiento' => false]));

    $this->actingAs($this->admin)->post(route('comprobantes.store'), datosSeguridad($this))
        ->assertSessionHasErrors(['detalles' => ComprobanteController::ERROR_CUENTA_NO_DISPONIBLE]);

    expect(Comprobante::count())->toBe(0);
});

test('no se crea una subcuenta si el padre recibió movimientos mientras se guardaba', function () {
    $cf3j_comprobante = comprobanteSeguridad($this);
    $cf3j_padre = Cuenta::create(['codigo_cuenta' => '103', 'nombre_cuenta' => 'FONDOS', 'nivel' => 2, 'cuenta_padre_id' => $this->caja->cuenta_padre_id, 'acepta_movimiento' => true, 'flujo_efectivo' => 'OPERACION', 'estado' => true]);
    alGuardar(fn () => DetalleComprobante::create(['comprobante_id' => $cf3j_comprobante->id, 'cuenta_id' => $cf3j_padre->id, 'orden' => 3, 'debe' => '5', 'haber' => '0']));

    $this->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $cf3j_padre->id, 'nombre_cuenta' => 'CAJA CHICA'])->assertSessionHasErrors('correlativo');

    expect($cf3j_padre->hijas()->count())->toBe(0);
});

test('volver a sembrar los permisos respeta lo que se cambió en el rol CONTADOR', function () {
    $cf3j_contador = Role::findByName(Usuario::ROL_CONTADOR);
    $cf3j_contador->revokePermissionTo(['comprobantes.anular', 'reportes.exportar']);
    Permission::findByName('reportes.exportar')->delete(); // como si fuera un permiso nuevo

    $this->seed(RolesPermisosSeeder::class);

    $cf3j_contador = Role::findByName(Usuario::ROL_CONTADOR);
    expect($cf3j_contador->hasPermissionTo('comprobantes.anular'))->toBeFalse()
        ->and($cf3j_contador->hasPermissionTo('reportes.exportar'))->toBeTrue()
        ->and($cf3j_contador->permissions()->count())->toBe(49);
});

test('desactivar desde una pantalla antigua no vuelve a activar', function (string $cf3j_ruta) {
    $cf3j_modelo = match ($cf3j_ruta) {
        'usuarios' => Usuario::factory()->create(),
        'personal' => Personal::factory()->create(),
        'entidades' => $this->entidad,
        'plan_cuentas' => $this->caja,
    };
    $this->actingAs($this->admin);

    // Dos personas con la lista abierta pulsan «Desactivar»: la segunda solo recibe un aviso
    $this->patch(route("{$cf3j_ruta}.estado", $cf3j_modelo), ['estado' => false])->assertInertiaFlash('success');
    $this->patch(route("{$cf3j_ruta}.estado", $cf3j_modelo), ['estado' => false])->assertInertiaFlash('error');
    expect($cf3j_modelo->fresh()->estado)->toBeFalse()
        ->and(AuditoriaRegistro::where('accion', 'DESACTIVAR')->count())->toBe(1);

    $this->patch(route("{$cf3j_ruta}.estado", $cf3j_modelo), ['estado' => true])->assertInertiaFlash('success');
    $this->patch(route("{$cf3j_ruta}.estado", $cf3j_modelo), ['estado' => true])->assertInertiaFlash('error');
    expect($cf3j_modelo->fresh()->estado)->toBeTrue();
})->with(['usuarios', 'personal', 'entidades', 'plan_cuentas']);

test('los comodines % y _ se buscan como texto en los listados', function () {
    Entidad::factory()->create(['razon_social' => 'FERIA SUR']);
    comprobanteSeguridad($this, ['glosa_general' => 'Descuento del 50% en stands']);
    $this->actingAs($this->admin);
    $cf3j_total = fn (string $cf3j_ruta, string $cf3j_prop, string $cf3j_texto) => $this->get(route($cf3j_ruta, ['buscar' => $cf3j_texto, 'gestion' => 2026]))->inertiaProps("{$cf3j_prop}.total");

    foreach (['entidades.index' => 'entidades', 'personal.index' => 'personal', 'usuarios.index' => 'usuarios'] as $cf3j_ruta => $cf3j_prop) {
        expect($cf3j_total($cf3j_ruta, $cf3j_prop, '%'))->toBe(0)->and($cf3j_total($cf3j_ruta, $cf3j_prop, '_'))->toBe(0);
    }

    expect($cf3j_total('entidades.index', 'entidades', 'ria su'))->toBe(1)
        ->and($cf3j_total('entidades.index', 'entidades', 'FERIA_SUR'))->toBe(0)
        ->and($cf3j_total('usuarios.index', 'usuarios', 'contador@'))->toBe(1)
        ->and($cf3j_total('comprobantes.index', 'comprobantes', '50%'))->toBe(1)
        ->and($cf3j_total('comprobantes.index', 'comprobantes', '5%0'))->toBe(0);
});

test('no se elimina un rol que alguien asignó mientras se eliminaba', function () {
    $cf3j_rol = Role::create(['name' => 'TEMPORAL']);
    $cf3j_usuario = Usuario::factory()->create();
    $this->actingAs($this->admin);
    alGuardar(fn () => $cf3j_usuario->assignRole($cf3j_rol));

    $this->delete(route('roles.destroy', $cf3j_rol))->assertInertiaFlash('error');

    expect($cf3j_usuario->fresh()->hasRole('TEMPORAL'))->toBeTrue();
});

test('abrir el registro de comprobantes no repite consultas por cada tipo y mes', function () {
    $this->travelTo(Carbon::parse('2027-12-20 10:00:00'));
    comprobanteSeguridad($this, ['fecha' => '2027-12-01']);
    $this->actingAs($this->admin);
    DB::enableQueryLog();

    $this->get(route('comprobantes.create'))->assertOk()->assertInertia(fn ($cf3j_pagina) => $cf3j_pagina
        ->where('siguientesCorrelativos.EGRESO.2027-12', 2)
        ->where('siguientesCorrelativos.EGRESO.2026-12', 1)
        ->has('siguientesCorrelativos.INGRESO', 13));

    // Antes eran más de 50: una por cada tipo y mes
    expect(count(DB::getQueryLog()))->toBeLessThan(20);
});
