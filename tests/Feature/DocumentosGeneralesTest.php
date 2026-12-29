<?php

// Documentos generales: tipos, datos adicionales, búsqueda, documentos propios y ajenos, cambio de PDF y eliminación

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
        'titulo' => 'Alquiler del pabellón Quirquincho',
        'numero' => 'cf3j-015/2025',
        'fecha_documento' => '2025-03-10',
        'relacionado' => 'Juan Pérez Mamani',
        'descripcion' => '',
        'datos_adicionales' => [['dato' => 'Vigencia', 'valor' => 'Hasta el 30/04/2025'], ['dato' => 'Monto', 'valor' => '']],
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

test('sube un documento con sus datos adicionales y descarta los que no tienen valor', function () {
    $cf3j_documento = subirDocumento($this, $this->contador);

    expect($cf3j_documento->numero)->toBe('CF3J-015/2025')
        ->and($cf3j_documento->usuario_id)->toBe($this->contador->id)
        ->and($cf3j_documento->datos_adicionales)->toBe([['dato' => 'Vigencia', 'valor' => 'Hasta el 30/04/2025']])
        ->and($cf3j_documento->texto_busqueda)->toBe('contrato alquiler del pabellon quirquincho cf3j-015/2025 juan perez mamani 10/03/2025 vigencia hasta el 30/04/2025');
    Storage::disk(DocumentoGeneral::DISCO)->assertExists($cf3j_documento->ruta_archivo);

    $this->get(route('documentos_generales.show', $cf3j_documento))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('documentos_generales/Show')
            ->where('documento.fecha_documento', '10/03/2025')
            ->where('documento.administrable', true)
            ->has('documento.datos_adicionales', 1));
});

test('todos los tipos de la lista tienen su configuración completa y caben en la columna', function () {
    foreach (DocumentoGeneral::TIPOS as $cf3j_clave => $cf3j_tipo) {
        expect(strlen($cf3j_clave))->toBeLessThanOrEqual(30)
            ->and($cf3j_tipo)->toHaveKeys(['nombre', 'sugeridos', ...DocumentoGeneral::CAMPOS_POR_TIPO]);
    }
});

test('lo obligatorio depende del tipo y lo que el tipo no pide no se guarda', function () {
    $cf3j_vacios = ['numero' => '', 'fecha_documento' => '', 'relacionado' => ''];

    $this->actingAs($this->contador)->post(route('documentos_generales.store'), datosDocumento($cf3j_vacios))
        ->assertSessionHasErrors(['numero', 'fecha_documento', 'relacionado']);
    $this->post(route('documentos_generales.store'), datosDocumento(['tipo' => 'REGLAMENTO', ...$cf3j_vacios]))
        ->assertSessionHasErrors(['fecha_documento'])->assertSessionDoesntHaveErrors(['numero', 'relacionado']);

    expect(subirDocumento($this, $this->contador, ['tipo' => 'OTRO', ...$cf3j_vacios])->numero)->toBeNull()
        ->and(subirDocumento($this, $this->contador, ['tipo' => 'REGLAMENTO'])->relacionado)->toBeNull();
});

test('rechaza datos mal formados y archivos que no son PDF o pesan demasiado', function () {
    $cf3j_casos = [
        [['tipo' => 'FACTURA'], 'tipo'],
        [['tipo' => ['CONTRATO']], 'tipo'],
        [['titulo' => ''], 'titulo'],
        [['titulo' => '<b>Hola</b>'], 'titulo'],
        [['fecha_documento' => '2205-03-10'], 'fecha_documento'],
        [['fecha_documento' => '10/03/2025'], 'fecha_documento'],
        [['datos_adicionales' => 'texto'], 'datos_adicionales'],
        [['datos_adicionales' => ['texto']], 'datos_adicionales.0'],
        [['datos_adicionales' => [['dato' => '', 'valor' => '2']]], 'datos_adicionales.0.dato'],
        [['datos_adicionales' => [['dato' => 'Versión', 'valor' => '1'], ['dato' => 'versión', 'valor' => '2']]], 'datos_adicionales.0.dato'],
        [['datos_adicionales' => array_map(fn ($cf3j_numero) => ['dato' => "Dato {$cf3j_numero}", 'valor' => '1'], range(1, 11))], 'datos_adicionales'],
        [['archivo' => null], 'archivo'],
        [['archivo' => UploadedFile::fake()->create('foto.jpg', 50, 'image/jpeg')], 'archivo'],
        [['archivo' => UploadedFile::fake()->create('grande.pdf', DocumentoGeneral::MAX_KB + 1, 'application/pdf')], 'archivo'],
    ];

    foreach ($cf3j_casos as [$cf3j_cambios, $cf3j_campo]) {
        $this->actingAs($this->contador)->post(route('documentos_generales.store'), datosDocumento($cf3j_cambios))->assertSessionHasErrors([$cf3j_campo]);
    }

    expect(DocumentoGeneral::count())->toBe(0)
        ->and(Storage::disk(DocumentoGeneral::DISCO)->allFiles())->toBe([]);
});

test('busca por cualquier dato, sin tildes, en cualquier orden y con una parte del número', function () {
    subirDocumento($this, $this->contador);
    subirDocumento($this, $this->contador, ['tipo' => 'ORDEN_SERVICIO', 'titulo' => 'Reparación eléctrica', 'numero' => 'ST-SOL-07/2025', 'fecha_documento' => '2025-07-22',
        'relacionado' => 'María Quispe', 'datos_adicionales' => [['dato' => 'Área', 'valor' => 'Mantenimiento 100%']]]);

    foreach ([
        'mamani PEREZ' => 'Alquiler del pabellón Quirquincho',
        'pabellón' => 'Alquiler del pabellón Quirquincho',
        'sol-07' => 'Reparación eléctrica',
        'area mantenimiento' => 'Reparación eléctrica',
        '22/07/2025' => 'Reparación eléctrica',
        '100%' => 'Reparación eléctrica',
    ] as $cf3j_buscar => $cf3j_titulo) {
        expect(titulosDocumentos($this, $this->contador, ['buscar' => $cf3j_buscar]))->toBe([$cf3j_titulo]);
    }

    expect(titulosDocumentos($this, $this->contador, ['buscar' => 'perez mantenimiento']))->toBe([])
        ->and(titulosDocumentos($this, $this->contador, ['buscar' => '_']))->toBe([])
        ->and(titulosDocumentos($this, $this->contador, ['buscar' => ['x']]))->toHaveCount(2);
});

test('filtra por tipo y por la fecha del documento, con los extremos incluidos', function () {
    subirDocumento($this, $this->contador, ['titulo' => 'Marzo']);
    subirDocumento($this, $this->contador, ['titulo' => 'Julio', 'tipo' => 'SOLICITUD', 'fecha_documento' => '2025-07-22']);
    subirDocumento($this, $this->contador, ['titulo' => 'Sin fecha', 'tipo' => 'OTRO', 'fecha_documento' => '']);

    expect(titulosDocumentos($this, $this->contador))->toBe(['Sin fecha', 'Julio', 'Marzo'])
        ->and(titulosDocumentos($this, $this->contador, ['tipo' => 'SOLICITUD']))->toBe(['Julio'])
        ->and(titulosDocumentos($this, $this->contador, ['desde' => '2025-03-10', 'hasta' => '2025-07-22']))->toBe(['Julio', 'Marzo'])
        ->and(titulosDocumentos($this, $this->contador, ['desde' => '2025-03-11']))->toBe(['Julio'])
        ->and(titulosDocumentos($this, $this->contador, ['hasta' => '2025-07-21']))->toBe(['Marzo'])
        ->and(titulosDocumentos($this, $this->contador, ['desde' => '2025-02-31']))->toHaveCount(3);
});

test('sin ver_todos cada usuario ve solo lo que subió', function () {
    $cf3j_ajeno = subirDocumento($this, $this->admin, ['titulo' => 'Del administrador']);
    subirDocumento($this, $this->contador, ['titulo' => 'Del contador', 'numero' => 'OTRO-1']);

    expect(titulosDocumentos($this, $this->contador))->toBe(['Del contador'])
        ->and(titulosDocumentos($this, $this->contador, ['buscar' => 'administrador']))->toBe([])
        ->and(titulosDocumentos($this, $this->admin))->toHaveCount(2);

    $this->actingAs($this->contador);
    foreach (['show', 'edit', 'ver', 'descargar'] as $cf3j_accion) {
        $this->get(route("documentos_generales.{$cf3j_accion}", $cf3j_ajeno))->assertNotFound();
    }
    $this->post(route('documentos_generales.update', $cf3j_ajeno), [])->assertNotFound();
    $this->delete(route('documentos_generales.destroy', $cf3j_ajeno))->assertNotFound();

    expect($cf3j_ajeno->fresh()->titulo)->toBe('Del administrador');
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

test('avisa si el número ya existe en el mismo tipo y nombra el documento solo a quien puede verlo', function () {
    subirDocumento($this, $this->admin);

    $this->actingAs($this->contador)->post(route('documentos_generales.store'), datosDocumento())->assertSessionHasErrors([
        'confirmacion' => 'Ya existe un documento del tipo Contrato con el número CF3J-015/2025. ¿Desea guardarlo de todos modos?',
    ]);
    $this->actingAs($this->admin)->post(route('documentos_generales.store'), datosDocumento())->assertSessionHasErrors([
        'confirmacion' => 'Ya existe un documento del tipo Contrato con el número CF3J-015/2025: «Alquiler del pabellón Quirquincho». ¿Desea guardarlo de todos modos?',
    ]);

    // Con la confirmación se guarda; en otro tipo no hay aviso
    $cf3j_repetido = subirDocumento($this, $this->contador, ['confirmado' => true]);
    subirDocumento($this, $this->contador, ['tipo' => 'SOLICITUD']);
    expect(DocumentoGeneral::count())->toBe(3);

    // Al editar sin cambiar el número no se vuelve a preguntar
    $this->post(route('documentos_generales.update', $cf3j_repetido), datosDocumento(['titulo' => 'Otro título', 'archivo' => null]))->assertSessionHasNoErrors();
});

test('al editar conserva quién lo subió, actualiza la búsqueda y cambia el PDF solo si se envía otro', function () {
    $cf3j_documento = subirDocumento($this, $this->contador);
    $cf3j_ruta = $cf3j_documento->ruta_archivo;

    // Sin filas de datos adicionales el navegador no envía el campo
    $cf3j_datos = datosDocumento(['titulo' => 'Alquiler corregido', 'archivo' => null]);
    unset($cf3j_datos['datos_adicionales']);
    $this->actingAs($this->admin)->post(route('documentos_generales.update', $cf3j_documento), $cf3j_datos)
        ->assertSessionHasNoErrors()->assertRedirect(route('documentos_generales.show', $cf3j_documento));

    $cf3j_documento->refresh();
    expect($cf3j_documento->ruta_archivo)->toBe($cf3j_ruta)
        ->and($cf3j_documento->usuario_id)->toBe($this->contador->id)
        ->and($cf3j_documento->datos_adicionales)->toBe([])
        ->and($cf3j_documento->texto_busqueda)->toContain('alquiler corregido')->not->toContain('vigencia');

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
