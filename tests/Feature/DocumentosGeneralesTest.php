<?php

// Documentos generales: tipos y lo obligatorio de cada uno, búsqueda, documentos propios y ajenos, cambio de PDF y eliminación

use App\Models\DocumentoGeneral;
use App\Models\Usuario;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class]);
    $this->admin = Usuario::where('email', 'admin@campoferial3dejulio.com')->first();
    $this->contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();

    Storage::fake(DocumentoGeneral::DISCO);
});

// Datos de un contrato válido
function datosDocumento(array $cf3j_cambios = []): array
{
    return [
        'tipo' => 'CONTRATO',
        'codigo' => 'cf3j-015/2025',
        'referencia' => 'Alquiler del pabellón Quirquincho',
        'razon_social' => 'Juan Pérez Mamani',
        'archivo' => UploadedFile::fake()->create('documento.pdf', 100, 'application/pdf'),
        ...$cf3j_cambios,
    ];
}

// Sube un documento con el usuario y lo devuelve
function subirDocumento($cf3j_prueba, Usuario $cf3j_usuario, array $cf3j_cambios = []): DocumentoGeneral
{
    $cf3j_prueba->actingAs($cf3j_usuario)->post(route('documentos_generales.store'), datosDocumento($cf3j_cambios))->assertSessionHasNoErrors();

    return DocumentoGeneral::query()->latest('id')->first();
}

// Títulos que devuelve el listado con los filtros
function titulosDocumentos($cf3j_prueba, Usuario $cf3j_usuario, array $cf3j_filtros = []): array
{
    return collect($cf3j_prueba->actingAs($cf3j_usuario)->get(route('documentos_generales.index', $cf3j_filtros))->assertOk()
        ->viewData('page')['props']['documentos']['data'])->pluck('titulo')->all();
}

// Usuario con un rol propio y los permisos indicados del módulo
function usuarioDocumentos(array $cf3j_acciones): Usuario
{
    $cf3j_rol = Role::create(['name' => 'ROL '.implode(' ', $cf3j_acciones)]);
    $cf3j_rol->givePermissionTo(array_map(fn ($cf3j_accion) => "documentos_generales.{$cf3j_accion}", $cf3j_acciones));

    return Usuario::factory()->create()->assignRole($cf3j_rol);
}

test('sube un documento con su código y su razón social en mayúsculas', function () {
    $this->travelTo('2026-12-29 10:00:00');
    $cf3j_documento = subirDocumento($this, $this->contador);

    expect($cf3j_documento->only(['codigo', 'referencia', 'razon_social', 'usuario_id']))->toBe([
        'codigo' => 'CF3J-015/2025', 'referencia' => 'Alquiler del pabellón Quirquincho', 'razon_social' => 'JUAN PÉREZ MAMANI', 'usuario_id' => $this->contador->id,
    ])->and($cf3j_documento->texto_busqueda)->toBe('contrato cf3j-015/2025 alquiler del pabellon quirquincho juan perez mamani');
    Storage::disk(DocumentoGeneral::DISCO)->assertExists($cf3j_documento->ruta_archivo);

    $this->get(route('documentos_generales.show', $cf3j_documento))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('documentos_generales/Show')
            ->where('documento.titulo', 'Alquiler del pabellón Quirquincho')
            ->where('documento.subido_en', '29/12/2026 10:00')
            ->where('documento.administrable', true));
});

test('solo hay cuatro tipos, con su configuración completa', function () {
    expect(array_column(DocumentoGeneral::TIPOS, 'nombre'))->toBe(['Contrato', 'Orden de servicio', 'Solicitud a gerencia', 'Solicitud a contabilidad']);

    foreach (DocumentoGeneral::TIPOS as $cf3j_clave => $cf3j_tipo) {
        expect(strlen($cf3j_clave))->toBeLessThanOrEqual(30)->and($cf3j_tipo)->toHaveKeys(['nombre', ...DocumentoGeneral::CAMPOS_POR_TIPO]);
    }
});

test('la razón social es obligatoria siempre, la referencia en todos menos la orden de servicio y el código nunca', function (string $cf3j_tipo, array $cf3j_faltan) {
    $cf3j_vacios = ['tipo' => $cf3j_tipo, 'codigo' => '', 'referencia' => '', 'razon_social' => ''];

    $this->actingAs($this->contador)->post(route('documentos_generales.store'), datosDocumento($cf3j_vacios))
        ->assertSessionHasErrors($cf3j_faltan)
        ->assertSessionDoesntHaveErrors(array_diff(DocumentoGeneral::CAMPOS_POR_TIPO, $cf3j_faltan));

    expect(subirDocumento($this, $this->contador, ['tipo' => $cf3j_tipo, 'codigo' => ''])->codigo)->toBeNull();
})->with([
    ['CONTRATO', ['referencia', 'razon_social']],
    ['SOLICITUD_GERENCIA', ['referencia', 'razon_social']],
    ['SOLICITUD_CONTABILIDAD', ['referencia', 'razon_social']],
    ['ORDEN_SERVICIO', ['razon_social']],
]);

test('sin referencia, el documento se nombra con su tipo y su código o razón social', function () {
    $cf3j_datos = ['tipo' => 'ORDEN_SERVICIO', 'referencia' => ''];

    expect(subirDocumento($this, $this->contador, $cf3j_datos)->titulo())->toBe('Orden de servicio CF3J-015/2025')
        ->and(subirDocumento($this, $this->contador, [...$cf3j_datos, 'codigo' => ''])->titulo())->toBe('Orden de servicio JUAN PÉREZ MAMANI');
});

test('rechaza datos mal formados y archivos que no son PDF o pesan demasiado', function () {
    $cf3j_casos = [
        [['tipo' => 'MEMORANDUM'], 'tipo'],
        [['tipo' => ['CONTRATO']], 'tipo'],
        [['codigo' => 'ST-SOL-007/2025X'], 'codigo'], // 16 caracteres
        [['codigo' => 'ST 07/2025'], 'codigo'],
        [['codigo' => 'ST_07.2025'], 'codigo'],
        [['codigo' => '-/-'], 'codigo'],
        [['codigo' => ['x']], 'codigo'],
        [['referencia' => '<b>Hola</b>'], 'referencia'],
        [['referencia' => str_repeat('a', 151)], 'referencia'],
        [['razon_social' => str_repeat('a', 151)], 'razon_social'],
        [['archivo' => null], 'archivo'],
        [['archivo' => UploadedFile::fake()->create('foto.jpg', 50, 'image/jpeg')], 'archivo'],
        [['archivo' => UploadedFile::fake()->create('grande.pdf', DocumentoGeneral::MAX_KB + 1, 'application/pdf')], 'archivo'],
    ];

    foreach ($cf3j_casos as [$cf3j_cambios, $cf3j_campo]) {
        $this->actingAs($this->contador)->post(route('documentos_generales.store'), datosDocumento($cf3j_cambios))->assertSessionHasErrors([$cf3j_campo]);
    }

    expect(DocumentoGeneral::count())->toBe(0)
        ->and(Storage::disk(DocumentoGeneral::DISCO)->allFiles())->toBe([])
        ->and(subirDocumento($this, $this->contador, ['codigo' => 'ST-SOL-007/2025'])->codigo)->toBe('ST-SOL-007/2025'); // 15 justos
});

test('busca por cualquier dato, sin tildes, en cualquier orden y con una parte del código', function () {
    subirDocumento($this, $this->contador);
    subirDocumento($this, $this->contador, ['tipo' => 'ORDEN_SERVICIO', 'codigo' => 'ST-SOL-07/2025', 'referencia' => 'Reparación eléctrica al 100%', 'razon_social' => 'María Quispe']);

    foreach ([
        'mamani PEREZ' => 'Alquiler del pabellón Quirquincho',
        'pabellón' => 'Alquiler del pabellón Quirquincho',
        'sol-07' => 'Reparación eléctrica al 100%',
        'orden maria' => 'Reparación eléctrica al 100%',
        '100%' => 'Reparación eléctrica al 100%',
    ] as $cf3j_buscar => $cf3j_titulo) {
        expect(titulosDocumentos($this, $this->contador, ['buscar' => $cf3j_buscar]))->toBe([$cf3j_titulo]);
    }

    expect(titulosDocumentos($this, $this->contador, ['buscar' => 'perez electrica']))->toBe([])
        ->and(titulosDocumentos($this, $this->contador, ['buscar' => '_']))->toBe([])
        ->and(titulosDocumentos($this, $this->contador, ['buscar' => ['x']]))->toHaveCount(2);
});

test('filtra por tipo y por la fecha de subida, con los extremos incluidos', function () {
    $this->travelTo('2026-03-10 00:00:00');
    subirDocumento($this, $this->contador, ['referencia' => 'Marzo']);
    $this->travelTo('2026-07-22 23:59:59');
    subirDocumento($this, $this->contador, ['referencia' => 'Julio', 'tipo' => 'SOLICITUD_GERENCIA']);

    expect(titulosDocumentos($this, $this->contador))->toBe(['Julio', 'Marzo'])
        ->and(titulosDocumentos($this, $this->contador, ['tipo' => 'SOLICITUD_GERENCIA']))->toBe(['Julio'])
        ->and(titulosDocumentos($this, $this->contador, ['desde' => '2026-03-10', 'hasta' => '2026-07-22']))->toBe(['Julio', 'Marzo'])
        ->and(titulosDocumentos($this, $this->contador, ['desde' => '2026-03-11']))->toBe(['Julio'])
        ->and(titulosDocumentos($this, $this->contador, ['hasta' => '2026-07-21']))->toBe(['Marzo'])
        ->and(titulosDocumentos($this, $this->contador, ['desde' => '2026-02-31']))->toHaveCount(2);
});

test('sin ver_todos cada usuario ve solo lo que subió', function () {
    $cf3j_ajeno = subirDocumento($this, $this->admin, ['referencia' => 'Del administrador']);
    subirDocumento($this, $this->contador, ['referencia' => 'Del contador', 'codigo' => 'OTRO-1']);

    expect(titulosDocumentos($this, $this->contador))->toBe(['Del contador'])
        ->and(titulosDocumentos($this, $this->contador, ['buscar' => 'administrador']))->toBe([])
        ->and(titulosDocumentos($this, $this->admin))->toHaveCount(2);

    $this->actingAs($this->contador);
    foreach (['show', 'edit', 'ver', 'descargar'] as $cf3j_accion) {
        $this->get(route("documentos_generales.{$cf3j_accion}", $cf3j_ajeno))->assertNotFound();
    }
    $this->post(route('documentos_generales.update', $cf3j_ajeno), [])->assertNotFound();
    $this->delete(route('documentos_generales.destroy', $cf3j_ajeno))->assertNotFound();

    expect($cf3j_ajeno->fresh()->referencia)->toBe('Del administrador');
});

test('ver_todos permite ver y descargar los ajenos, pero no cambiarlos', function () {
    $cf3j_ajeno = subirDocumento($this, $this->contador);
    $cf3j_usuario = usuarioDocumentos(['ver', 'ver_todos', 'editar', 'eliminar', 'descargar']);

    $this->actingAs($cf3j_usuario)->get(route('documentos_generales.show', $cf3j_ajeno))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('documento.administrable', false));
    $this->get(route('documentos_generales.descargar', $cf3j_ajeno))->assertOk()->assertDownload('contrato-cf3j-015-2025.pdf');
    $this->get(route('documentos_generales.edit', $cf3j_ajeno))->assertForbidden();
    $this->post(route('documentos_generales.update', $cf3j_ajeno), datosDocumento())->assertForbidden();
    $this->delete(route('documentos_generales.destroy', $cf3j_ajeno))->assertForbidden();

    expect(DocumentoGeneral::count())->toBe(1);
});

test('cada acción exige su permiso', function () {
    $cf3j_usuario = usuarioDocumentos(['ver', 'subir']);
    $cf3j_propio = subirDocumento($this, $cf3j_usuario);

    $this->get(route('documentos_generales.ver', $cf3j_propio))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(route('documentos_generales.descargar', $cf3j_propio))->assertForbidden();
    $this->get(route('documentos_generales.edit', $cf3j_propio))->assertForbidden();
    $this->post(route('documentos_generales.update', $cf3j_propio), datosDocumento())->assertForbidden();
    $this->delete(route('documentos_generales.destroy', $cf3j_propio))->assertForbidden();

    $this->actingAs(usuarioDocumentos(['ver']))->get(route('documentos_generales.create'))->assertForbidden();
    $this->post(route('documentos_generales.store'), datosDocumento())->assertForbidden();
    $this->actingAs(Usuario::factory()->create())->get(route('documentos_generales.index'))->assertForbidden();
});

test('avisa si el código ya existe en el mismo tipo y nombra el documento solo a quien puede verlo', function () {
    subirDocumento($this, $this->admin);

    $this->actingAs($this->contador)->post(route('documentos_generales.store'), datosDocumento())->assertSessionHasErrors([
        'confirmacion' => 'Ya existe un documento del tipo Contrato con el código CF3J-015/2025. ¿Desea guardarlo de todos modos?',
    ]);
    $this->actingAs($this->admin)->post(route('documentos_generales.store'), datosDocumento())->assertSessionHasErrors([
        'confirmacion' => 'Ya existe un documento del tipo Contrato con el código CF3J-015/2025: «Alquiler del pabellón Quirquincho». ¿Desea guardarlo de todos modos?',
    ]);

    // Con la confirmación se guarda; en otro tipo no hay aviso
    $cf3j_repetido = subirDocumento($this, $this->contador, ['confirmado' => true]);
    subirDocumento($this, $this->contador, ['tipo' => 'SOLICITUD_GERENCIA']);
    expect(DocumentoGeneral::count())->toBe(3);

    // Al editar sin cambiar el código no se vuelve a preguntar
    $this->post(route('documentos_generales.update', $cf3j_repetido), datosDocumento(['referencia' => 'Otro título', 'archivo' => null]))->assertSessionHasNoErrors();
});

test('al editar conserva quién lo subió, actualiza la búsqueda y cambia el PDF solo si se envía otro', function () {
    $cf3j_documento = subirDocumento($this, $this->contador);
    $cf3j_ruta = $cf3j_documento->ruta_archivo;

    $cf3j_datos = datosDocumento(['referencia' => 'Alquiler corregido', 'archivo' => null]);
    $this->actingAs($this->admin)->post(route('documentos_generales.update', $cf3j_documento), $cf3j_datos)
        ->assertSessionHasNoErrors()->assertRedirect(route('documentos_generales.show', $cf3j_documento));

    $cf3j_documento->refresh();
    expect($cf3j_documento->ruta_archivo)->toBe($cf3j_ruta)
        ->and($cf3j_documento->usuario_id)->toBe($this->contador->id)
        ->and($cf3j_documento->texto_busqueda)->toContain('alquiler corregido')->not->toContain('quirquincho');

    $this->post(route('documentos_generales.update', $cf3j_documento), datosDocumento())->assertSessionHasNoErrors();
    Storage::disk(DocumentoGeneral::DISCO)->assertMissing($cf3j_ruta);
    Storage::disk(DocumentoGeneral::DISCO)->assertExists($cf3j_documento->refresh()->ruta_archivo);
});

test('eliminar borra el registro y su PDF', function () {
    $cf3j_documento = subirDocumento($this, $this->contador);

    $this->delete(route('documentos_generales.destroy', $cf3j_documento))->assertRedirect(route('documentos_generales.index'));

    expect(DocumentoGeneral::count())->toBe(0)
        ->and(Storage::disk(DocumentoGeneral::DISCO)->allFiles())->toBe([]);
});

test('si el PDF se perdió del servidor vuelve a la ficha con un aviso', function () {
    $cf3j_documento = subirDocumento($this, $this->contador);
    Storage::disk(DocumentoGeneral::DISCO)->delete($cf3j_documento->ruta_archivo);

    $this->get(route('documentos_generales.ver', $cf3j_documento))->assertRedirect(route('documentos_generales.show', $cf3j_documento));
});
