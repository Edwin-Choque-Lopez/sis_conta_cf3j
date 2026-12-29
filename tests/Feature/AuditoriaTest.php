<?php

// Auditoría: cada acción deja un solo registro con lo que cambió, un guardado fallido no deja nada y solo la ve quien tiene el permiso

use App\Exports\AuditoriaExportador;
use App\Models\AuditoriaDetalle;
use App\Models\AuditoriaRegistro;
use App\Models\Comprobante;
use App\Models\Cotizacion;
use App\Models\Cuenta;
use App\Models\DocumentoGeneral;
use App\Models\Entidad;
use App\Models\Gestion;
use App\Models\Personal;
use App\Models\Usuario;
use App\Support\Auditoria;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class]);
    $this->admin = Usuario::where('email', 'admin@campoferial3dejulio.com')->first();
    $this->contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    $this->activo = Cuenta::create(['codigo_cuenta' => '1', 'nombre_cuenta' => 'ACTIVO', 'nivel' => 1, 'acepta_movimiento' => false, 'estado' => true]);
    $cf3j_comun = ['nivel' => 2, 'cuenta_padre_id' => $this->activo->id, 'acepta_movimiento' => true, 'flujo_efectivo' => 'EFECTIVO', 'estado' => true];
    $this->caja = Cuenta::create(['codigo_cuenta' => '101', 'nombre_cuenta' => 'CAJA', ...$cf3j_comun]);
    $this->banco = Cuenta::create(['codigo_cuenta' => '102', 'nombre_cuenta' => 'BANCO', ...$cf3j_comun]);
    $this->entidad = Entidad::factory()->create(['razon_social' => 'ELECTRICA ORURO']);

    Storage::fake('local');
    $this->travelTo(Carbon::parse('2026-07-10 10:00:00'));
});

// Datos de un egreso cuadrado
function egresoAuditado($cf3j_prueba, string $cf3j_monto = '450.00', array $cf3j_cambios = []): array
{
    return [...[
        'tipo_comprobante' => 'EGRESO',
        'fecha' => '2026-07-10',
        'moneda' => 'BOB',
        'tipo_documento' => 'CHEQUE',
        'numero_documento' => '',
        'glosa_general' => 'Pago de energía eléctrica',
        'destinatario_tipo' => 'entidad',
        'entidad_id' => $cf3j_prueba->entidad->id,
        'personal_id' => null,
        'detalles' => [
            ['cuenta_id' => $cf3j_prueba->caja->id, 'glosa_linea' => '', 'debe' => $cf3j_monto, 'haber' => ''],
            ['cuenta_id' => $cf3j_prueba->banco->id, 'glosa_linea' => '', 'debe' => '', 'haber' => $cf3j_monto],
        ],
    ], ...$cf3j_cambios];
}

// Registra un egreso como contador y lo devuelve
function crearEgresoAuditado($cf3j_prueba, array $cf3j_cambios = []): Comprobante
{
    $cf3j_prueba->actingAs($cf3j_prueba->contador)->post(route('comprobantes.store'), egresoAuditado($cf3j_prueba, '450.00', $cf3j_cambios))->assertSessionHasNoErrors();

    return Comprobante::query()->latest('id')->first();
}

// Último registro y sus cambios: [campo => [antes, después]]
function ultimaAuditoria(): AuditoriaRegistro
{
    return AuditoriaRegistro::query()->latest('id')->first();
}

function cambiosAuditoria(AuditoriaRegistro $cf3j_registro): array
{
    return $cf3j_registro->detalles->mapWithKeys(fn (AuditoriaDetalle $cf3j_detalle) => [$cf3j_detalle->campo => [$cf3j_detalle->valor('valor_anterior'), $cf3j_detalle->valor('valor_nuevo')]])->all();
}

function pdfAuditado(): UploadedFile
{
    return UploadedFile::fake()->create('escaneado.pdf', 50, 'application/pdf');
}

test('registrar un comprobante anota quién, cuándo, desde dónde y sus datos', function () {
    $cf3j_comprobante = crearEgresoAuditado($this);
    $cf3j_registro = ultimaAuditoria();
    $cf3j_cambios = cambiosAuditoria($cf3j_registro);

    expect(AuditoriaRegistro::count())->toBe(1)
        ->and($cf3j_registro->only(['usuario_id', 'tabla_afectada', 'registro_id', 'comprobante_id', 'referencia', 'accion', 'ip_address']))->toBe([
            'usuario_id' => $this->contador->id, 'tabla_afectada' => 'comprobantes', 'registro_id' => $cf3j_comprobante->id,
            'comprobante_id' => $cf3j_comprobante->id, 'referencia' => '2-070001', 'accion' => 'CREAR', 'ip_address' => '127.0.0.1',
        ])
        ->and($cf3j_registro->fecha_hora->toDateTimeString())->toBe('2026-07-10 10:00:00')
        ->and($cf3j_cambios['destinatario'])->toBe([null, 'ELECTRICA ORURO'])
        ->and($cf3j_cambios['detalles'][1][0])->toBe(['cuenta' => '101 CAJA', 'glosa' => null, 'debe' => '450.00', 'haber' => '0.00']);
});

test('editar anota en un solo registro únicamente lo que cambió, con el valor de antes y el nuevo', function () {
    $cf3j_comprobante = crearEgresoAuditado($this);

    $this->actingAs($this->admin)->put(route('comprobantes.update', $cf3j_comprobante), egresoAuditado($this, '500.00', ['glosa_general' => 'Pago de energía eléctrica de junio']))
        ->assertSessionHasNoErrors();

    $cf3j_registro = ultimaAuditoria();
    $cf3j_cambios = cambiosAuditoria($cf3j_registro);

    expect(AuditoriaRegistro::count())->toBe(2)
        ->and($cf3j_registro->accion)->toBe('EDITAR')
        ->and($cf3j_registro->usuario_id)->toBe($this->admin->id)
        ->and(array_keys($cf3j_cambios))->toBe(['glosa_general', 'detalles'])
        ->and($cf3j_cambios['glosa_general'])->toBe(['Pago de energía eléctrica', 'Pago de energía eléctrica de junio'])
        ->and($cf3j_cambios['detalles'][0][0]['debe'])->toBe('450.00')
        ->and($cf3j_cambios['detalles'][1][0]['debe'])->toBe('500.00');
});

test('guardar sin cambiar nada no deja registro', function () {
    $cf3j_comprobante = crearEgresoAuditado($this);

    $this->put(route('comprobantes.update', $cf3j_comprobante), egresoAuditado($this))->assertSessionHasNoErrors();
    $this->put(route('entidades.update', $this->entidad), $this->entidad->only(['tipo_entidad', 'tipo_documento', 'nit_ci', 'razon_social']))->assertSessionHasNoErrors();

    expect(AuditoriaRegistro::count())->toBe(1);
});

test('la auditoría conserva el nombre que tenía la cuenta ese día', function () {
    crearEgresoAuditado($this);
    $this->caja->update(['nombre_cuenta' => 'CAJA CENTRAL']);

    expect(cambiosAuditoria(ultimaAuditoria())['detalles'][1][0]['cuenta'])->toBe('101 CAJA');
});

test('anular guarda el motivo y el cambio de estado', function () {
    $cf3j_comprobante = crearEgresoAuditado($this);

    $this->patch(route('comprobantes.anular', $cf3j_comprobante), ['motivo' => 'Se registró dos veces por error'])->assertSessionHasNoErrors();

    expect(ultimaAuditoria()->accion)->toBe('ANULAR')
        ->and(ultimaAuditoria()->motivo)->toBe('Se registró dos veces por error')
        ->and(cambiosAuditoria(ultimaAuditoria()))->toBe(['estado' => ['VIGENTE', 'ANULADO']]);
});

test('subir, reemplazar y editar con escaneado quedan en el historial del comprobante', function () {
    $cf3j_comprobante = crearEgresoAuditado($this);

    $this->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), ['archivo' => pdfAuditado()])->assertSessionHasNoErrors();
    $this->post(route('comprobantes.escaneado.reemplazar', $cf3j_comprobante), ['archivo' => pdfAuditado()])->assertSessionHasNoErrors();
    $this->put(route('comprobantes.update', $cf3j_comprobante), egresoAuditado($this, '500.00'))->assertSessionHasNoErrors();

    $cf3j_registros = AuditoriaRegistro::query()->where('comprobante_id', $cf3j_comprobante->id)->orderBy('id')->get();

    expect($cf3j_registros->pluck('accion')->all())->toBe(['CREAR', 'SUBIR', 'REEMPLAZAR', 'EDITAR'])
        ->and($cf3j_registros[1]->tabla_afectada)->toBe('comprobantes_escaneados')
        ->and($cf3j_registros[1]->referencia)->toBe('2-070001')
        ->and(cambiosAuditoria($cf3j_registros[3])['escaneado'])->toBe(['SUBIDO', 'PASÓ AL HISTORIAL']);
});

test('si el cambio falla no queda auditoría, y si falla la auditoría no queda el cambio', function () {
    $cf3j_comprobante = crearEgresoAuditado($this);

    // Glosa demasiado corta: se rechaza
    $this->put(route('comprobantes.update', $cf3j_comprobante), egresoAuditado($this, '500.00', ['glosa_general' => 'Corta']))->assertSessionHasErrors('glosa_general');
    expect(AuditoriaRegistro::count())->toBe(1);

    AuditoriaDetalle::creating(fn () => throw new RuntimeException('Sin espacio en el disco'));

    $this->put(route('comprobantes.update', $cf3j_comprobante), egresoAuditado($this, '500.00', ['glosa_general' => 'Pago de energía eléctrica de junio']))->assertServerError();
    $this->patch(route('entidades.estado', $this->entidad))->assertServerError();

    expect($cf3j_comprobante->refresh()->glosa_general)->toBe('Pago de energía eléctrica')
        ->and($cf3j_comprobante->detalles()->first()->debe)->toBe('450.00')
        ->and($this->entidad->refresh()->estado)->toBeTrue()
        ->and(AuditoriaRegistro::count())->toBe(1);
});

test('cerrar y reabrir conserva el motivo de cada reapertura', function () {
    $this->actingAs($this->admin);

    foreach (['Primera corrección pedida por gerencia', 'Segunda corrección pedida por gerencia'] as $cf3j_motivo) {
        $this->patch(route('gestiones.cerrar', 2025));
        $this->patch(route('gestiones.reabrir', 2025), ['motivo' => $cf3j_motivo])->assertSessionHasNoErrors();
    }

    expect(AuditoriaRegistro::query()->orderBy('id')->pluck('motivo', 'accion')->all())->toHaveKeys(['CERRAR', 'REABRIR'])
        ->and(AuditoriaRegistro::query()->where('accion', 'REABRIR')->orderBy('id')->pluck('motivo')->all())->toBe(['Primera corrección pedida por gerencia', 'Segunda corrección pedida por gerencia'])
        ->and(AuditoriaRegistro::query()->where('accion', 'CERRAR')->pluck('usuario_id')->unique()->all())->toBe([$this->admin->id])
        ->and(ultimaAuditoria()->referencia)->toBe('Gestión 2025');
});

test('el cierre automático es del sistema y no de quien inició sesión', function () {
    Gestion::delAnio(2025);

    $this->post(route('login'), ['email' => 'contador@campoferial3dejulio.com', 'password' => 'contador123'])->assertRedirect();
    $this->assertAuthenticatedAs($this->contador);

    expect(AuditoriaRegistro::count())->toBe(1) // entrar al sistema no se anota
        ->and(ultimaAuditoria()->only(['usuario_id', 'accion', 'ip_address']))->toBe(['usuario_id' => null, 'accion' => 'CERRAR', 'ip_address' => null])
        ->and(ultimaAuditoria()->nombreUsuario())->toBe('Sistema')
        ->and(cambiosAuditoria(ultimaAuditoria()))->toBe(['estado' => ['ABIERTA', 'CERRADA'], 'tipo_cierre' => [null, 'AUTOMATICO']]);
});

test('el plan de cuentas anota crear, editar, desactivar en cascada y eliminar', function () {
    $this->actingAs($this->admin);

    $this->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $this->caja->id, 'nombre_cuenta' => 'CAJA CHICA', 'flujo_efectivo' => 'EFECTIVO'])->assertSessionHasNoErrors();
    $cf3j_hija = Cuenta::query()->latest('id')->first();
    expect(ultimaAuditoria()->accion)->toBe('CREAR')->and(cambiosAuditoria(ultimaAuditoria())['cuenta_padre'])->toBe([null, '101 CAJA']);

    $this->put(route('plan_cuentas.update', $cf3j_hija), ['nombre_cuenta' => 'CAJA MENOR', 'flujo_efectivo' => 'EFECTIVO'])->assertSessionHasNoErrors();
    expect(cambiosAuditoria(ultimaAuditoria()))->toBe(['nombre_cuenta' => ['CAJA CHICA', 'CAJA MENOR']]);

    $this->patch(route('plan_cuentas.estado', $this->caja));
    expect(ultimaAuditoria()->accion)->toBe('DESACTIVAR')
        ->and(cambiosAuditoria(ultimaAuditoria()))->toBe(['estado' => ['ACTIVO', 'INACTIVO'], 'subcuentas' => [null, $cf3j_hija->codigo_cuenta]])
        ->and($cf3j_hija->refresh()->estado)->toBeFalse();

    $this->delete(route('plan_cuentas.destroy', $cf3j_hija));
    expect(ultimaAuditoria()->accion)->toBe('ELIMINAR')
        ->and(ultimaAuditoria()->referencia)->toBe("{$cf3j_hija->codigo_cuenta} CAJA MENOR")
        ->and(cambiosAuditoria(ultimaAuditoria())['nombre_cuenta'])->toBe(['CAJA MENOR', null]);
});

test('entidades, sus documentos y personal quedan anotados', function () {
    $this->actingAs($this->admin);

    $this->post(route('entidades.store'), ['tipo_entidad' => 'PERSONA', 'nit_ci' => '7654321', 'razon_social' => 'ANA FLORES'])->assertSessionHasNoErrors();
    expect(cambiosAuditoria(ultimaAuditoria())['estado'])->toBe([null, 'ACTIVO']);

    $cf3j_entidad = Entidad::where('nit_ci', '7654321')->first();
    $this->patch(route('entidades.estado', $cf3j_entidad));
    expect(ultimaAuditoria()->accion)->toBe('DESACTIVAR');

    $this->post(route('entidades.documentos.subir', $cf3j_entidad), ['tipo' => 'CI', 'archivo' => pdfAuditado()])->assertSessionHasNoErrors();
    expect(ultimaAuditoria()->only(['accion', 'referencia', 'comprobante_id']))->toBe(['accion' => 'SUBIR', 'referencia' => 'CI de ANA FLORES', 'comprobante_id' => null]);

    $this->post(route('entidades.documentos.reemplazar', [$cf3j_entidad, $cf3j_entidad->documentosIdentidad()->first()]), ['tipo' => 'CI', 'archivo' => pdfAuditado()])->assertSessionHasNoErrors();
    expect(ultimaAuditoria()->accion)->toBe('REEMPLAZAR');

    $this->post(route('personal.store'), ['ci' => '1234567', 'nombres' => 'LUIS', 'apellidos' => 'ROJAS', 'cargo' => 'CAJERO'])->assertSessionHasNoErrors();
    $cf3j_personal = Personal::where('ci', '1234567')->first();
    $this->put(route('personal.update', $cf3j_personal), ['ci' => '1234567', 'nombres' => 'LUIS', 'apellidos' => 'ROJAS', 'cargo' => 'AUXILIAR'])->assertSessionHasNoErrors();
    expect(ultimaAuditoria()->referencia)->toBe('LUIS ROJAS')->and(cambiosAuditoria(ultimaAuditoria()))->toBe(['cargo' => ['CAJERO', 'AUXILIAR']]);
});

test('usuarios y roles quedan anotados y ninguna contraseña se guarda', function () {
    $this->actingAs($this->admin);
    $cf3j_personal = Personal::factory()->create();

    $this->post(route('roles.store'), ['name' => 'AUXILIAR', 'permisos' => ['comprobantes.ver', 'entidades.ver']])->assertSessionHasNoErrors();
    $cf3j_rol = Role::findByName('AUXILIAR');
    $this->put(route('roles.update', $cf3j_rol), ['name' => 'AUXILIAR', 'permisos' => ['comprobantes.anular', 'comprobantes.ver']])->assertSessionHasNoErrors();
    expect(cambiosAuditoria(ultimaAuditoria()))->toBe(['permisos' => [['comprobantes.ver', 'entidades.ver'], ['comprobantes.anular', 'comprobantes.ver']]])
        ->and(ultimaAuditoria()->detalles->first()->filas())->toBe([['Permisos', 'Entidades: Ver', 'Comprobantes: Anular']]);

    $this->post(route('usuarios.store'), ['personal_id' => $cf3j_personal->id, 'email' => 'nuevo@campoferial.com', 'rol' => 'AUXILIAR', 'password' => 'secreta123', 'password_confirmation' => 'secreta123'])->assertSessionHasNoErrors();
    $cf3j_usuario = Usuario::where('email', 'nuevo@campoferial.com')->first();
    expect(cambiosAuditoria(ultimaAuditoria())['rol'])->toBe([null, 'AUXILIAR']);

    $this->put(route('usuarios.update', $cf3j_usuario), ['email' => 'nuevo@campoferial.com', 'rol' => 'CONTADOR'])->assertSessionHasNoErrors();
    expect(cambiosAuditoria(ultimaAuditoria()))->toBe(['rol' => ['AUXILIAR', 'CONTADOR']]);

    $this->patch(route('usuarios.password', $cf3j_usuario), ['password' => 'otraClave456', 'password_confirmation' => 'otraClave456'])->assertSessionHasNoErrors();
    expect(ultimaAuditoria()->accion)->toBe('RESTABLECER')->and(cambiosAuditoria(ultimaAuditoria()))->toBe(['password' => [null, 'RESTABLECIDA']]);

    $this->patch(route('usuarios.estado', $cf3j_usuario));
    expect(ultimaAuditoria()->accion)->toBe('DESACTIVAR');

    $this->delete(route('roles.destroy', $cf3j_rol));
    expect(ultimaAuditoria()->only(['accion', 'referencia']))->toBe(['accion' => 'ELIMINAR', 'referencia' => 'AUXILIAR']);

    $cf3j_textos = AuditoriaDetalle::query()->get()->toJson();
    expect($cf3j_textos)->not->toContain('secreta123')->not->toContain('otraClave456')->not->toContain($cf3j_usuario->refresh()->password_hash)->not->toContain('$2y$');
});

test('documentos generales y cotizaciones de un usuario quedan anotados; la cotización que se pide sola, no', function () {
    $this->actingAs($this->admin);
    $cf3j_datos = ['tipo' => 'OTRO', 'titulo' => 'Acta de reunión', 'numero' => '', 'fecha_documento' => '', 'relacionado' => '', 'descripcion' => '', 'datos_adicionales' => [['dato' => 'Lugar', 'valor' => 'Oruro']]];

    $this->post(route('documentos_generales.store'), [...$cf3j_datos, 'archivo' => pdfAuditado()])->assertSessionHasNoErrors();
    $cf3j_documento = DocumentoGeneral::first();
    expect(cambiosAuditoria(ultimaAuditoria())['datos_adicionales'])->toBe([null, 'Lugar: Oruro']);

    $this->post(route('documentos_generales.update', $cf3j_documento), [...$cf3j_datos, 'titulo' => 'Acta de directorio'])->assertSessionHasNoErrors();
    expect(cambiosAuditoria(ultimaAuditoria()))->toBe(['titulo' => ['Acta de reunión', 'Acta de directorio']]);

    $this->delete(route('documentos_generales.destroy', $cf3j_documento));
    expect(ultimaAuditoria()->only(['accion', 'referencia']))->toBe(['accion' => 'ELIMINAR', 'referencia' => 'Acta de directorio']);

    Http::fake([
        '*/tc/oficial*' => Http::response(['tc_oficial' => ['regimen' => 'flexible', 'valor' => 11.71, 'fecha' => '2026-07-10', 'desactualizado' => false]]),
        '*/tc/ufv*' => Http::response(['ufv' => ['valor' => 3.1, 'fecha' => '2026-07-10', 'desactualizado' => false]]),
    ]);
    $cf3j_antes = AuditoriaRegistro::count();
    expect(Cotizacion::delDia('2026-07-10'))->not->toBeNull()->and(AuditoriaRegistro::count())->toBe($cf3j_antes);

    $this->put(route('cotizaciones.update', Cotizacion::first()), ['valor_usd' => '12', 'valor_ufv' => '3.1'])->assertSessionHasNoErrors();
    expect(cambiosAuditoria(ultimaAuditoria()))->toBe(['valor_usd' => ['11.7100', '12.0000'], 'origen' => ['API', 'MANUAL']]);

    // El botón «Obtener del BCB» cambia el valor porque lo pidió el usuario
    $this->post(route('cotizaciones.obtener'), ['fecha' => '2026-07-10'])->assertSessionHasNoErrors();
    expect(ultimaAuditoria()->accion)->toBe('EDITAR')->and(cambiosAuditoria(ultimaAuditoria())['valor_usd'])->toBe(['12.0000', '11.7100']);

    $this->post(route('cotizaciones.store'), ['fecha' => '2026-07-09', 'valor_usd' => '11.5', 'valor_ufv' => '3.09'])->assertSessionHasNoErrors();
    expect(ultimaAuditoria()->only(['accion', 'referencia']))->toBe(['accion' => 'CREAR', 'referencia' => 'Cotización del 09/07/2026']);
});

test('los registros no se modifican ni se eliminan', function () {
    crearEgresoAuditado($this);

    expect(fn () => ultimaAuditoria()->update(['accion' => 'EDITAR']))->toThrow(LogicException::class)
        ->and(fn () => ultimaAuditoria()->delete())->toThrow(LogicException::class)
        ->and(fn () => AuditoriaDetalle::first()->update(['valor_nuevo' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => AuditoriaDetalle::first()->delete())->toThrow(LogicException::class);
});

test('el contador no ve la auditoría ni el historial del comprobante; el súper administrador sí', function () {
    $cf3j_comprobante = crearEgresoAuditado($this);

    $this->get(route('auditoria.index'))->assertForbidden();
    $this->get(route('auditoria.show', ultimaAuditoria()))->assertForbidden();
    $this->get(route('auditoria.exportar', 'xlsx'))->assertForbidden();
    $this->get(route('comprobantes.show', $cf3j_comprobante))->assertInertia(fn (Assert $page) => $page->where('historial', null));

    $this->actingAs($this->admin);
    $this->get(route('comprobantes.show', $cf3j_comprobante))->assertInertia(fn (Assert $page) => $page->has('historial', 1)->where('historial.0.accion', 'CREAR'));
    $this->get(route('auditoria.show', ultimaAuditoria()))->assertInertia(fn (Assert $page) => $page
        ->component('auditoria/Show')
        ->where('registro.correo', 'contador@campoferial3dejulio.com')
        ->where('comprobante.visible', true));

    // Con «ver» y sin «exportar» no descarga
    $this->actingAs(Usuario::factory()->create()->givePermissionTo('auditoria.ver'));
    $this->get(route('auditoria.index'))->assertOk();
    $this->get(route('auditoria.exportar', 'xlsx'))->assertForbidden();
});

test('la pantalla abre en comprobantes y filtra por módulo, usuario, acción, fechas y número', function () {
    $cf3j_comprobante = crearEgresoAuditado($this);
    $this->travelTo(Carbon::parse('2026-07-12 09:00:00'));
    // El número se corrige: cualquiera de los dos muestra todo el historial
    $this->put(route('comprobantes.update', $cf3j_comprobante), egresoAuditado($this, '450.00', ['numero_correlativo' => '7']))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->patch(route('entidades.estado', $this->entidad));
    $this->post(route('entidades.store'), ['tipo_entidad' => 'EMPRESA', 'nit_ci' => '123456789', 'razon_social' => 'CIEN S.R.L.'])->assertSessionHasNoErrors();

    $cf3j_total = fn (array $cf3j_filtros, int $cf3j_esperados) => $this->get(route('auditoria.index', $cf3j_filtros))
        ->assertInertia(fn (Assert $page) => $page->component('auditoria/Index')->where('registros.total', $cf3j_esperados));

    $cf3j_total([], 2);
    $cf3j_total(['modulo' => 'inventado'], 2);
    $cf3j_total(['modulo' => 'entidades'], 2);
    $cf3j_total(['modulo' => 'todos'], 4);
    $cf3j_total(['modulo' => 'todos', 'usuario' => $this->contador->id], 2);
    $cf3j_total(['modulo' => 'todos', 'usuario' => 'sistema'], 0);
    $cf3j_total(['modulo' => 'todos', 'accion' => 'DESACTIVAR'], 1);
    $cf3j_total(['desde' => '2026-07-11'], 1);
    $cf3j_total(['hasta' => '2026-07-10'], 1);
    $cf3j_total(['buscar' => '2-070001'], 2);
    $cf3j_total(['buscar' => '2-070007'], 2);
    $cf3j_total(['modulo' => 'todos', 'buscar' => '%'], 0);
    $cf3j_total(['buscar' => ['x'], 'usuario' => ['x'], 'desde' => 'ayer', 'modulo' => ['x']], 2);
});

test('exporta a Excel y PDF lo filtrado, sin fórmulas y con aviso si es demasiado', function () {
    $cf3j_comprobante = crearEgresoAuditado($this);
    $this->put(route('comprobantes.update', $cf3j_comprobante), egresoAuditado($this, '500.00'))->assertSessionHasNoErrors();
    $this->actingAs($this->admin);

    $cf3j_ruta = tempnam(sys_get_temp_dir(), 'auditoria');
    file_put_contents($cf3j_ruta, $this->get(route('auditoria.exportar', ['formato' => 'xlsx', 'accion' => 'EDITAR']))->assertOk()->streamedContent());
    $cf3j_hoja = IOFactory::createReader('Xlsx')->load($cf3j_ruta)->getActiveSheet();
    unlink($cf3j_ruta);

    // Una fila por línea del comprobante que cambió
    expect($cf3j_hoja->getHighestDataRow())->toBe(7)
        ->and($cf3j_hoja->getCell('F6')->getValue())->toBe('2-070001')
        ->and($cf3j_hoja->getCell('H6')->getValue())->toBe('Línea 1')
        ->and($cf3j_hoja->getCell('I6')->getValue())->toBe('101 CAJA — Debe 450.00')
        ->and($cf3j_hoja->getCell('J6')->getValue())->toBe('101 CAJA — Debe 500.00');

    $this->get(route('auditoria.exportar', 'pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get(route('auditoria.exportar', ['formato' => 'pdf', 'usuario' => 'sistema']))->assertOk();

    // Más acciones de las que admite el PDF
    AuditoriaRegistro::query()->insert(array_fill(0, AuditoriaExportador::MAX_REGISTROS['pdf'], [
        'usuario_id' => $this->admin->id, 'tabla_afectada' => 'comprobantes', 'registro_id' => 1, 'referencia' => 'X', 'accion' => 'EDITAR', 'fecha_hora' => now(),
    ]));
    $this->get(route('auditoria.exportar', 'pdf'))->assertRedirect(route('auditoria.index'))->assertSessionHas('inertia.flash_data.error');
});

test('la línea más larga posible de un comprobante cabe en la auditoría', function () {
    $cf3j_linea = ['cuenta' => '1010101001 '.str_repeat('Ñ', 100), 'glosa' => str_repeat('á', 250), 'debe' => '9999999999999.99', 'haber' => '0.00'];
    $cf3j_registro = Auditoria::registrar('EDITAR', crearEgresoAuditado($this), [], ['detalles' => array_fill(0, 100, $cf3j_linea)]);

    expect(strlen($cf3j_registro->detalles()->first()->valor_nuevo))->toBeGreaterThan(65535); // por eso la columna es mediumText
});
