<?php

// Documentos de identidad de entidades (tabla documentos_identidad_entidad): varios por entidad (CI o NIT), subir, ver, descargar, reemplazar y permisos

use App\Models\DocumentoIdentidad;
use App\Models\Entidad;
use App\Models\Usuario;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class]);
    $this->admin = Usuario::where('email', 'admin@campoferial3dejulio.com')->first();
    $this->contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    $this->entidad = Entidad::factory()->create();

    Storage::fake(DocumentoIdentidad::DISCO);
});

// PDF falso del tamaño indicado (en KB)
function pdfIdentidad(int $cf3j_kb = 100): UploadedFile
{
    return UploadedFile::fake()->create('documento.pdf', $cf3j_kb, 'application/pdf');
}

test('una entidad puede tener varios documentos de identidad', function () {
    $this->actingAs($this->contador)->post(route('entidades.documentos.subir', $this->entidad), ['tipo' => 'CI', 'archivo' => pdfIdentidad()])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->contador)->post(route('entidades.documentos.subir', $this->entidad), ['tipo' => 'NIT', 'archivo' => pdfIdentidad()])
        ->assertSessionHasNoErrors();

    $cf3j_documentos = $this->entidad->documentosIdentidad()->get();

    expect($cf3j_documentos)->toHaveCount(2)
        ->and($cf3j_documentos->pluck('tipo')->sort()->values()->all())->toBe(['CI', 'NIT'])
        ->and($cf3j_documentos->first()->usuario_id)->toBe($this->contador->id);

    foreach ($cf3j_documentos as $cf3j_documento) {
        Storage::disk(DocumentoIdentidad::DISCO)->assertExists($cf3j_documento->ruta_archivo);
    }
});

test('solo acepta CI o NIT y archivos PDF de hasta 10 MB', function () {
    $cf3j_ruta = route('entidades.documentos.subir', $this->entidad);

    $this->actingAs($this->admin)->post($cf3j_ruta, ['tipo' => 'LICENCIA', 'archivo' => pdfIdentidad()])->assertSessionHasErrors(['tipo']);
    $this->actingAs($this->admin)->post($cf3j_ruta, ['archivo' => pdfIdentidad()])->assertSessionHasErrors(['tipo']);
    $this->actingAs($this->admin)->post($cf3j_ruta, ['tipo' => 'CI', 'archivo' => UploadedFile::fake()->create('foto.jpg', 50, 'image/jpeg')])
        ->assertSessionHasErrors(['archivo']);
    $this->actingAs($this->admin)->post($cf3j_ruta, ['tipo' => 'CI', 'archivo' => pdfIdentidad(DocumentoIdentidad::MAX_KB + 1)])
        ->assertSessionHasErrors(['archivo']);

    expect(DocumentoIdentidad::count())->toBe(0)
        ->and(Storage::disk(DocumentoIdentidad::DISCO)->allFiles())->toBeEmpty();
});

test('reemplazar cambia el PDF, conserva el tipo y borra el anterior', function () {
    $this->actingAs($this->admin)->post(route('entidades.documentos.subir', $this->entidad), ['tipo' => 'NIT', 'archivo' => pdfIdentidad()]);
    $cf3j_documento = DocumentoIdentidad::first();
    $cf3j_anterior = $cf3j_documento->ruta_archivo;

    $this->actingAs($this->contador)
        ->post(route('entidades.documentos.reemplazar', [$this->entidad, $cf3j_documento]), ['tipo' => 'CI', 'archivo' => pdfIdentidad()])
        ->assertSessionHasNoErrors();

    $cf3j_documento->refresh();

    expect(DocumentoIdentidad::count())->toBe(1)
        ->and($cf3j_documento->tipo)->toBe('NIT')
        ->and($cf3j_documento->usuario_id)->toBe($this->contador->id)
        ->and($cf3j_documento->ruta_archivo)->not->toBe($cf3j_anterior);
    Storage::disk(DocumentoIdentidad::DISCO)->assertMissing($cf3j_anterior);
    Storage::disk(DocumentoIdentidad::DISCO)->assertExists($cf3j_documento->ruta_archivo);
});

test('ver lo muestra en el navegador y descargar lo baja', function () {
    $this->actingAs($this->admin)->post(route('entidades.documentos.subir', $this->entidad), ['tipo' => 'CI', 'archivo' => pdfIdentidad()]);
    $cf3j_documento = DocumentoIdentidad::first();

    $cf3j_ver = $this->actingAs($this->contador)->get(route('entidades.documentos.ver', [$this->entidad, $cf3j_documento]))->assertOk();
    expect($cf3j_ver->headers->get('content-disposition'))->toStartWith('inline');

    $cf3j_bajar = $this->actingAs($this->contador)->get(route('entidades.documentos.descargar', [$this->entidad, $cf3j_documento]))->assertOk();
    expect($cf3j_bajar->headers->get('content-disposition'))->toStartWith('attachment');

    // Si el archivo se perdió del disco, vuelve a la ficha con un aviso
    Storage::disk(DocumentoIdentidad::DISCO)->delete($cf3j_documento->ruta_archivo);
    $this->actingAs($this->contador)->get(route('entidades.documentos.ver', [$this->entidad, $cf3j_documento]))
        ->assertRedirect(route('entidades.show', $this->entidad));
});

test('un documento no se consulta desde otra entidad', function () {
    $this->actingAs($this->admin)->post(route('entidades.documentos.subir', $this->entidad), ['tipo' => 'CI', 'archivo' => pdfIdentidad()]);
    $cf3j_documento = DocumentoIdentidad::first();
    $cf3j_otra = Entidad::factory()->create();

    $this->actingAs($this->admin)->get(route('entidades.documentos.ver', [$cf3j_otra, $cf3j_documento]))->assertNotFound();
    $this->actingAs($this->admin)->post(route('entidades.documentos.reemplazar', [$cf3j_otra, $cf3j_documento]), ['archivo' => pdfIdentidad()])
        ->assertNotFound();
});

test('los permisos protegen subir, reemplazar, ver y descargar', function () {
    $this->actingAs($this->admin)->post(route('entidades.documentos.subir', $this->entidad), ['tipo' => 'CI', 'archivo' => pdfIdentidad()]);
    $cf3j_documento = DocumentoIdentidad::first();
    $cf3j_rol = Role::create(['name' => 'SOLO VER']);
    $cf3j_rol->syncPermissions(['entidades.ver', 'documentos_identidad.ver']);
    $cf3j_soloVer = Usuario::factory()->create()->assignRole($cf3j_rol);

    $this->actingAs($cf3j_soloVer)->get(route('entidades.documentos.ver', [$this->entidad, $cf3j_documento]))->assertOk();
    $this->actingAs($cf3j_soloVer)->get(route('entidades.documentos.descargar', [$this->entidad, $cf3j_documento]))->assertForbidden();
    $this->actingAs($cf3j_soloVer)->post(route('entidades.documentos.subir', $this->entidad), ['tipo' => 'CI', 'archivo' => pdfIdentidad()])->assertForbidden();
    $this->actingAs($cf3j_soloVer)->post(route('entidades.documentos.reemplazar', [$this->entidad, $cf3j_documento]), ['archivo' => pdfIdentidad()])->assertForbidden();

    // No existe la acción de eliminar
    expect(Permission::where('name', 'documentos_identidad.eliminar')->exists())->toBeFalse();
});

test('la ficha de la entidad lista sus documentos solo a quien puede verlos', function () {
    $this->actingAs($this->admin)->post(route('entidades.documentos.subir', $this->entidad), ['tipo' => 'NIT', 'archivo' => pdfIdentidad()]);

    $this->actingAs($this->contador)->get(route('entidades.show', $this->entidad))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('entidades/Show')
            ->has('documentos', 1)
            ->where('documentos.0.tipo', 'NIT')
            ->where('documentos.0.subido_por', $this->admin->personal->nombre_completo));

    $cf3j_rol = Role::create(['name' => 'SOLO ENTIDADES']);
    $cf3j_rol->syncPermissions(['entidades.ver']);
    $cf3j_usuario = Usuario::factory()->create()->assignRole($cf3j_rol);

    $this->actingAs($cf3j_usuario)->get(route('entidades.show', $this->entidad))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('documentos', null));
});

test('la pantalla de roles muestra los permisos con nombres descriptivos', function () {
    $this->actingAs($this->admin)->get(route('roles.create'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('roles/Create')
            ->where('modulos', fn ($cf3j_modulos) => collect($cf3j_modulos)->contains(fn ($cf3j_modulo) => $cf3j_modulo['modulo'] === 'comprobantes_escaneados'
                    && $cf3j_modulo['titulo'] === 'Comprobantes escaneados'
                    && collect($cf3j_modulo['permisos'])->pluck('nombre')->sort()->values()->all() === ['comprobantes_escaneados.reemplazar', 'comprobantes_escaneados.subir', 'comprobantes_escaneados.ver', 'comprobantes_escaneados.ver_historial'])
                && collect($cf3j_modulos)->contains(fn ($cf3j_modulo) => $cf3j_modulo['titulo'] === 'Documentos de identidad de entidades')
                && collect($cf3j_modulos)->contains(fn ($cf3j_modulo) => $cf3j_modulo['titulo'] === 'Personal')));
});
