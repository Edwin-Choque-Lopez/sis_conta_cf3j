<?php

// Seguimiento: cada acción deja un solo registro con lo que cambió, un guardado fallido no deja nada y solo lo ve quien tiene el permiso

use App\Exports\SeguimientoExportador;
use App\Models\Comprobante;
use App\Models\Cotizacion;
use App\Models\Cuenta;
use App\Models\DocumentoGeneral;
use App\Models\Entidad;
use App\Models\Gestion;
use App\Models\Personal;
use App\Models\SeguimientoDetalle;
use App\Models\SeguimientoRegistro;
use App\Models\Usuario;
use App\Support\Seguimiento;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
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
function egresoSeguido($cf3j_prueba, string $cf3j_monto = '450.00', array $cf3j_cambios = []): array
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
function crearEgresoSeguido($cf3j_prueba, array $cf3j_cambios = []): Comprobante
{
    $cf3j_prueba->actingAs($cf3j_prueba->contador)->post(route('comprobantes.store'), egresoSeguido($cf3j_prueba, '450.00', $cf3j_cambios))->assertSessionHasNoErrors();

    return Comprobante::query()->latest('id')->first();
}

// Último registro y sus cambios: [campo => [antes, después]]
function ultimoSeguimiento(): SeguimientoRegistro
{
    return SeguimientoRegistro::query()->latest('id')->first();
}

function cambiosSeguimiento(SeguimientoRegistro $cf3j_registro): array
{
    return $cf3j_registro->detalles->mapWithKeys(fn (SeguimientoDetalle $cf3j_detalle) => [$cf3j_detalle->campo => [$cf3j_detalle->valor('valor_anterior'), $cf3j_detalle->valor('valor_nuevo')]])->all();
}

function pdfSeguimiento(): UploadedFile
{
    return UploadedFile::fake()->create('escaneado.pdf', 50, 'application/pdf');
}

test('registrar un comprobante anota quién, cuándo, desde dónde y sus datos', function () {
    $cf3j_comprobante = crearEgresoSeguido($this);
    $cf3j_registro = ultimoSeguimiento();
    $cf3j_cambios = cambiosSeguimiento($cf3j_registro);

    expect(SeguimientoRegistro::count())->toBe(1)
        ->and($cf3j_registro->only(['usuario_id', 'tabla_afectada', 'registro_id', 'comprobante_id', 'referencia', 'accion', 'ip_address']))->toBe([
            'usuario_id' => $this->contador->id, 'tabla_afectada' => 'comprobantes', 'registro_id' => $cf3j_comprobante->id,
            'comprobante_id' => $cf3j_comprobante->id, 'referencia' => '2-070001', 'accion' => 'CREAR', 'ip_address' => '127.0.0.1',
        ])
        ->and($cf3j_registro->fecha_hora->toDateTimeString())->toBe('2026-07-10 10:00:00')
        ->and($cf3j_cambios['destinatario'])->toBe([null, 'ELECTRICA ORURO'])
        ->and($cf3j_cambios['detalles'][1][0])->toBe(['cuenta' => '101 CAJA', 'glosa' => null, 'debe' => '450.00', 'haber' => '0.00']);
});

test('editar anota en un solo registro únicamente lo que cambió, con el valor de antes y el nuevo', function () {
    $cf3j_comprobante = crearEgresoSeguido($this);

    $this->actingAs($this->admin)->put(route('comprobantes.update', $cf3j_comprobante), egresoSeguido($this, '500.00', ['glosa_general' => 'Pago de energía eléctrica de junio']))
        ->assertSessionHasNoErrors();

    $cf3j_registro = ultimoSeguimiento();
    $cf3j_cambios = cambiosSeguimiento($cf3j_registro);

    expect(SeguimientoRegistro::count())->toBe(2)
        ->and($cf3j_registro->accion)->toBe('EDITAR')
        ->and($cf3j_registro->usuario_id)->toBe($this->admin->id)
        ->and(array_keys($cf3j_cambios))->toBe(['glosa_general', 'detalles'])
        ->and($cf3j_cambios['glosa_general'])->toBe(['Pago de energía eléctrica', 'Pago de energía eléctrica de junio'])
        ->and($cf3j_cambios['detalles'][0][0]['debe'])->toBe('450.00')
        ->and($cf3j_cambios['detalles'][1][0]['debe'])->toBe('500.00');
});

test('guardar sin cambiar nada no deja registro', function () {
    $cf3j_comprobante = crearEgresoSeguido($this);

    $this->put(route('comprobantes.update', $cf3j_comprobante), egresoSeguido($this))->assertSessionHasNoErrors();

    expect(SeguimientoRegistro::count())->toBe(1);
});

test('el seguimiento conserva el nombre que tenía la cuenta ese día', function () {
    crearEgresoSeguido($this);
    $this->caja->update(['nombre_cuenta' => 'CAJA CENTRAL']);

    expect(cambiosSeguimiento(ultimoSeguimiento())['detalles'][1][0]['cuenta'])->toBe('101 CAJA');
});

test('anular guarda el motivo y el cambio de estado', function () {
    $cf3j_comprobante = crearEgresoSeguido($this);

    $this->patch(route('comprobantes.anular', $cf3j_comprobante), ['motivo' => 'Se registró dos veces por error'])->assertSessionHasNoErrors();

    expect(ultimoSeguimiento()->accion)->toBe('ANULAR')
        ->and(ultimoSeguimiento()->motivo)->toBe('Se registró dos veces por error')
        ->and(cambiosSeguimiento(ultimoSeguimiento()))->toBe(['estado' => ['VIGENTE', 'ANULADO']]);
});

test('subir, reemplazar y editar con escaneado quedan en el historial del comprobante', function () {
    $cf3j_comprobante = crearEgresoSeguido($this);

    $this->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), ['archivo' => pdfSeguimiento()])->assertSessionHasNoErrors();
    $this->post(route('comprobantes.escaneado.reemplazar', $cf3j_comprobante), ['archivo' => pdfSeguimiento()])->assertSessionHasNoErrors();
    $this->put(route('comprobantes.update', $cf3j_comprobante), egresoSeguido($this, '500.00'))->assertSessionHasNoErrors();

    $cf3j_registros = SeguimientoRegistro::query()->where('comprobante_id', $cf3j_comprobante->id)->orderBy('id')->get();

    expect($cf3j_registros->pluck('accion')->all())->toBe(['CREAR', 'SUBIR', 'REEMPLAZAR', 'EDITAR'])
        ->and($cf3j_registros[1]->tabla_afectada)->toBe('comprobantes_escaneados')
        ->and($cf3j_registros[1]->referencia)->toBe('2-070001')
        ->and(cambiosSeguimiento($cf3j_registros[3])['escaneado'])->toBe(['SUBIDO', 'PASÓ AL HISTORIAL']);
});

test('si el cambio falla no queda seguimiento, y si falla el seguimiento no queda el cambio', function () {
    $cf3j_comprobante = crearEgresoSeguido($this);

    // Glosa demasiado corta: se rechaza
    $this->put(route('comprobantes.update', $cf3j_comprobante), egresoSeguido($this, '500.00', ['glosa_general' => 'Corta']))->assertSessionHasErrors('glosa_general');
    expect(SeguimientoRegistro::count())->toBe(1);

    SeguimientoDetalle::creating(fn () => throw new RuntimeException('Sin espacio en el disco'));

    $this->put(route('comprobantes.update', $cf3j_comprobante), egresoSeguido($this, '500.00', ['glosa_general' => 'Pago de energía eléctrica de junio']))->assertServerError();
    $this->actingAs($this->admin)->patch(route('gestiones.cerrar', 2025))->assertServerError();

    expect($cf3j_comprobante->refresh()->glosa_general)->toBe('Pago de energía eléctrica')
        ->and($cf3j_comprobante->detalles()->first()->debe)->toBe('450.00')
        ->and(Gestion::estaCerrada(2025))->toBeFalse()
        ->and(SeguimientoRegistro::count())->toBe(1);
});

test('cerrar y reabrir conserva el motivo de cada reapertura', function () {
    $this->actingAs($this->admin);

    foreach (['Primera corrección pedida por gerencia', 'Segunda corrección pedida por gerencia'] as $cf3j_motivo) {
        $this->patch(route('gestiones.cerrar', 2025));
        $this->patch(route('gestiones.reabrir', 2025), ['motivo' => $cf3j_motivo])->assertSessionHasNoErrors();
    }

    expect(SeguimientoRegistro::query()->orderBy('id')->pluck('motivo', 'accion')->all())->toHaveKeys(['CERRAR', 'REABRIR'])
        ->and(SeguimientoRegistro::query()->where('accion', 'REABRIR')->orderBy('id')->pluck('motivo')->all())->toBe(['Primera corrección pedida por gerencia', 'Segunda corrección pedida por gerencia'])
        ->and(SeguimientoRegistro::query()->where('accion', 'CERRAR')->pluck('usuario_id')->unique()->all())->toBe([$this->admin->id])
        ->and(ultimoSeguimiento()->referencia)->toBe('Gestión 2025');
});

test('el cierre automático es del sistema y no de quien inició sesión', function () {
    Gestion::delAnio(2025);

    $this->post(route('login'), ['email' => 'contador@campoferial3dejulio.com', 'password' => 'contador123'])->assertRedirect();
    $this->assertAuthenticatedAs($this->contador);

    expect(SeguimientoRegistro::count())->toBe(1) // entrar al sistema no se anota
        ->and(ultimoSeguimiento()->only(['usuario_id', 'accion', 'ip_address']))->toBe(['usuario_id' => null, 'accion' => 'CERRAR', 'ip_address' => null])
        ->and(ultimoSeguimiento()->nombreUsuario())->toBe('Sistema')
        ->and(ultimoSeguimiento()->resumen()['tipo_cierre'])->toBe('Automático')
        ->and(cambiosSeguimiento(ultimoSeguimiento()))->toBe(['estado' => ['ABIERTA', 'CERRADA'], 'tipo_cierre' => [null, 'AUTOMATICO']]);
});

test('los demás módulos guardan sus cambios sin dejar registro', function () {
    $this->actingAs($this->admin);
    $cf3j_documento = ['tipo' => 'CONTRATO', 'codigo' => '', 'referencia' => 'Acta de reunión', 'razon_social' => 'Juan Pérez'];
    $cf3j_claves = ['password' => 'secreta123', 'password_confirmation' => 'secreta123'];

    $this->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $this->caja->id, 'nombre_cuenta' => 'CAJA CHICA', 'flujo_efectivo' => 'EFECTIVO'])->assertSessionHasNoErrors();
    $cf3j_hija = Cuenta::query()->latest('id')->first();
    $this->put(route('plan_cuentas.update', $cf3j_hija), ['nombre_cuenta' => 'CAJA MENOR', 'flujo_efectivo' => 'EFECTIVO'])->assertSessionHasNoErrors();
    $this->patch(route('plan_cuentas.estado', $this->caja), ['estado' => false]);
    expect($cf3j_hija->refresh()->only(['nombre_cuenta', 'estado']))->toBe(['nombre_cuenta' => 'CAJA MENOR', 'estado' => false]);
    $this->delete(route('plan_cuentas.destroy', $cf3j_hija));
    expect(Cuenta::find($cf3j_hija->id))->toBeNull();

    $this->patch(route('entidades.estado', $this->entidad), ['estado' => false]);
    $this->post(route('entidades.documentos.subir', $this->entidad), ['tipo' => 'NIT', 'archivo' => pdfSeguimiento()])->assertSessionHasNoErrors();
    $this->post(route('entidades.documentos.reemplazar', [$this->entidad, $this->entidad->documentosIdentidad()->first()]), ['tipo' => 'NIT', 'archivo' => pdfSeguimiento()])->assertSessionHasNoErrors();
    expect($this->entidad->refresh()->estado)->toBeFalse();

    $this->post(route('personal.store'), ['ci' => '1234567', 'nombres' => 'LUIS', 'apellidos' => 'ROJAS', 'cargo' => 'CAJERO'])->assertSessionHasNoErrors();
    $this->post(route('roles.store'), ['name' => 'AUXILIAR', 'permisos' => ['comprobantes.ver']])->assertSessionHasNoErrors();
    $this->put(route('roles.update', Role::findByName('AUXILIAR')), ['name' => 'AUXILIAR', 'permisos' => ['entidades.ver']])->assertSessionHasNoErrors();
    $this->post(route('usuarios.store'), ['personal_id' => Personal::where('ci', '1234567')->value('id'), 'email' => 'nuevo@campoferial.com', 'rol' => 'AUXILIAR', ...$cf3j_claves])->assertSessionHasNoErrors();
    $cf3j_usuario = Usuario::where('email', 'nuevo@campoferial.com')->first();
    $this->put(route('usuarios.update', $cf3j_usuario), ['email' => 'nuevo@campoferial.com', 'rol' => 'CONTADOR'])->assertSessionHasNoErrors();
    $this->patch(route('usuarios.password', $cf3j_usuario), $cf3j_claves)->assertSessionHasNoErrors();
    $this->delete(route('roles.destroy', Role::findByName('AUXILIAR')));
    expect($cf3j_usuario->refresh()->getRoleNames()->all())->toBe(['CONTADOR'])->and(Role::where('name', 'AUXILIAR')->exists())->toBeFalse();

    $this->post(route('documentos_generales.store'), [...$cf3j_documento, 'archivo' => pdfSeguimiento()])->assertSessionHasNoErrors();
    $this->post(route('documentos_generales.update', DocumentoGeneral::first()), [...$cf3j_documento, 'referencia' => 'Acta de directorio'])->assertSessionHasNoErrors();
    $this->delete(route('documentos_generales.destroy', DocumentoGeneral::first()));
    $this->post(route('cotizaciones.store'), ['fecha' => '2026-07-09', 'valor_usd' => '11.5', 'valor_ufv' => '3.09'])->assertSessionHasNoErrors();
    $this->put(route('cotizaciones.update', Cotizacion::first()), ['valor_usd' => '12', 'valor_ufv' => '3.1'])->assertSessionHasNoErrors();
    expect(DocumentoGeneral::count())->toBe(0)->and(Cotizacion::first()->valor_usd)->toBe('12.0000');

    expect(SeguimientoRegistro::count())->toBe(0);
});

test('los registros no se modifican ni se eliminan', function () {
    crearEgresoSeguido($this);

    expect(fn () => ultimoSeguimiento()->update(['accion' => 'EDITAR']))->toThrow(LogicException::class)
        ->and(fn () => ultimoSeguimiento()->delete())->toThrow(LogicException::class)
        ->and(fn () => SeguimientoDetalle::first()->update(['valor_nuevo' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => SeguimientoDetalle::first()->delete())->toThrow(LogicException::class);
});

test('el contador no ve el seguimiento ni el historial del comprobante; el súper administrador sí', function () {
    $cf3j_comprobante = crearEgresoSeguido($this);

    $this->get(route('seguimiento.index'))->assertForbidden();
    $this->get(route('seguimiento.show', ultimoSeguimiento()))->assertForbidden();
    $this->get(route('seguimiento.exportar', 'xlsx'))->assertForbidden();
    $this->get(route('comprobantes.show', $cf3j_comprobante))->assertInertia(fn (Assert $page) => $page->where('historial', null));

    $this->actingAs($this->admin);
    $this->get(route('comprobantes.show', $cf3j_comprobante))->assertInertia(fn (Assert $page) => $page->has('historial', 1)->where('historial.0.accion', 'CREAR'));
    $this->get(route('seguimiento.show', ultimoSeguimiento()))->assertInertia(fn (Assert $page) => $page
        ->component('seguimiento/Show')
        ->where('registro.correo', 'contador@campoferial3dejulio.com')
        ->where('comprobante.visible', true));

    // Con «ver» y sin «exportar» no descarga
    $this->actingAs(Usuario::factory()->create()->givePermissionTo('seguimiento.ver'));
    $this->get(route('seguimiento.index'))->assertOk();
    $this->get(route('seguimiento.exportar', 'xlsx'))->assertForbidden();
});

test('la pantalla abre con comprobantes y gestiones y filtra por módulo, usuario, acción, fechas y número', function () {
    $cf3j_comprobante = crearEgresoSeguido($this);
    $this->travelTo(Carbon::parse('2026-07-12 09:00:00'));
    // El número se corrige: cualquiera de los dos muestra todo el historial
    $this->put(route('comprobantes.update', $cf3j_comprobante), egresoSeguido($this, '450.00', ['numero_correlativo' => '7']))->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->patch(route('gestiones.cerrar', 2025));

    $cf3j_total = fn (array $cf3j_filtros, int $cf3j_esperados) => $this->get(route('seguimiento.index', $cf3j_filtros))
        ->assertInertia(fn (Assert $page) => $page->component('seguimiento/Index')->where('registros.total', $cf3j_esperados));

    $cf3j_total([], 3);
    $cf3j_total(['modulo' => 'usuarios'], 3); // un módulo que no tiene seguimiento se ignora
    $cf3j_total(['modulo' => 'comprobantes'], 2);
    $cf3j_total(['modulo' => 'gestiones'], 1);
    $cf3j_total(['usuario' => $this->contador->id], 2);
    $cf3j_total(['usuario' => 'sistema'], 0);
    $cf3j_total(['accion' => 'CERRAR'], 1);
    $cf3j_total(['desde' => '2026-07-11'], 2);
    $cf3j_total(['hasta' => '2026-07-10'], 1);
    $cf3j_total(['buscar' => '2-070001'], 2);
    $cf3j_total(['buscar' => '2-070007'], 2);
    $cf3j_total(['buscar' => 'gestión 2025'], 1);
    $cf3j_total(['buscar' => '%'], 0);
    $cf3j_total(['buscar' => ['x'], 'usuario' => ['x'], 'desde' => 'ayer', 'modulo' => ['x']], 3);

    $this->get(route('seguimiento.index'))->assertInertia(fn (Assert $page) => $page
        ->where('registros.data.0.tipo_cierre', 'Manual')
        ->where('registros.data.1.tipo_cierre', null));
});

test('exporta a Excel y PDF lo filtrado, sin fórmulas y con aviso si es demasiado', function () {
    $cf3j_comprobante = crearEgresoSeguido($this);
    $this->put(route('comprobantes.update', $cf3j_comprobante), egresoSeguido($this, '500.00'))->assertSessionHasNoErrors();
    $this->actingAs($this->admin);

    $cf3j_ruta = tempnam(sys_get_temp_dir(), 'seguimiento');
    file_put_contents($cf3j_ruta, $this->get(route('seguimiento.exportar', ['formato' => 'xlsx', 'accion' => 'EDITAR']))->assertOk()->streamedContent());
    $cf3j_hoja = IOFactory::createReader('Xlsx')->load($cf3j_ruta)->getActiveSheet();
    unlink($cf3j_ruta);

    // Una fila por línea del comprobante que cambió
    expect($cf3j_hoja->getHighestDataRow())->toBe(7)
        ->and($cf3j_hoja->getCell('F6')->getValue())->toBe('2-070001')
        ->and($cf3j_hoja->getCell('H6')->getValue())->toBe('Línea 1')
        ->and($cf3j_hoja->getCell('I6')->getValue())->toBe('101 CAJA — Debe 450.00')
        ->and($cf3j_hoja->getCell('J6')->getValue())->toBe('101 CAJA — Debe 500.00');

    $this->get(route('seguimiento.exportar', 'pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->get(route('seguimiento.exportar', ['formato' => 'pdf', 'usuario' => 'sistema']))->assertOk();

    // Más acciones de las que admite el PDF
    SeguimientoRegistro::query()->insert(array_fill(0, SeguimientoExportador::MAX_REGISTROS['pdf'], [
        'usuario_id' => $this->admin->id, 'tabla_afectada' => 'comprobantes', 'registro_id' => 1, 'referencia' => 'X', 'accion' => 'EDITAR', 'fecha_hora' => now(),
    ]));
    $this->get(route('seguimiento.exportar', 'pdf'))->assertRedirect(route('seguimiento.index'))->assertSessionHas('inertia.flash_data.error');
});

test('la línea más larga posible de un comprobante cabe en el seguimiento', function () {
    $cf3j_linea = ['cuenta' => '1010101001 '.str_repeat('Ñ', 100), 'glosa' => str_repeat('á', 250), 'debe' => '9999999999999.99', 'haber' => '0.00'];
    $cf3j_registro = Seguimiento::registrar('EDITAR', crearEgresoSeguido($this), [], ['detalles' => array_fill(0, 100, $cf3j_linea)]);

    expect(strlen($cf3j_registro->detalles()->first()->valor_nuevo))->toBeGreaterThan(65535); // por eso la columna es mediumText
});
