<?php

// Gestiones (tabla gestiones): se ven la en curso y la anterior; la anterior se cierra a mano (con todos sus escaneados),
// sola el 1 de julio al iniciar sesión (o un mes después de reabrirla) y se puede reabrir con motivo

use App\Models\Comprobante;
use App\Models\ComprobanteEscaneado;
use App\Models\Cuenta;
use App\Models\Entidad;
use App\Models\Gestion;
use App\Models\Usuario;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class]);
    $this->admin = Usuario::where('email', 'admin@campoferial3dejulio.com')->first();
    $this->contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    $this->entidad = Entidad::factory()->create();

    // Dos cuentas de movimiento para registrar comprobantes por la ruta
    $cf3j_activo = Cuenta::create(['codigo_cuenta' => '1', 'nombre_cuenta' => 'ACTIVO', 'nivel' => 1, 'acepta_movimiento' => false, 'estado' => true]);
    $this->caja = Cuenta::create(['codigo_cuenta' => '101', 'nombre_cuenta' => 'CAJA', 'nivel' => 2, 'cuenta_padre_id' => $cf3j_activo->id, 'acepta_movimiento' => true, 'estado' => true]);
    $this->banco = Cuenta::create(['codigo_cuenta' => '102', 'nombre_cuenta' => 'BANCO', 'nivel' => 2, 'cuenta_padre_id' => $cf3j_activo->id, 'acepta_movimiento' => true, 'estado' => true]);

    Storage::fake(ComprobanteEscaneado::DISCO);

    // Gestión en curso 2027; la anterior (2026) se cierra sola el 01/07/2027
    $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
});

// Comprobante mínimo (sin líneas) guardado directamente
function comprobanteDeGestion($cf3j_prueba, string $cf3j_fecha, array $cf3j_cambios = []): Comprobante
{
    $cf3j_dia = Carbon::parse($cf3j_fecha);

    return Comprobante::create([...[
        'tipo_comprobante' => 'INGRESO',
        'fecha' => $cf3j_dia->toDateString(),
        'gestion' => $cf3j_dia->year,
        'mes' => $cf3j_dia->month,
        'numero_correlativo' => Comprobante::siguienteNumero('INGRESO', $cf3j_dia->year, $cf3j_dia->month),
        'entidad_id' => $cf3j_prueba->entidad->id,
        'usuario_id' => $cf3j_prueba->admin->id,
        'moneda' => 'BOB',
        'glosa_general' => 'Cobro de alquiler de stands',
        'estado' => Comprobante::ESTADO_VIGENTE,
    ], ...$cf3j_cambios]);
}

// Marca el comprobante como escaneado (sin pasar por la ruta)
function escanearComprobante($cf3j_prueba, Comprobante $cf3j_comprobante): void
{
    ComprobanteEscaneado::create(['comprobante_id' => $cf3j_comprobante->id, 'usuario_id' => $cf3j_prueba->admin->id, 'ruta_archivo' => "comprobantes/prueba-{$cf3j_comprobante->id}.pdf"]);
}

// Datos válidos de un comprobante cuadrado para la ruta store o update
function datosDeGestion($cf3j_prueba, array $cf3j_cambios = []): array
{
    return [...[
        'tipo_comprobante' => 'TRASPASO',
        'fecha' => '2026-12-31',
        'moneda' => 'BOB',
        'tipo_documento' => 'CHEQUE',
        'numero_documento' => '',
        'glosa_general' => 'Asiento de cierre de la gestión',
        'destinatario_tipo' => 'entidad',
        'entidad_id' => $cf3j_prueba->entidad->id,
        'personal_id' => null,
        'detalles' => [
            ['cuenta_id' => $cf3j_prueba->caja->id, 'glosa_linea' => '', 'debe' => '50', 'haber' => ''],
            ['cuenta_id' => $cf3j_prueba->banco->id, 'glosa_linea' => '', 'debe' => '', 'haber' => '50'],
        ],
    ], ...$cf3j_cambios];
}

// Inicia sesión por el formulario (dispara el cierre automático)
function iniciarSesionComo($cf3j_prueba, string $cf3j_correo, string $cf3j_contrasena)
{
    return $cf3j_prueba->post('/login', ['email' => $cf3j_correo, 'password' => $cf3j_contrasena])->assertRedirect(route('dashboard'));
}

test('la pantalla muestra la gestión en curso y la anterior con sus comprobantes y el plazo de cierre', function () {
    comprobanteDeGestion($this, '2026-05-04');
    comprobanteDeGestion($this, '2026-06-01', ['estado' => Comprobante::ESTADO_ANULADO]);
    comprobanteDeGestion($this, '2027-02-01');

    $this->actingAs($this->contador)->get(route('gestiones.index'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('gestiones/Index')
            ->has('gestiones', 2)
            ->where('gestiones.0.anio', 2027)
            ->where('gestiones.0.es_anterior', false)
            ->where('gestiones.0.puede_cerrar', false)
            ->where('gestiones.1.anio', 2026)
            ->where('gestiones.1.cerrada', false)
            ->where('gestiones.1.totales.vigentes', 1)
            ->where('gestiones.1.totales.anulados', 1)
            ->where('gestiones.1.totales.sin_escaneado', 1)
            ->where('gestiones.1.cierre_automatico', '01/07/2027')
            ->where('gestiones.1.puede_cerrar', false));
});

test('la pantalla cuenta los comprobantes de cada tipo, sus anulados y los que faltan escanear', function () {
    $cf3j_anulado = ['estado' => Comprobante::ESTADO_ANULADO];
    escanearComprobante($this, comprobanteDeGestion($this, '2026-05-04'));
    comprobanteDeGestion($this, '2026-05-05');
    escanearComprobante($this, comprobanteDeGestion($this, '2026-05-06', $cf3j_anulado)); // un anulado escaneado no resta de los que faltan
    comprobanteDeGestion($this, '2026-06-01', ['tipo_comprobante' => 'EGRESO', 'numero_correlativo' => 1]);
    comprobanteDeGestion($this, '2026-06-02', ['tipo_comprobante' => 'EGRESO', 'numero_correlativo' => 2, ...$cf3j_anulado]);
    comprobanteDeGestion($this, '2027-02-01');

    $this->actingAs($this->contador)->get(route('gestiones.index'))->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
        ->where('gestiones.1.por_tipo', [
            ['tipo' => 'INGRESO', 'vigentes' => 2, 'anulados' => 1, 'sin_escaneado' => 1],
            ['tipo' => 'EGRESO', 'vigentes' => 1, 'anulados' => 1, 'sin_escaneado' => 1],
            ['tipo' => 'TRASPASO', 'vigentes' => 0, 'anulados' => 0, 'sin_escaneado' => 0],
        ])
        ->where('gestiones.1.totales', ['vigentes' => 3, 'anulados' => 2, 'sin_escaneado' => 2])
        ->where('gestiones.0.totales', ['vigentes' => 1, 'anulados' => 0, 'sin_escaneado' => 1]));
});

test('se cierra a mano solo si todos los vigentes tienen su escaneado; los anulados no cuentan', function () {
    $cf3j_vigente = comprobanteDeGestion($this, '2026-05-04');
    comprobanteDeGestion($this, '2026-06-01', ['estado' => Comprobante::ESTADO_ANULADO]);

    $this->actingAs($this->contador)->patch(route('gestiones.cerrar', 2026))
        ->assertSessionHas('inertia.flash_data.error', 'No se puede cerrar la gestión 2026: falta 1 comprobante vigente sin su escaneado firmado.');
    expect(Gestion::estaCerrada(2026))->toBeFalse();

    escanearComprobante($this, $cf3j_vigente);

    $this->actingAs($this->contador)->patch(route('gestiones.cerrar', 2026))
        ->assertSessionHas('inertia.flash_data.success');

    $cf3j_gestion = Gestion::where('anio', 2026)->first();
    expect($cf3j_gestion->estado)->toBe(Gestion::ESTADO_CERRADA)
        ->and($cf3j_gestion->tipo_cierre)->toBe('MANUAL')
        ->and($cf3j_gestion->cerrada_por)->toBe($this->contador->id)
        ->and($cf3j_gestion->cerrada_en->toDateString())->toBe('2027-03-10');

    // Cerrarla otra vez no cambia nada
    $this->actingAs($this->contador)->patch(route('gestiones.cerrar', 2026))
        ->assertSessionHas('inertia.flash_data.error', Gestion::ERROR_YA_CERRADA);
});

test('solo se cierra o se reabre la gestión anterior', function () {
    foreach ([2027, 2025] as $cf3j_anio) {
        $this->actingAs($this->admin)->patch(route('gestiones.cerrar', $cf3j_anio))
            ->assertSessionHas('inertia.flash_data.error', Gestion::ERROR_SOLO_ANTERIOR);
        $this->actingAs($this->admin)->patch(route('gestiones.reabrir', $cf3j_anio), ['motivo' => 'Corrección de una observación del auditor'])
            ->assertSessionHas('inertia.flash_data.error', Gestion::ERROR_SOLO_ANTERIOR);
    }

    expect(Gestion::where('estado', Gestion::ESTADO_CERRADA)->count())->toBe(0);
});

test('los permisos protegen la pantalla, el cierre y la reapertura', function () {
    $cf3j_rol = Role::create(['name' => 'SOLO VER GESTIONES']);
    $cf3j_rol->syncPermissions(['gestiones.ver']);
    $cf3j_usuario = Usuario::factory()->create();
    $cf3j_usuario->assignRole($cf3j_rol);

    $this->actingAs($cf3j_usuario)->get(route('gestiones.index'))->assertOk();
    $this->actingAs($cf3j_usuario)->patch(route('gestiones.cerrar', 2026))->assertForbidden();
    $this->actingAs($cf3j_usuario)->patch(route('gestiones.reabrir', 2026), ['motivo' => 'Corrección de una observación del auditor'])->assertForbidden();

    $cf3j_sinPermiso = Usuario::factory()->create();
    $this->actingAs($cf3j_sinPermiso)->get(route('gestiones.index'))->assertForbidden();
});

test('mientras la anterior está abierta se registran comprobantes de su diciembre, no de otros meses', function () {
    $this->actingAs($this->contador)->post(route('comprobantes.store'), datosDeGestion($this))
        ->assertSessionHasNoErrors();

    $cf3j_cierre = Comprobante::latest('id')->first();
    expect($cf3j_cierre->gestion)->toBe(2026)
        ->and($cf3j_cierre->numeroFormateado())->toBe('3-120001');

    $this->actingAs($this->contador)->post(route('comprobantes.store'), datosDeGestion($this, ['fecha' => '2026-11-30']))
        ->assertSessionHasErrors(['fecha' => 'La fecha debe ser desde el 01/12/2026: de la gestión 2026 solo se registran comprobantes de diciembre.']);

    // Ya cerrada, tampoco diciembre: la fecha vuelve a empezar el 1 de enero de la gestión en curso
    Gestion::delAnio(2026)->cerrar('MANUAL', $this->admin->id);

    $this->actingAs($this->contador)->post(route('comprobantes.store'), datosDeGestion($this))
        ->assertSessionHasErrors(['fecha' => 'La fecha debe ser de la gestión en curso (desde el 01/01/2027).']);

    $this->actingAs($this->contador)->get(route('comprobantes.create'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('fechaMinima', '2027-01-01')->where('gestionAnteriorAbierta', null));
});

test('un comprobante de la gestión anterior abierta se edita dentro de su mes', function () {
    $this->actingAs($this->contador)->post(route('comprobantes.store'), datosDeGestion($this, ['fecha' => '2026-12-10']));
    $cf3j_comprobante = Comprobante::latest('id')->first();

    $this->actingAs($this->contador)->get(route('comprobantes.edit', $cf3j_comprobante))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('comprobantes/Edit')
            ->where('comprobante.gestion', 2026)
            ->where('fechaMinima', '2026-12-01')
            ->where('fechaMaxima', '2026-12-31'));

    $this->actingAs($this->contador)->put(route('comprobantes.update', $cf3j_comprobante), datosDeGestion($this, ['fecha' => '2026-12-20']))
        ->assertSessionHasNoErrors();
    expect($cf3j_comprobante->refresh()->fecha->toDateString())->toBe('2026-12-20');

    $this->actingAs($this->contador)->put(route('comprobantes.update', $cf3j_comprobante), datosDeGestion($this, ['fecha' => '2027-01-02']))
        ->assertSessionHasErrors('fecha');
});

test('una gestión cerrada solo se consulta: ficha, PDF y escaneado sí; editar, anular y subir no', function () {
    $this->actingAs($this->admin)->post(route('comprobantes.store'), datosDeGestion($this));
    $cf3j_comprobante = Comprobante::latest('id')->first();
    Gestion::delAnio(2026)->cerrar('MANUAL', $this->admin->id);
    $cf3j_error = Gestion::errorCerrada(2026);

    $this->actingAs($this->contador)->get(route('comprobantes.show', $cf3j_comprobante))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('comprobantes/Show')
            ->where('comprobante.gestion_cerrada', true)
            ->where('comprobante.modificable', false)
            ->where('comprobante.motivo_no_modificable', $cf3j_error));
    $this->actingAs($this->contador)->get(route('comprobantes.pdf', $cf3j_comprobante))->assertOk();

    $this->actingAs($this->contador)->get(route('comprobantes.index', ['gestion' => 2026]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('gestion', 2026)
            ->where('gestionCerrada', true)
            ->where('gestiones.1.cerrada', true)
            ->where('comprobantes.data.0.modificable', false)
            ->has('meses', 12));

    $this->actingAs($this->contador)->get(route('comprobantes.edit', $cf3j_comprobante))
        ->assertRedirect(route('comprobantes.show', $cf3j_comprobante))
        ->assertSessionHas('inertia.flash_data.error', $cf3j_error);
    $this->actingAs($this->contador)->put(route('comprobantes.update', $cf3j_comprobante), datosDeGestion($this, ['fecha' => '2026-12-20']))
        ->assertSessionHas('inertia.flash_data.error', $cf3j_error);
    $this->actingAs($this->contador)->patch(route('comprobantes.anular', $cf3j_comprobante), ['motivo' => 'Registrado por error en la gestión'])
        ->assertSessionHas('inertia.flash_data.error', $cf3j_error);
    $this->actingAs($this->contador)->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), ['archivo' => UploadedFile::fake()->create('e.pdf', 50, 'application/pdf')])
        ->assertSessionHas('inertia.flash_data.error', $cf3j_error);

    expect($cf3j_comprobante->refresh()->fecha->toDateString())->toBe('2026-12-31')
        ->and($cf3j_comprobante->estado)->toBe(Comprobante::ESTADO_VIGENTE)
        ->and($cf3j_comprobante->escaneado()->exists())->toBeFalse();

    // El Dashboard ya no lo pide
    $this->actingAs($this->contador)->get(route('dashboard'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('sinEscaneado.total', 0));
});

test('el Dashboard pide los escaneados de la gestión anterior mientras siga abierta', function () {
    comprobanteDeGestion($this, '2026-11-20');
    comprobanteDeGestion($this, '2027-02-01');

    $this->actingAs($this->contador)->get(route('dashboard'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('sinEscaneado.total', 2)
            ->where('sinEscaneado.data.0.gestion', 2026)
            ->where('sinEscaneado.data.1.gestion', 2027));
});

test('al iniciar sesión desde el 1 de julio se cierra sola la gestión anterior aunque falten escaneados', function () {
    comprobanteDeGestion($this, '2026-05-04');

    $this->travelTo(Carbon::parse('2027-06-30 23:59:00'));
    iniciarSesionComo($this, 'contador@campoferial3dejulio.com', 'contador123');
    $this->post(route('logout'));
    expect(Gestion::estaCerrada(2026))->toBeFalse();

    $this->travelTo(Carbon::parse('2027-07-01 00:00:30'));
    iniciarSesionComo($this, 'contador@campoferial3dejulio.com', 'contador123')
        ->assertSessionHas('inertia.flash_data.success', 'La gestión 2026 se cerró automáticamente: sus comprobantes solo se consultan.');

    $cf3j_gestion = Gestion::where('anio', 2026)->first();
    expect($cf3j_gestion->esCerrada())->toBeTrue()
        ->and($cf3j_gestion->tipo_cierre)->toBe('AUTOMATICO')
        ->and($cf3j_gestion->cerrada_por)->toBeNull();
});

test('reabrir exige un motivo y la gestión se vuelve a cerrar sola un mes después', function () {
    Gestion::delAnio(2026)->cerrar('MANUAL', $this->admin->id);
    $this->travelTo(Carbon::parse('2027-08-05 09:00:00'));

    $this->actingAs($this->contador)->patch(route('gestiones.reabrir', 2026), ['motivo' => 'corto'])
        ->assertSessionHasErrors('motivo');
    expect(Gestion::estaCerrada(2026))->toBeTrue();

    $this->actingAs($this->contador)->patch(route('gestiones.reabrir', 2026), ['motivo' => 'Observación del auditor en el egreso de marzo'])
        ->assertSessionHas('inertia.flash_data.success', 'Gestión 2026 reabierta. Se cerrará automáticamente el 05/09/2027 si no se cierra antes.');

    $cf3j_gestion = Gestion::where('anio', 2026)->first();
    expect($cf3j_gestion->esCerrada())->toBeFalse()
        ->and($cf3j_gestion->reabierta_por)->toBe($this->contador->id)
        ->and($cf3j_gestion->motivo_reapertura)->toBe('Observación del auditor en el egreso de marzo')
        ->and($cf3j_gestion->fechaCierreAutomatico()->toDateString())->toBe('2027-09-05');

    // Reabrir la que ya está abierta no hace nada
    $this->actingAs($this->contador)->patch(route('gestiones.reabrir', 2026), ['motivo' => 'Observación del auditor en el egreso de marzo'])
        ->assertSessionHas('inertia.flash_data.error', Gestion::ERROR_YA_ABIERTA);

    $this->travelTo(Carbon::parse('2027-09-04 23:00:00'));
    expect(Gestion::cerrarVencidas())->toBe([]);

    $this->travelTo(Carbon::parse('2027-09-05 08:00:00'));
    expect(Gestion::cerrarVencidas())->toBe([2026])
        ->and(Gestion::where('anio', 2026)->value('tipo_cierre'))->toBe('AUTOMATICO');
});

test('si se reabre antes de junio, el cierre automático sigue siendo el 1 de julio', function () {
    Gestion::delAnio(2026)->cerrar('MANUAL', $this->admin->id);

    $this->actingAs($this->admin)->patch(route('gestiones.reabrir', 2026), ['motivo' => 'Falta registrar el asiento de cierre'])
        ->assertSessionHasNoErrors();

    expect(Gestion::where('anio', 2026)->first()->fechaCierreAutomatico()->toDateString())->toBe('2027-07-01');
});

test('el comando cierra las gestiones vencidas', function () {
    $this->artisan('gestiones:cerrar-vencidas')->expectsOutput('No hay gestiones por cerrar.')->assertSuccessful();

    $this->travelTo(Carbon::parse('2027-07-02 10:00:00'));
    $this->artisan('gestiones:cerrar-vencidas')->expectsOutput('Gestiones cerradas automáticamente: 2026.')->assertSuccessful();

    expect(Gestion::estaCerrada(2026))->toBeTrue();
});
