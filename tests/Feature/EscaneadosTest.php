<?php

// Comprobantes escaneados (tabla comprobantes_escaneados): un PDF por comprobante, subir, ver, reemplazar, permisos y tabla del Dashboard

use App\Http\Controllers\ComprobanteController;
use App\Http\Controllers\EscaneadoController;
use App\Models\Comprobante;
use App\Models\ComprobanteEscaneado;
use App\Models\ComprobanteEscaneadoHistorial;
use App\Models\Entidad;
use App\Models\Usuario;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Database\QueryException;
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

    Storage::fake(ComprobanteEscaneado::DISCO);
    $this->travelTo(Carbon::parse('2026-07-10 10:00:00'));
});

// Comprobante mínimo (sin líneas) para las pruebas de escaneados
function comprobanteEscaneado($cf3j_prueba, array $cf3j_cambios = []): Comprobante
{
    $cf3j_fecha = Carbon::parse($cf3j_cambios['fecha'] ?? '2026-07-05');

    return Comprobante::create([...[
        'tipo_comprobante' => 'INGRESO',
        'fecha' => $cf3j_fecha->toDateString(),
        'gestion' => $cf3j_fecha->year,
        'mes' => $cf3j_fecha->month,
        'numero_correlativo' => Comprobante::siguienteNumero('INGRESO', $cf3j_fecha->year, $cf3j_fecha->month),
        'entidad_id' => $cf3j_prueba->entidad->id,
        'usuario_id' => $cf3j_prueba->admin->id,
        'moneda' => 'BOB',
        'glosa_general' => 'Cobro de alquiler de stands',
        'estado' => Comprobante::ESTADO_VIGENTE,
    ], ...$cf3j_cambios]);
}

// PDF falso de prueba (en kilobytes)
function pdfFalso(int $cf3j_kb = 200, string $cf3j_nombre = 'escaneado.pdf'): UploadedFile
{
    return UploadedFile::fake()->create($cf3j_nombre, $cf3j_kb, 'application/pdf');
}

test('sube el escaneado en PDF al disco privado con el usuario que lo subió', function () {
    $cf3j_comprobante = comprobanteEscaneado($this);

    $this->actingAs($this->contador)
        ->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), ['archivo' => pdfFalso()])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.success');

    $cf3j_archivo = ComprobanteEscaneado::first();

    expect($cf3j_archivo->comprobante_id)->toBe($cf3j_comprobante->id)
        ->and($cf3j_archivo->usuario_id)->toBe($this->contador->id)
        ->and($cf3j_archivo->ruta_archivo)->toStartWith('comprobantes/2026/1-070001-')
        ->and($cf3j_archivo->ruta_archivo)->toEndWith('.pdf');

    Storage::disk(ComprobanteEscaneado::DISCO)->assertExists($cf3j_archivo->ruta_archivo);
});

test('solo acepta PDF de hasta 10 MB y exige el archivo', function () {
    $cf3j_comprobante = comprobanteEscaneado($this);
    $cf3j_ruta = route('comprobantes.escaneado.subir', $cf3j_comprobante);

    $this->actingAs($this->admin)->post($cf3j_ruta, [])
        ->assertSessionHasErrors(['archivo' => 'Elija el PDF del comprobante escaneado.']);
    $this->actingAs($this->admin)->post($cf3j_ruta, ['archivo' => UploadedFile::fake()->image('foto.jpg')])
        ->assertSessionHasErrors(['archivo' => 'El escaneado debe ser un archivo PDF.']);
    $this->actingAs($this->admin)->post($cf3j_ruta, ['archivo' => UploadedFile::fake()->create('falso.pdf', 10, 'text/plain')])
        ->assertSessionHasErrors('archivo');
    $this->actingAs($this->admin)->post($cf3j_ruta, ['archivo' => pdfFalso(ComprobanteEscaneado::MAX_KB + 1)])
        ->assertSessionHasErrors(['archivo' => 'El PDF no puede pesar más de 10 MB.']);

    // Justo en el límite sí pasa
    $this->actingAs($this->admin)->post($cf3j_ruta, ['archivo' => pdfFalso(ComprobanteEscaneado::MAX_KB)])->assertSessionHasNoErrors();

    expect(ComprobanteEscaneado::count())->toBe(1);
});

test('un comprobante tiene un solo escaneado: el segundo se rechaza y no deja archivos sueltos', function () {
    $cf3j_comprobante = comprobanteEscaneado($this);

    $this->actingAs($this->admin)->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), ['archivo' => pdfFalso()]);
    $this->actingAs($this->admin)->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), ['archivo' => pdfFalso()])
        ->assertSessionHas('inertia.flash_data.error', EscaneadoController::ERROR_YA_TIENE);

    expect(ComprobanteEscaneado::count())->toBe(1)
        ->and(Storage::disk(ComprobanteEscaneado::DISCO)->allFiles())->toHaveCount(1);
});

test('reemplazar cambia el archivo y el usuario, y guarda el anterior en el historial', function () {
    $cf3j_comprobante = comprobanteEscaneado($this);
    $this->actingAs($this->admin)->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), ['archivo' => pdfFalso()]);
    $cf3j_anterior = ComprobanteEscaneado::first()->ruta_archivo;

    $this->actingAs($this->contador)
        ->post(route('comprobantes.escaneado.reemplazar', $cf3j_comprobante), ['archivo' => pdfFalso(300)])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('inertia.flash_data.success');

    $cf3j_archivo = ComprobanteEscaneado::first();

    expect(ComprobanteEscaneado::count())->toBe(1)
        ->and($cf3j_archivo->ruta_archivo)->not->toBe($cf3j_anterior)
        ->and($cf3j_archivo->usuario_id)->toBe($this->contador->id);

    Storage::disk(ComprobanteEscaneado::DISCO)->assertMissing($cf3j_anterior);
    $cf3j_historial = ComprobanteEscaneadoHistorial::first();
    expect($cf3j_historial->motivo)->toBe('REEMPLAZADO')
        ->and($cf3j_historial->usuario_id)->toBe($this->admin->id)
        ->and($cf3j_historial->desvinculado_por)->toBe($this->contador->id);
    Storage::disk(ComprobanteEscaneado::DISCO)->assertExists($cf3j_historial->ruta_archivo);
    Storage::disk(ComprobanteEscaneado::DISCO)->assertExists($cf3j_archivo->ruta_archivo);

    // Un reemplazo inválido no toca el escaneado actual
    $this->actingAs($this->admin)
        ->post(route('comprobantes.escaneado.reemplazar', $cf3j_comprobante), ['archivo' => UploadedFile::fake()->image('foto.png')])
        ->assertSessionHasErrors('archivo');

    expect(ComprobanteEscaneado::first()->ruta_archivo)->toBe($cf3j_archivo->ruta_archivo);
});

test('no se reemplaza lo que todavía no se subió', function () {
    $cf3j_comprobante = comprobanteEscaneado($this);

    $this->actingAs($this->admin)
        ->post(route('comprobantes.escaneado.reemplazar', $cf3j_comprobante), ['archivo' => pdfFalso()])
        ->assertSessionHas('inertia.flash_data.error', EscaneadoController::ERROR_SIN_ESCANEADO);

    expect(ComprobanteEscaneado::count())->toBe(0)
        ->and(Storage::disk(ComprobanteEscaneado::DISCO)->allFiles())->toBeEmpty();
});

test('ver muestra el PDF en el navegador, y avisa si no existe', function () {
    $cf3j_comprobante = comprobanteEscaneado($this);

    $this->actingAs($this->admin)->get(route('comprobantes.escaneado.ver', $cf3j_comprobante))
        ->assertRedirect(route('comprobantes.show', $cf3j_comprobante))
        ->assertSessionHas('inertia.flash_data.error', EscaneadoController::ERROR_SIN_ESCANEADO);

    $this->actingAs($this->admin)->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), ['archivo' => pdfFalso()]);

    $this->actingAs($this->admin)->get(route('comprobantes.escaneado.ver', $cf3j_comprobante))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertHeader('content-disposition', 'inline; filename=escaneado-1-070001.pdf');

    // El registro existe pero el archivo se perdió del disco
    Storage::disk(ComprobanteEscaneado::DISCO)->delete(ComprobanteEscaneado::first()->ruta_archivo);

    $this->actingAs($this->admin)->get(route('comprobantes.escaneado.ver', $cf3j_comprobante))
        ->assertSessionHas('inertia.flash_data.error', EscaneadoController::ERROR_ARCHIVO_PERDIDO);
});

test('los anulados también reciben su escaneado; los de gestiones antiguas no', function () {
    $cf3j_anulado = comprobanteEscaneado($this, ['estado' => Comprobante::ESTADO_ANULADO]);

    $this->actingAs($this->admin)->post(route('comprobantes.escaneado.subir', $cf3j_anulado), ['archivo' => pdfFalso()])
        ->assertSessionHasNoErrors();
    expect($cf3j_anulado->escaneado()->exists())->toBeTrue();

    // Hace dos años: ya no es visible (la gestión anterior, 2025, sí lo es)
    $cf3j_antiguo2024 = comprobanteEscaneado($this, ['fecha' => '2024-12-20']);

    foreach (['comprobantes.escaneado.subir', 'comprobantes.escaneado.reemplazar'] as $cf3j_ruta) {
        $this->actingAs($this->admin)->post(route($cf3j_ruta, $cf3j_antiguo2024), ['archivo' => pdfFalso()])
            ->assertRedirect(route('comprobantes.index'))
            ->assertSessionHas('inertia.flash_data.error', ComprobanteController::ERROR_OTRA_GESTION);
    }

    $this->actingAs($this->admin)->get(route('comprobantes.escaneado.ver', $cf3j_antiguo2024))
        ->assertRedirect(route('comprobantes.index'));

    expect($cf3j_antiguo2024->escaneado()->exists())->toBeFalse();
});

test('los permisos protegen subir, reemplazar y ver', function () {
    $cf3j_comprobante = comprobanteEscaneado($this);
    $cf3j_rol = Role::create(['name' => 'SOLO SUBIR']);
    $cf3j_rol->syncPermissions(['comprobantes.ver', 'comprobantes_escaneados.subir']);
    $cf3j_soloSubir = Usuario::factory()->create()->assignRole($cf3j_rol);
    $cf3j_sinPermiso = Usuario::factory()->create();

    $this->actingAs($cf3j_sinPermiso)->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), ['archivo' => pdfFalso()])->assertForbidden();

    $this->actingAs($cf3j_soloSubir)->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), ['archivo' => pdfFalso()])->assertSessionHasNoErrors();
    $this->actingAs($cf3j_soloSubir)->post(route('comprobantes.escaneado.reemplazar', $cf3j_comprobante), ['archivo' => pdfFalso()])->assertForbidden();
    $this->actingAs($cf3j_soloSubir)->get(route('comprobantes.escaneado.ver', $cf3j_comprobante))->assertForbidden();
    $this->actingAs($cf3j_sinPermiso)->get(route('comprobantes.escaneado.ver', $cf3j_comprobante))->assertForbidden();

    // Sin sesión, al login
    auth()->logout();
    $this->get(route('comprobantes.escaneado.ver', $cf3j_comprobante))->assertRedirect(route('login'));
});

test('la ficha y el índice indican si el comprobante tiene escaneado', function () {
    $cf3j_con = comprobanteEscaneado($this);
    $cf3j_sin = comprobanteEscaneado($this);
    $this->actingAs($this->admin)->post(route('comprobantes.escaneado.subir', $cf3j_con), ['archivo' => pdfFalso()]);

    $this->actingAs($this->admin)->get(route('comprobantes.show', $cf3j_con))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('comprobante.escaneado.subido_por', $this->admin->personal->nombre_completo));
    $this->actingAs($this->admin)->get(route('comprobantes.show', $cf3j_sin))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('comprobante.escaneado', null));

    $this->actingAs($this->admin)->get(route('comprobantes.index'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->where('comprobantes.data.0.id', $cf3j_sin->id)->where('comprobantes.data.0.tiene_escaneado', false)
            ->where('comprobantes.data.1.id', $cf3j_con->id)->where('comprobantes.data.1.tiene_escaneado', true));
});

test('el Dashboard lista solo los vigentes de las gestiones abiertas sin escaneado, los más antiguos primero', function () {
    $cf3j_reciente = comprobanteEscaneado($this, ['fecha' => '2026-07-08']);
    $cf3j_antiguo = comprobanteEscaneado($this, ['fecha' => '2026-03-02']);
    $cf3j_conEscaneado = comprobanteEscaneado($this);
    comprobanteEscaneado($this, ['estado' => Comprobante::ESTADO_ANULADO]);
    comprobanteEscaneado($this, ['fecha' => '2024-11-11']);
    $this->actingAs($this->admin)->post(route('comprobantes.escaneado.subir', $cf3j_conEscaneado), ['archivo' => pdfFalso()]);

    $this->actingAs($this->contador)->get(route('dashboard'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('Dashboard')
            ->where('sinEscaneado.total', 2)
            ->where('sinEscaneado.data.0.id', $cf3j_antiguo->id)
            ->where('sinEscaneado.data.0.numero', '1-030001')
            ->where('sinEscaneado.data.0.destinatario', $this->entidad->razon_social)
            ->where('sinEscaneado.data.1.id', $cf3j_reciente->id));

    // Al subir el escaneado desaparece de la lista
    $this->actingAs($this->contador)->post(route('comprobantes.escaneado.subir', $cf3j_antiguo), ['archivo' => pdfFalso()]);
    $this->actingAs($this->contador)->get(route('dashboard'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('sinEscaneado.total', 1));
});

test('el Dashboard pagina de 20 en 20 y no muestra la tabla a quien no puede subir escaneados', function () {
    foreach (range(1, 22) as $cf3j_vuelta) {
        comprobanteEscaneado($this);
    }

    $this->actingAs($this->admin)->get(route('dashboard', ['pagina' => 2]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('sinEscaneado.total', 22)->has('sinEscaneado.data', 2));

    $cf3j_rol = Role::create(['name' => 'CONSULTA']);
    $cf3j_rol->syncPermissions(['comprobantes.ver']);
    $cf3j_consulta = Usuario::factory()->create()->assignRole($cf3j_rol);

    $this->actingAs($cf3j_consulta)->get(route('dashboard'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('Dashboard')->where('sinEscaneado', null));
});

test('un comprobante con escaneado no se puede borrar de la base de datos (llave foránea)', function () {
    $cf3j_comprobante = comprobanteEscaneado($this);
    $this->actingAs($this->admin)->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), ['archivo' => pdfFalso()]);

    expect(fn () => $cf3j_comprobante->delete())->toThrow(QueryException::class);
});

test('si el archivo supera el límite del servidor, vuelve con un aviso en lugar del error 413', function () {
    $cf3j_comprobante = comprobanteEscaneado($this);

    $this->actingAs($this->admin)
        ->from(route('comprobantes.show', $cf3j_comprobante))
        ->withServerVariables(['CONTENT_LENGTH' => (string) (1024 * 1024 * 1024)])
        ->post(route('comprobantes.escaneado.subir', $cf3j_comprobante), [])
        ->assertRedirect(route('comprobantes.show', $cf3j_comprobante))
        ->assertSessionHas('inertia.flash_data.error', 'El archivo es más grande de lo que acepta el servidor. Elija uno más liviano.');
});
