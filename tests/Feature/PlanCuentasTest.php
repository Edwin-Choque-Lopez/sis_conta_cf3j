<?php

// Plan de cuentas: carga del plan 2026, jerarquía de 7 niveles, nivel 1 fijo y reglas de movimiento

use App\Models\Cuenta;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->admin = Usuario::where('email', 'admin@campoferial3dejulio.com')->first();
});

function cuenta(string $codigo): Cuenta
{
    return Cuenta::where('codigo_cuenta', $codigo)->firstOrFail();
}

// Crea una subcuenta como administrador y devuelve la cuenta creada
function crearSubcuenta($test, Cuenta $padre, string $nombre = 'NUEVA'): Cuenta
{
    $test->actingAs($test->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $padre->id, 'nombre_cuenta' => $nombre])
        ->assertSessionHasNoErrors();

    return Cuenta::where('cuenta_padre_id', $padre->id)->latest('id')->first();
}

test('el seeder carga el plan 2026 con los separadores como agrupadores', function () {
    expect(Cuenta::count())->toBe(459)
        ->and(Cuenta::where('nivel', 1)->pluck('nombre_cuenta')->all())
        ->toBe(['ACTIVO', 'PASIVO', 'PATRIMONIO', 'INGRESOS', 'EGRESOS']);

    $separador = cuenta('4010102010');
    expect($separador->nombre_cuenta)->toBe('INGRESO EXPOTECO')
        ->and($separador->nivel)->toBe(5)
        ->and($separador->acepta_movimiento)->toBeFalse();

    $hija = cuenta('4010102010001');
    expect($hija->nivel)->toBe(6)
        ->and($hija->cuenta_padre_id)->toBe($separador->id)
        ->and($hija->acepta_movimiento)->toBeTrue();

    expect(cuenta('2010301002')->hijas()->count())->toBe(4)
        ->and(Cuenta::where('nombre_cuenta', 'like', 'XX%')->exists())->toBeFalse()
        ->and(Cuenta::where('nivel', 1)->where('acepta_movimiento', true)->exists())->toBeFalse()
        ->and(cuenta('1010101001')->acepta_movimiento)->toBeTrue()
        ->and(cuenta('1010101')->acepta_movimiento)->toBeFalse();
});

test('sin el permiso plan_cuentas.ver no se accede al plan de cuentas', function () {
    $this->actingAs(Usuario::factory()->create())->get(route('plan_cuentas.index'))->assertForbidden();
});

test('el listado envía el plan completo con el conteo de subcuentas', function () {
    $this->actingAs($this->admin)
        ->get(route('plan_cuentas.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('cuentas/Index')
            ->has('cuentas', 459)
            ->where('nivelMaximo', 7)
            ->where('cuentas.0.codigo_cuenta', '1')
            ->where('cuentas.0.hijas_count', 2));
});

test('el formulario de creación muestra el código que se asignará', function () {
    $this->actingAs($this->admin)
        ->get(route('plan_cuentas.create', ['padre' => cuenta('1010101')->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('cuentas/Create')
            ->where('codigo', '1010101004')
            ->where('correlativoSugerido', '004')
            ->where('digitos', 3)
            ->where('ocupados.0.correlativo', '001')
            ->where('nivel', 5));
});

test('el correlativo sugerido se puede cambiar por otro libre con los dígitos exactos', function () {
    $padre = cuenta('1010101');
    $datos = fn (string $correlativo) => ['cuenta_padre_id' => $padre->id, 'nombre_cuenta' => 'CAJA AUXILIAR', 'correlativo' => $correlativo];

    // Dígitos exactos del nivel (3 en el nivel 5) y distinto de cero
    foreach (['7', '0007', '0a7', '000'] as $invalido) {
        $this->actingAs($this->admin)->post(route('plan_cuentas.store'), $datos($invalido))->assertSessionHasErrors('correlativo');
    }

    $this->actingAs($this->admin)->post(route('plan_cuentas.store'), $datos('007'))->assertSessionHasNoErrors();
    expect(Cuenta::where('codigo_cuenta', '1010101007')->value('nombre_cuenta'))->toBe('CAJA AUXILIAR');

    // Vacío: se usa el sugerido (el primer hueco libre)
    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $padre->id, 'nombre_cuenta' => 'OTRA CAJA', 'correlativo' => ''])
        ->assertSessionHasNoErrors();
    expect(Cuenta::where('codigo_cuenta', '1010101004')->value('nombre_cuenta'))->toBe('OTRA CAJA');
});

test('no se acepta un código en uso ni el de una cuenta desactivada', function () {
    $padre = cuenta('1010101');
    $activa = cuenta('1010101001');
    $inactiva = cuenta('1010101002');
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', $inactiva));

    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $padre->id, 'nombre_cuenta' => 'NUEVA', 'correlativo' => '001'])
        ->assertSessionHasErrors(['correlativo' => "El código 1010101001 ya lo usa la cuenta {$activa->nombre_cuenta}."]);

    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $padre->id, 'nombre_cuenta' => 'NUEVA', 'correlativo' => '002'])
        ->assertSessionHasErrors(['correlativo' => "El código 1010101002 pertenece a la cuenta desactivada {$inactiva->nombre_cuenta}; puede reactivarla en lugar de crear otra."]);

    expect(Cuenta::where('nombre_cuenta', 'NUEVA')->exists())->toBeFalse();
});

test('al editar se cambia el código solo en cuentas sin subcuentas ni movimientos', function () {
    $hoja = cuenta('1010101003');

    $this->actingAs($this->admin)->get(route('plan_cuentas.edit', $hoja))
        ->assertInertia(fn (Assert $page) => $page
            ->where('puedeCambiarCodigo', true)
            ->where('cuenta.correlativo', '003')
            ->missing('ocupados.2'));

    // Repetir el de una hermana no se permite; uno libre sí, y conservar el propio tampoco da error
    $this->actingAs($this->admin)
        ->put(route('plan_cuentas.update', $hoja), ['nombre_cuenta' => $hoja->nombre_cuenta, 'correlativo' => '001'])
        ->assertSessionHasErrors('correlativo');
    $this->actingAs($this->admin)
        ->put(route('plan_cuentas.update', $hoja), ['nombre_cuenta' => $hoja->nombre_cuenta, 'correlativo' => '003'])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->admin)
        ->put(route('plan_cuentas.update', $hoja), ['nombre_cuenta' => $hoja->nombre_cuenta, 'correlativo' => '009'])
        ->assertSessionHasNoErrors();
    expect($hoja->fresh()->codigo_cuenta)->toBe('1010101009');

    // Una cuenta con subcuentas conserva su código
    $agrupadora = cuenta('1010101');
    $this->actingAs($this->admin)->get(route('plan_cuentas.edit', $agrupadora))
        ->assertInertia(fn (Assert $page) => $page->where('puedeCambiarCodigo', false));
    $this->actingAs($this->admin)
        ->put(route('plan_cuentas.update', $agrupadora), ['nombre_cuenta' => $agrupadora->nombre_cuenta, 'correlativo' => '09'])
        ->assertSessionHasErrors(['correlativo' => 'El código solo se puede cambiar en una cuenta sin subcuentas ni movimientos.']);
    expect($agrupadora->fresh()->codigo_cuenta)->toBe('1010101');
});

test('crear una subcuenta genera el código y el padre deja de aceptar movimiento', function () {
    $padre = cuenta('1010101001'); // nivel 5, hoja

    $nueva = crearSubcuenta($this, $padre, 'CAJA SUCURSAL');

    expect($nueva->codigo_cuenta)->toBe('1010101001001')
        ->and($nueva->nivel)->toBe(6)
        ->and($nueva->acepta_movimiento)->toBeTrue()
        ->and($padre->fresh()->acepta_movimiento)->toBeFalse();

    expect(crearSubcuenta($this, $padre)->codigo_cuenta)->toBe('1010101001002');
});

test('una cuenta de nivel 2 se crea bajo una de nivel 1', function () {
    $nueva = crearSubcuenta($this, cuenta('3'), 'OTRO PATRIMONIO');

    expect($nueva->codigo_cuenta)->toBe('302')
        ->and($nueva->nivel)->toBe(2);
});

test('el correlativo usa el primer hueco libre, también los del plan inicial', function () {
    // Las hijas de nivel 5 de 4010102 son 001-010, 025, 032, 038, 046 y 054 (los separadores se reestructuraron)
    expect(crearSubcuenta($this, cuenta('4010102'))->codigo_cuenta)->toBe('4010102011')
        ->and(crearSubcuenta($this, cuenta('4010102'), 'OTRA')->codigo_cuenta)->toBe('4010102012');
});

test('al eliminar una cuenta su código se reutiliza, pero el de una desactivada no', function () {
    $padre = cuenta('1010101002');
    $primera = crearSubcuenta($this, $padre, 'PRIMERA');
    $segunda = crearSubcuenta($this, $padre, 'SEGUNDA');
    $tercera = crearSubcuenta($this, $padre, 'TERCERA');
    expect($segunda->codigo_cuenta)->toBe('1010101002002');

    // Desactivada: conserva su código
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', $segunda));
    expect(crearSubcuenta($this, $padre, 'CUARTA')->codigo_cuenta)->toBe('1010101002004');

    // Eliminada (sin subcuentas ni movimientos): su código queda libre para la siguiente
    $this->actingAs($this->admin)->delete(route('plan_cuentas.destroy', $segunda))->assertSessionHasNoErrors();
    expect(Cuenta::find($segunda->id))->toBeNull()
        ->and(crearSubcuenta($this, $padre, 'QUINTA')->codigo_cuenta)->toBe('1010101002002')
        ->and($primera->fresh()->codigo_cuenta)->toBe('1010101002001')
        ->and($tercera->fresh()->codigo_cuenta)->toBe('1010101002003');
});

test('la ficha de una cuenta muestra sus datos y subcuentas, también si está inactiva o es de nivel 1', function () {
    $caja = cuenta('1010101');
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', cuenta('1010101002')));

    $this->actingAs($this->admin)->get(route('plan_cuentas.show', $caja))
        ->assertInertia(fn (Assert $page) => $page
            ->component('cuentas/Show')
            ->where('cuenta.codigo_cuenta', '1010101')
            ->where('padre.codigo_cuenta', '10101')
            ->where('subcuentas.0.codigo_cuenta', '1010101001')
            ->where('subcuentas.1.estado', false)
            ->has('subcuentas', $caja->hijas()->count()));

    $this->actingAs($this->admin)->get(route('plan_cuentas.show', cuenta('1010101002')))
        ->assertInertia(fn (Assert $page) => $page->component('cuentas/Show')->where('cuenta.estado', false));

    $this->actingAs($this->admin)->get(route('plan_cuentas.show', cuenta('1')))
        ->assertInertia(fn (Assert $page) => $page->where('padre', null)->where('cuenta.nombre_cuenta', 'ACTIVO'));

    // Basta con poder ver el plan de cuentas
    $lector = Usuario::factory()->create()->givePermissionTo('plan_cuentas.ver');
    $this->actingAs($lector)->get(route('plan_cuentas.show', $caja))->assertOk();
    $this->actingAs(Usuario::factory()->create())->get(route('plan_cuentas.show', $caja))->assertForbidden();
});

test('no se pueden crear cuentas por debajo del nivel 7', function () {
    $nivel7 = crearSubcuenta($this, crearSubcuenta($this, cuenta('1010101001')));
    expect($nivel7->nivel)->toBe(7);

    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $nivel7->id, 'nombre_cuenta' => 'NIVEL 8'])
        ->assertSessionHasErrors('cuenta_padre_id');

    $this->actingAs($this->admin)
        ->get(route('plan_cuentas.create', ['padre' => $nivel7->id]))
        ->assertRedirect(route('plan_cuentas.index'));
});

test('no se crean subcuentas en una cuenta desactivada', function () {
    $padre = cuenta('1010102');
    $padre->update(['estado' => false]);

    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $padre->id, 'nombre_cuenta' => 'X'])
        ->assertSessionHasErrors('cuenta_padre_id');
});

test('las cuentas de nivel 1 no se editan, desactivan ni eliminan', function () {
    $activo = cuenta('1');

    $this->actingAs($this->admin)->get(route('plan_cuentas.edit', $activo))->assertRedirect(route('plan_cuentas.index'));
    $this->actingAs($this->admin)->put(route('plan_cuentas.update', $activo), ['nombre_cuenta' => 'CAMBIO']);
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', $activo));
    $this->actingAs($this->admin)->delete(route('plan_cuentas.destroy', $activo));

    $activo->refresh();
    expect($activo->nombre_cuenta)->toBe('ACTIVO')
        ->and($activo->estado)->toBeTrue();
});

test('editar solo cambia el nombre y la descripción', function () {
    $caja = cuenta('1010101001');

    $this->actingAs($this->admin)
        ->put(route('plan_cuentas.update', $caja), [
            'nombre_cuenta' => 'CAJA M/N',
            'descripcion_uso' => 'Efectivo en bolivianos',
            'codigo_cuenta' => '999',
            'nivel' => 2,
            'cuenta_padre_id' => cuenta('2')->id,
        ])
        ->assertRedirect(route('plan_cuentas.index'));

    $caja->refresh();
    expect($caja->nombre_cuenta)->toBe('CAJA M/N')
        ->and($caja->descripcion_uso)->toBe('Efectivo en bolivianos')
        ->and($caja->codigo_cuenta)->toBe('1010101001')
        ->and($caja->nivel)->toBe(5)
        ->and($caja->padre->codigo_cuenta)->toBe('1010101');
});

test('el nombre admite hasta 100 caracteres y la descripción hasta 250', function () {
    $padre = cuenta('1010101002');
    $datos = fn (int $nombre, int $descripcion) => [
        'cuenta_padre_id' => $padre->id,
        'nombre_cuenta' => str_repeat('A', $nombre),
        'descripcion_uso' => str_repeat('b', $descripcion),
    ];

    $this->actingAs($this->admin)->post(route('plan_cuentas.store'), $datos(101, 251))
        ->assertSessionHasErrors(['nombre_cuenta', 'descripcion_uso']);
    $this->actingAs($this->admin)->post(route('plan_cuentas.store'), $datos(100, 250))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->put(route('plan_cuentas.update', cuenta('1010101001')), [
        'nombre_cuenta' => str_repeat('A', 101), 'descripcion_uso' => str_repeat('b', 251),
    ])->assertSessionHasErrors(['nombre_cuenta', 'descripcion_uso']);
});

test('el nombre y la descripción solo aceptan los caracteres permitidos', function () {
    $padre = cuenta('1010101002');
    $caja = cuenta('1010101001');

    foreach (['CAJA @ CHICA', 'CAJA #2'] as $nombre) {
        $this->actingAs($this->admin)
            ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $padre->id, 'nombre_cuenta' => $nombre])
            ->assertSessionHasErrors('nombre_cuenta');
    }

    foreach (['<script>alert(1)</script>', '=SUMA(A1)', 'correo@empresa.com'] as $descripcion) {
        $this->actingAs($this->admin)
            ->put(route('plan_cuentas.update', $caja), ['nombre_cuenta' => 'CAJA', 'descripcion_uso' => $descripcion])
            ->assertSessionHasErrors('descripcion_uso');
    }

    $valida = 'Pagos de alquiler: oficina central (50%), ¿anual? ¡Revisar! "Contrato" 1/2 & más; otros.';
    $this->actingAs($this->admin)
        ->put(route('plan_cuentas.update', $caja), ['nombre_cuenta' => 'CAJA (M/N), "CENTRAL" & OTROS.', 'descripcion_uso' => $valida])
        ->assertSessionHasNoErrors();

    expect($caja->refresh()->descripcion_uso)->toBe($valida);
});

test('eliminar la única subcuenta devuelve el movimiento al padre', function () {
    $padre = cuenta('1010101002');
    $hija = crearSubcuenta($this, $padre);

    $this->actingAs($this->admin)->delete(route('plan_cuentas.destroy', $hija));

    expect(Cuenta::find($hija->id))->toBeNull()
        ->and($padre->fresh()->acepta_movimiento)->toBeTrue();
});

test('no se elimina una cuenta con subcuentas', function () {
    $this->actingAs($this->admin)->delete(route('plan_cuentas.destroy', cuenta('1010101')));

    expect(Cuenta::where('codigo_cuenta', '1010101')->exists())->toBeTrue();

    $this->actingAs($this->admin)
        ->get(route('plan_cuentas.index'))
        ->assertInertia(fn (Assert $page) => $page->hasFlash('error', 'No se puede eliminar: la cuenta tiene subcuentas.'));
});

test('desactivar alcanza a todas las subcuentas y no se activa una hija con el padre inactivo', function () {
    $grupo = cuenta('10101');

    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', $grupo));

    expect(Cuenta::where('codigo_cuenta', 'like', '10101%')->where('estado', true)->exists())->toBeFalse()
        ->and(cuenta('10102')->estado)->toBeTrue();

    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', cuenta('1010101')));
    expect(cuenta('1010101')->estado)->toBeFalse();

    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', $grupo));
    expect(Cuenta::where('codigo_cuenta', 'like', '10101%')->where('estado', false)->exists())->toBeFalse();
});

test('el contador no puede eliminar cuentas', function () {
    $contador = Usuario::factory()->create()->assignRole(Usuario::ROL_CONTADOR);

    $this->actingAs($contador)->delete(route('plan_cuentas.destroy', cuenta('1010101003')))->assertForbidden();
});

test('el plan de cuentas se exporta en CSV con todas las cuentas', function () {
    $respuesta = $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', 'csv'));

    $respuesta->assertOk()->assertDownload('plan-de-cuentas-'.now()->format('Y-m-d').'.csv');
    $lineas = array_filter(explode("\n", $respuesta->streamedContent()));

    expect(count($lineas))->toBe(460) // encabezado + 459 cuentas
        ->and($lineas[0])->toStartWith("\xEF\xBB\xBFCódigo;\"Nombre de la cuenta\";Nivel;Tipo")
        ->and($lineas[1])->toBe('1;ACTIVO;1;ACTIVO;;;No;Activa;');
});

test('el plan de cuentas se exporta en Excel', function () {
    $respuesta = $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', 'xlsx'));

    $respuesta->assertOk()->assertDownload('plan-de-cuentas-'.now()->format('Y-m-d').'.xlsx');
    expect(substr($respuesta->streamedContent(), 0, 2))->toBe('PK'); // un .xlsx es un archivo zip
});

test('el plan de cuentas se exporta en PDF', function () {
    $respuesta = $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', 'pdf'));

    $respuesta->assertOk()->assertDownload('plan-de-cuentas-'.now()->format('Y-m-d').'.pdf');
    expect(substr($respuesta->getContent(), 0, 4))->toBe('%PDF');
});

// Códigos de las cuentas de un CSV exportado (sin la fila de encabezados)
function codigosCsv(string $csv): array
{
    $lineas = array_values(array_filter(explode("\n", $csv)));

    return array_map(fn (string $linea) => explode(';', $linea)[0], array_slice($lineas, 1));
}

test('se exportan solo las cuentas activas', function () {
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', cuenta('1010101002')));
    $activas = Cuenta::where('estado', true)->count();

    $respuesta = $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', ['formato' => 'csv', 'alcance' => 'activas']));

    $respuesta->assertOk()->assertDownload('plan-de-cuentas-activas-'.now()->format('Y-m-d').'.csv');
    expect(codigosCsv($respuesta->streamedContent()))->toHaveCount($activas)->not->toContain('1010101002');
});

test('las cuentas desactivadas se exportan con sus cuentas padre para ver la jerarquía', function () {
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', cuenta('1010101002')));
    $inactivas = Cuenta::where('estado', false)->pluck('codigo_cuenta')->all();

    $respuesta = $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', ['formato' => 'csv', 'alcance' => 'inactivas']));
    $respuesta->assertOk()->assertDownload('plan-de-cuentas-desactivadas-'.now()->format('Y-m-d').'.csv');

    // Las inactivas (la cuenta y sus subcuentas) más la cadena de padres 1 > 101 > 10101 > 1010101, en orden de código
    expect(codigosCsv($respuesta->streamedContent()))->toBe(['1', '101', '10101', '1010101', ...$inactivas]);

    foreach (['xlsx', 'pdf'] as $formato) {
        $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', ['formato' => $formato, 'alcance' => 'inactivas']))->assertOk();
    }
});

test('todas las cuentas se exportan y un alcance desconocido no existe', function () {
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', cuenta('1010101002')));

    $csv = $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', ['formato' => 'csv', 'alcance' => 'todas']))->streamedContent();
    expect(codigosCsv($csv))->toHaveCount(459);

    $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', ['formato' => 'csv', 'alcance' => 'borradas']))->assertNotFound();
});

test('sin el permiso de exportar no se descarga el plan de cuentas', function () {
    $usuario = Usuario::factory()->create()->givePermissionTo('plan_cuentas.ver');

    $this->actingAs($usuario)->get(route('plan_cuentas.exportar', 'csv'))->assertForbidden();
    $this->actingAs($this->admin)->get('/plan-cuentas/exportar/doc')->assertNotFound();
});

test('el nombre de la cuenta se guarda en mayúsculas y sin espacios sobrantes', function () {
    $nueva = crearSubcuenta($this, cuenta('1010101'), '  caja   chica oficina ');

    expect($nueva->nombre_cuenta)->toBe('CAJA CHICA OFICINA');
});

test('no se repite el nombre entre cuentas hermanas ni se aceptan símbolos raros', function () {
    $caja = cuenta('1010101001');

    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $caja->cuenta_padre_id, 'nombre_cuenta' => strtolower($caja->nombre_cuenta)])
        ->assertSessionHasErrors('nombre_cuenta');

    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $caja->cuenta_padre_id, 'nombre_cuenta' => 'CUENTA <script>'])
        ->assertSessionHasErrors('nombre_cuenta');

    // El mismo nombre sí se permite bajo otro padre
    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => cuenta('2')->id, 'nombre_cuenta' => $caja->nombre_cuenta])
        ->assertSessionHasNoErrors();
});

test('la exportación no convierte en fórmula un texto que empieza con =', function () {
    cuenta('101')->update(['descripcion_uso' => '=HYPERLINK("http://ejemplo.com","clic")']);

    $csv = $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', 'csv'))->streamedContent();
    expect($csv)->toContain(";\"'=HYPERLINK(")->not->toContain(';"=HYPERLINK(');

    // En Excel la celda queda como texto, no como fórmula
    $archivo = tempnam(sys_get_temp_dir(), 'plan').'.xlsx';
    file_put_contents($archivo, $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', 'xlsx'))->streamedContent());
    $hoja = IOFactory::load($archivo)->getActiveSheet();
    $fila = collect(range(6, $hoja->getHighestRow()))->first(fn ($f) => $hoja->getCell("A{$f}")->getValue() === '101');
    unlink($archivo);

    expect($hoja->getCell("I{$fila}")->getDataType())->toBe('s')
        ->and($hoja->getCell("I{$fila}")->getValue())->toStartWith('=HYPERLINK(');
});
