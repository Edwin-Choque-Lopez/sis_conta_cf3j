<?php

// Plan de cuentas: carga del plan 2026, jerarquía de 6 niveles (el 6 en bloques de 100 del nivel 5), nivel 1 fijo y reglas de movimiento

use App\Models\Cuenta;
use App\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PlanCuentasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->admin = Usuario::where('email', 'admin@campoferial3dejulio.com')->first();
});

function cuenta(string $cf3j_codigo): Cuenta
{
    return Cuenta::where('codigo_cuenta', $cf3j_codigo)->firstOrFail();
}

// Crea una subcuenta como administrador y devuelve la cuenta creada
function crearSubcuenta($cf3j_prueba, Cuenta $cf3j_cuentaPadre, string $cf3j_nombre = 'NUEVA'): Cuenta
{
    $cf3j_prueba->actingAs($cf3j_prueba->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $cf3j_cuentaPadre->id, 'nombre_cuenta' => $cf3j_nombre,
            'flujo_efectivo' => $cf3j_cuentaPadre->nivel === 1 ? 'FINANCIACION' : ''])
        ->assertSessionHasNoErrors();

    return Cuenta::where('cuenta_padre_id', $cf3j_cuentaPadre->id)->latest('id')->first();
}

// Crea en 1010101 una cuenta de nivel 5 con correlativo redondo (padre de bloque) y la devuelve
function crearPadreBloque($cf3j_prueba, string $cf3j_correlativo = '100'): Cuenta
{
    $cf3j_prueba->actingAs($cf3j_prueba->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => cuenta('1010101')->id, 'nombre_cuenta' => "BLOQUE {$cf3j_correlativo}", 'correlativo' => $cf3j_correlativo])
        ->assertSessionHasNoErrors();

    return cuenta('1010101'.$cf3j_correlativo);
}

test('el seeder carga el plan 2026 con los separadores como agrupadores', function () {
    expect(Cuenta::count())->toBe(459)
        ->and(Cuenta::where('nivel', 1)->pluck('nombre_cuenta')->all())
        ->toBe(['ACTIVO', 'PASIVO', 'PATRIMONIO', 'INGRESOS', 'EGRESOS']);

    $cf3j_separador = cuenta('4010102100');
    expect($cf3j_separador->nombre_cuenta)->toBe('INGRESO EXPOTECO')
        ->and($cf3j_separador->nivel)->toBe(5)
        ->and($cf3j_separador->acepta_movimiento)->toBeFalse();

    $cf3j_cuentaHija = cuenta('4010102101');
    expect($cf3j_cuentaHija->nivel)->toBe(6)
        ->and($cf3j_cuentaHija->cuenta_padre_id)->toBe($cf3j_separador->id)
        ->and($cf3j_cuentaHija->acepta_movimiento)->toBeTrue();

    expect(cuenta('2010301100')->hijas()->count())->toBe(4)
        ->and(Cuenta::where('nombre_cuenta', 'like', 'XX%')->exists())->toBeFalse()
        ->and(Cuenta::where('nivel', 1)->where('acepta_movimiento', true)->exists())->toBeFalse()
        ->and(cuenta('1010101001')->acepta_movimiento)->toBeTrue()
        ->and(cuenta('1010101')->acepta_movimiento)->toBeFalse();
});

test('el CSV inicial cumple la regla de 6 niveles y bloques', function () {
    expect(Cuenta::max('nivel'))->toBe(6)
        ->and(Cuenta::where('nivel', '>=', 5)->get()->every(fn (Cuenta $cf3j_cuenta) => strlen($cf3j_cuenta->codigo_cuenta) === 10))->toBeTrue();

    // Cada nivel 6 está en el bloque de su padre (100 → 101 a 199) y comparte su cuenta de nivel 4
    Cuenta::where('nivel', 6)->with('padre')->get()->each(function (Cuenta $cf3j_cuenta) {
        $cf3j_base = (int) $cf3j_cuenta->padre->correlativo();
        expect($cf3j_cuenta->padre->esPadreDeBloque())->toBeTrue()
            ->and(substr($cf3j_cuenta->codigo_cuenta, 0, 7))->toBe(substr($cf3j_cuenta->padre->codigo_cuenta, 0, 7))
            ->and((int) $cf3j_cuenta->correlativo())->toBeGreaterThan($cf3j_base)->toBeLessThan($cf3j_base + 100);
    });

    // Las cuentas de nivel 5 sin subcuentas usan 001 a 099
    expect(Cuenta::where('nivel', 5)->whereDoesntHave('hijas')->get()
        ->every(fn (Cuenta $cf3j_cuenta) => (int) $cf3j_cuenta->correlativo() <= Cuenta::MAX_CORRELATIVO_HOJA))->toBeTrue()
        ->and(Cuenta::where('nivel', 5)->has('hijas')->count())->toBe(13);
});

test('sin el permiso plan_cuentas.ver no se accede al plan de cuentas', function () {
    $this->actingAs(Usuario::factory()->create())->get(route('plan_cuentas.index'))->assertForbidden();
});

test('el listado envía el plan completo con el conteo de subcuentas', function () {
    $this->actingAs($this->admin)
        ->get(route('plan_cuentas.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->component('cuentas/Index')
            ->has('cuentas', 459)
            ->where('nivelMaximo', 6)
            ->where('cuentas.0.codigo_cuenta', '1')
            ->where('cuentas.0.hijas_count', 2));
});

test('el formulario de creación muestra el código que se asignará', function () {
    $this->actingAs($this->admin)
        ->get(route('plan_cuentas.create', ['padre' => cuenta('1010101')->id]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->component('cuentas/Create')
            ->where('correlativoSugerido', '004')
            ->where('digitos', 3)
            ->where('ocupados.0.correlativo', '001')
            ->where('nivel', 5));
});

test('el correlativo sugerido se puede cambiar por otro libre con los dígitos exactos', function () {
    $cf3j_cuentaPadre = cuenta('1010101');
    $cf3j_datosPeticion = fn (string $cf3j_correlativo) => ['cuenta_padre_id' => $cf3j_cuentaPadre->id, 'nombre_cuenta' => 'CAJA AUXILIAR', 'correlativo' => $cf3j_correlativo];

    // Dígitos exactos del nivel (3 en el nivel 5) y distinto de cero
    foreach (['7', '0007', '0a7', '000'] as $cf3j_invalido) {
        $this->actingAs($this->admin)->post(route('plan_cuentas.store'), $cf3j_datosPeticion($cf3j_invalido))->assertSessionHasErrors('correlativo');
    }

    // Nivel 5: fuera de 001–099 solo valen los redondos (100 … 900)
    $this->actingAs($this->admin)->post(route('plan_cuentas.store'), $cf3j_datosPeticion('150'))
        ->assertSessionHasErrors(['correlativo' => 'En el nivel 5 el correlativo va de 001 a 099 (cuenta de movimiento) o es 100, 200 … 900 (cuenta que tendrá subcuentas).']);

    $this->actingAs($this->admin)->post(route('plan_cuentas.store'), $cf3j_datosPeticion('007'))->assertSessionHasNoErrors();
    expect(Cuenta::where('codigo_cuenta', '1010101007')->value('nombre_cuenta'))->toBe('CAJA AUXILIAR');

    // Vacío: se usa el sugerido (el primer hueco libre)
    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $cf3j_cuentaPadre->id, 'nombre_cuenta' => 'OTRA CAJA', 'correlativo' => ''])
        ->assertSessionHasNoErrors();
    expect(Cuenta::where('codigo_cuenta', '1010101004')->value('nombre_cuenta'))->toBe('OTRA CAJA');
});

test('no se acepta un código en uso ni el de una cuenta desactivada', function () {
    $cf3j_cuentaPadre = cuenta('1010101');
    $cf3j_activa = cuenta('1010101001');
    $cf3j_inactiva = cuenta('1010101002');
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', $cf3j_inactiva));

    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $cf3j_cuentaPadre->id, 'nombre_cuenta' => 'NUEVA', 'correlativo' => '001'])
        ->assertSessionHasErrors(['correlativo' => "El código 1010101001 ya lo usa la cuenta {$cf3j_activa->nombre_cuenta}."]);

    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $cf3j_cuentaPadre->id, 'nombre_cuenta' => 'NUEVA', 'correlativo' => '002'])
        ->assertSessionHasErrors(['correlativo' => "El código 1010101002 pertenece a la cuenta desactivada {$cf3j_inactiva->nombre_cuenta}; puede reactivarla en lugar de crear otra."]);

    expect(Cuenta::where('nombre_cuenta', 'NUEVA')->exists())->toBeFalse();
});

test('al editar se cambia el código solo en cuentas sin subcuentas ni movimientos', function () {
    $cf3j_hoja = cuenta('1010101003');

    $this->actingAs($this->admin)->get(route('plan_cuentas.edit', $cf3j_hoja))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->where('puedeCambiarCodigo', true)
            ->where('cuenta.correlativo', '003')
            ->missing('ocupados.2'));

    // Repetir el de una hermana no se permite; uno libre sí, y conservar el propio tampoco da error
    $this->actingAs($this->admin)
        ->put(route('plan_cuentas.update', $cf3j_hoja), ['nombre_cuenta' => $cf3j_hoja->nombre_cuenta, 'correlativo' => '001'])
        ->assertSessionHasErrors('correlativo');
    $this->actingAs($this->admin)
        ->put(route('plan_cuentas.update', $cf3j_hoja), ['nombre_cuenta' => $cf3j_hoja->nombre_cuenta, 'correlativo' => '003'])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->admin)
        ->put(route('plan_cuentas.update', $cf3j_hoja), ['nombre_cuenta' => $cf3j_hoja->nombre_cuenta, 'correlativo' => '009'])
        ->assertSessionHasNoErrors();
    expect($cf3j_hoja->fresh()->codigo_cuenta)->toBe('1010101009');

    // Una cuenta con subcuentas conserva su código
    $cf3j_agrupadora = cuenta('1010101');
    $this->actingAs($this->admin)->get(route('plan_cuentas.edit', $cf3j_agrupadora))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('puedeCambiarCodigo', false));
    $this->actingAs($this->admin)
        ->put(route('plan_cuentas.update', $cf3j_agrupadora), ['nombre_cuenta' => $cf3j_agrupadora->nombre_cuenta, 'correlativo' => '09'])
        ->assertSessionHasErrors(['correlativo' => 'El código solo se puede cambiar en una cuenta sin subcuentas ni movimientos.']);
    expect($cf3j_agrupadora->fresh()->codigo_cuenta)->toBe('1010101');
});

test('una subcuenta de nivel 6 toma el bloque del padre sin alargar el código', function () {
    $cf3j_cuentaPadre = crearPadreBloque($this); // 1010101100, todavía sin subcuentas
    expect($cf3j_cuentaPadre->acepta_movimiento)->toBeFalse();

    $cf3j_cuentaNueva = crearSubcuenta($this, $cf3j_cuentaPadre, 'CAJA SUCURSAL');

    expect($cf3j_cuentaNueva->codigo_cuenta)->toBe('1010101101')
        ->and($cf3j_cuentaNueva->nivel)->toBe(6)
        ->and($cf3j_cuentaNueva->acepta_movimiento)->toBeTrue()
        ->and($cf3j_cuentaPadre->fresh()->acepta_movimiento)->toBeFalse();

    expect(crearSubcuenta($this, $cf3j_cuentaPadre)->codigo_cuenta)->toBe('1010101102');

    // El formulario sugiere el siguiente del bloque con la cuenta de nivel 4 como parte fija
    $this->actingAs($this->admin)->get(route('plan_cuentas.create', ['padre' => $cf3j_cuentaPadre->id]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->where('prefijo', '1010101')
            ->where('correlativoSugerido', '103')
            ->where('permitidos.0', '101')
            ->has('permitidos', 99)
            ->where('ocupados', fn ($cf3j_ocupados) => collect($cf3j_ocupados)->pluck('correlativo')->contains('101')));
});

test('el correlativo de nivel 6 debe estar dentro del bloque del padre', function () {
    $cf3j_cuentaPadre = crearPadreBloque($this, '200');
    $cf3j_datosPeticion = fn (string $cf3j_correlativo) => ['cuenta_padre_id' => $cf3j_cuentaPadre->id, 'nombre_cuenta' => 'HIJA', 'correlativo' => $cf3j_correlativo];
    $cf3j_mensaje = 'El correlativo debe ir de 201 a 299 (bloque de la cuenta 1010101200).';

    foreach (['200', '300', '101', '001'] as $cf3j_fuera) {
        $this->actingAs($this->admin)->post(route('plan_cuentas.store'), $cf3j_datosPeticion($cf3j_fuera))
            ->assertSessionHasErrors(['correlativo' => $cf3j_mensaje]);
    }

    $this->actingAs($this->admin)->post(route('plan_cuentas.store'), $cf3j_datosPeticion('250'))->assertSessionHasNoErrors();
    expect(cuenta('1010101250')->nivel)->toBe(6);

    // Repetido dentro del bloque
    $this->actingAs($this->admin)->post(route('plan_cuentas.store'), [...$cf3j_datosPeticion('250'), 'nombre_cuenta' => 'OTRA'])
        ->assertSessionHasErrors('correlativo');
});

test('solo las cuentas de nivel 5 redondas (100 … 900) tienen subcuentas', function () {
    $cf3j_hoja = cuenta('1010101001');

    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $cf3j_hoja->id, 'nombre_cuenta' => 'NO VALE'])
        ->assertSessionHasErrors(['cuenta_padre_id' => 'En el nivel 5 solo las cuentas 100, 200 … 900 pueden tener subcuentas.']);

    $this->actingAs($this->admin)->get(route('plan_cuentas.create', ['padre' => $cf3j_hoja->id]))
        ->assertRedirect(route('plan_cuentas.index'));

    $cf3j_bloque = crearPadreBloque($this, '300');
    $this->actingAs($this->admin)->get(route('plan_cuentas.index'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('cuentas', function ($cf3j_cuentas) use ($cf3j_hoja, $cf3j_bloque) {
            $cf3j_porId = collect($cf3j_cuentas)->keyBy('id');

            return $cf3j_porId[$cf3j_hoja->id]['puede_tener_hijas'] === false
                && $cf3j_porId[$cf3j_bloque->id]['puede_tener_hijas'] === true
                && $cf3j_porId[cuenta('4010102101')->id]['puede_tener_hijas'] === false;
        }));
});

test('un código de nivel 6 nunca repite el de un nivel 5 y la sugerencia del nivel 5 no sale de 001–099', function () {
    $cf3j_cuentaPadre = crearPadreBloque($this);
    crearSubcuenta($this, $cf3j_cuentaPadre, 'HIJA');

    // 1010101101 ya es del nivel 6: el nivel 5 no puede tomarlo (además no es válido para el nivel 5)
    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => cuenta('1010101')->id, 'nombre_cuenta' => 'CHOQUE', 'correlativo' => '101'])
        ->assertSessionHasErrors('correlativo');

    expect(crearSubcuenta($this, cuenta('1010101'), 'SIGUIENTE')->codigo_cuenta)->toBe('1010101004')
        ->and(Cuenta::query()->selectRaw('codigo_cuenta, count(*) as total')->groupBy('codigo_cuenta')->having('total', '>', 1)->exists())->toBeFalse();
});

test('al llenar 001–099 no se sugiere un padre de bloque: solo se crea si el usuario lo escribe', function () {
    $cf3j_cuentaNivel4 = cuenta('1010101');
    $cf3j_usados = Cuenta::where('cuenta_padre_id', $cf3j_cuentaNivel4->id)->pluck('codigo_cuenta');
    Cuenta::insert(collect(range(1, 99))
        ->map(fn ($cf3j_numero) => '1010101'.str_pad($cf3j_numero, 3, '0', STR_PAD_LEFT))
        ->diff($cf3j_usados)
        ->map(fn ($cf3j_codigo) => ['codigo_cuenta' => $cf3j_codigo, 'nombre_cuenta' => "RELLENO {$cf3j_codigo}", 'nivel' => 5,
            'cuenta_padre_id' => $cf3j_cuentaNivel4->id, 'acepta_movimiento' => true, 'estado' => true])
        ->values()->all());

    $cf3j_aviso = 'Se agotaron los correlativos 001 a 099. Escriba 100, 200 … 900 si quiere crear una cuenta agrupadora con subcuentas.';
    expect($cf3j_cuentaNivel4->siguienteCodigoHijo())->toBeNull();

    // El formulario se abre sin sugerencia y guardar sin correlativo no crea nada
    $this->actingAs($this->admin)->get(route('plan_cuentas.create', ['padre' => $cf3j_cuentaNivel4->id]))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('correlativoSugerido', '')->where('avisoSinSugerencia', $cf3j_aviso));
    $this->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $cf3j_cuentaNivel4->id, 'nombre_cuenta' => 'CAJA CIEN'])
        ->assertSessionHasErrors(['correlativo' => $cf3j_aviso]);
    expect(Cuenta::where('codigo_cuenta', '1010101100')->exists())->toBeFalse()
        ->and(crearPadreBloque($this)->acepta_movimiento)->toBeFalse();
});

test('sin códigos libres en el bloque no se abre el formulario de nivel 6', function () {
    $cf3j_cuentaPadre = crearPadreBloque($this, '900');
    Cuenta::insert(collect(range(901, 999))
        ->map(fn ($cf3j_numero) => ['codigo_cuenta' => "1010101{$cf3j_numero}", 'nombre_cuenta' => "RELLENO {$cf3j_numero}", 'nivel' => 6,
            'cuenta_padre_id' => $cf3j_cuentaPadre->id, 'acepta_movimiento' => true, 'estado' => true])
        ->all());

    $this->actingAs($this->admin)->get(route('plan_cuentas.create', ['padre' => $cf3j_cuentaPadre->id]))
        ->assertRedirect(route('plan_cuentas.index'))
        ->assertSessionHas('inertia.flash_data.error', 'Se agotaron los códigos disponibles para subcuentas de esta cuenta.');
});

test('una cuenta de nivel 2 se crea bajo una de nivel 1', function () {
    $cf3j_cuentaNueva = crearSubcuenta($this, cuenta('3'), 'OTRO PATRIMONIO');

    expect($cf3j_cuentaNueva->codigo_cuenta)->toBe('302')
        ->and($cf3j_cuentaNueva->nivel)->toBe(2);
});

test('el correlativo usa el primer hueco libre, también los del plan inicial', function () {
    // Las hijas de nivel 5 de 5010102 empiezan en 002 (el 001 quedó libre al pasar su agrupador a 100)
    expect(crearSubcuenta($this, cuenta('5010102'))->codigo_cuenta)->toBe('5010102001')
        ->and(crearSubcuenta($this, cuenta('4010102'), 'OTRA')->codigo_cuenta)->toBe('4010102010');
});

test('al eliminar una cuenta su código se reutiliza, pero el de una desactivada no', function () {
    $cf3j_cuentaPadre = crearPadreBloque($this, '200');
    $cf3j_primera = crearSubcuenta($this, $cf3j_cuentaPadre, 'PRIMERA');
    $cf3j_segunda = crearSubcuenta($this, $cf3j_cuentaPadre, 'SEGUNDA');
    $cf3j_tercera = crearSubcuenta($this, $cf3j_cuentaPadre, 'TERCERA');
    expect($cf3j_segunda->codigo_cuenta)->toBe('1010101202');

    // Desactivada: conserva su código
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', $cf3j_segunda));
    expect(crearSubcuenta($this, $cf3j_cuentaPadre, 'CUARTA')->codigo_cuenta)->toBe('1010101204');

    // Eliminada (sin subcuentas ni movimientos): su código queda libre para la siguiente
    $this->actingAs($this->admin)->delete(route('plan_cuentas.destroy', $cf3j_segunda))->assertSessionHasNoErrors();
    expect(Cuenta::find($cf3j_segunda->id))->toBeNull()
        ->and(crearSubcuenta($this, $cf3j_cuentaPadre, 'QUINTA')->codigo_cuenta)->toBe('1010101202')
        ->and($cf3j_primera->fresh()->codigo_cuenta)->toBe('1010101201')
        ->and($cf3j_tercera->fresh()->codigo_cuenta)->toBe('1010101203');
});

test('la ficha de una cuenta muestra sus datos y subcuentas, también si está inactiva o es de nivel 1', function () {
    $cf3j_cuentaCaja = cuenta('1010101');
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', cuenta('1010101002')));

    $this->actingAs($this->admin)->get(route('plan_cuentas.show', $cf3j_cuentaCaja))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina
            ->component('cuentas/Show')
            ->where('cuenta.codigo_cuenta', '1010101')
            ->where('padre.codigo_cuenta', '10101')
            ->where('subcuentas.0.codigo_cuenta', '1010101001')
            ->where('subcuentas.1.estado', false)
            ->has('subcuentas', $cf3j_cuentaCaja->hijas()->count()));

    $this->actingAs($this->admin)->get(route('plan_cuentas.show', cuenta('1010101002')))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->component('cuentas/Show')->where('cuenta.estado', false));

    $this->actingAs($this->admin)->get(route('plan_cuentas.show', cuenta('1')))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('padre', null)->where('cuenta.nombre_cuenta', 'ACTIVO'));

    // Basta con poder ver el plan de cuentas
    $cf3j_lector = Usuario::factory()->create()->givePermissionTo('plan_cuentas.ver');
    $this->actingAs($cf3j_lector)->get(route('plan_cuentas.show', $cf3j_cuentaCaja))->assertOk();
    $this->actingAs(Usuario::factory()->create())->get(route('plan_cuentas.show', $cf3j_cuentaCaja))->assertForbidden();
});

test('no se pueden crear cuentas por debajo del nivel 6', function () {
    $cf3j_nivel6 = crearSubcuenta($this, crearPadreBloque($this));
    expect($cf3j_nivel6->nivel)->toBe(6);

    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $cf3j_nivel6->id, 'nombre_cuenta' => 'NIVEL 7'])
        ->assertSessionHasErrors('cuenta_padre_id');

    $this->actingAs($this->admin)
        ->get(route('plan_cuentas.create', ['padre' => $cf3j_nivel6->id]))
        ->assertRedirect(route('plan_cuentas.index'));
});

test('no se crean subcuentas en una cuenta desactivada', function () {
    $cf3j_cuentaPadre = cuenta('1010102');
    $cf3j_cuentaPadre->update(['estado' => false]);

    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $cf3j_cuentaPadre->id, 'nombre_cuenta' => 'X'])
        ->assertSessionHasErrors('cuenta_padre_id');
});

test('las cuentas de nivel 1 no se editan, desactivan ni eliminan', function () {
    $cf3j_cuentaActivo = cuenta('1');

    $this->actingAs($this->admin)->get(route('plan_cuentas.edit', $cf3j_cuentaActivo))->assertRedirect(route('plan_cuentas.index'));
    $this->actingAs($this->admin)->put(route('plan_cuentas.update', $cf3j_cuentaActivo), ['nombre_cuenta' => 'CAMBIO']);
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', $cf3j_cuentaActivo));
    $this->actingAs($this->admin)->delete(route('plan_cuentas.destroy', $cf3j_cuentaActivo));

    $cf3j_cuentaActivo->refresh();
    expect($cf3j_cuentaActivo->nombre_cuenta)->toBe('ACTIVO')
        ->and($cf3j_cuentaActivo->estado)->toBeTrue();
});

test('editar solo cambia el nombre y la descripción', function () {
    $cf3j_cuentaCaja = cuenta('1010101001');

    $this->actingAs($this->admin)
        ->put(route('plan_cuentas.update', $cf3j_cuentaCaja), [
            'nombre_cuenta' => 'CAJA M/N',
            'descripcion_uso' => 'Efectivo en bolivianos',
            'codigo_cuenta' => '999',
            'nivel' => 2,
            'cuenta_padre_id' => cuenta('2')->id,
        ])
        ->assertRedirect(route('plan_cuentas.index'));

    $cf3j_cuentaCaja->refresh();
    expect($cf3j_cuentaCaja->nombre_cuenta)->toBe('CAJA M/N')
        ->and($cf3j_cuentaCaja->descripcion_uso)->toBe('Efectivo en bolivianos')
        ->and($cf3j_cuentaCaja->codigo_cuenta)->toBe('1010101001')
        ->and($cf3j_cuentaCaja->nivel)->toBe(5)
        ->and($cf3j_cuentaCaja->padre->codigo_cuenta)->toBe('1010101');
});

test('el nombre admite hasta 100 caracteres y la descripción hasta 250', function () {
    $cf3j_cuentaPadre = cuenta('1010101');
    $cf3j_datosPeticion = fn (int $cf3j_nombre, int $cf3j_descripcion) => [
        'cuenta_padre_id' => $cf3j_cuentaPadre->id,
        'nombre_cuenta' => str_repeat('A', $cf3j_nombre),
        'descripcion_uso' => str_repeat('b', $cf3j_descripcion),
    ];

    $this->actingAs($this->admin)->post(route('plan_cuentas.store'), $cf3j_datosPeticion(101, 251))
        ->assertSessionHasErrors(['nombre_cuenta', 'descripcion_uso']);
    $this->actingAs($this->admin)->post(route('plan_cuentas.store'), $cf3j_datosPeticion(100, 250))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->admin)->put(route('plan_cuentas.update', cuenta('1010101001')), [
        'nombre_cuenta' => str_repeat('A', 101), 'descripcion_uso' => str_repeat('b', 251),
    ])->assertSessionHasErrors(['nombre_cuenta', 'descripcion_uso']);
});

test('el nombre y la descripción solo aceptan los caracteres permitidos', function () {
    $cf3j_cuentaPadre = cuenta('1010101002');
    $cf3j_cuentaCaja = cuenta('1010101001');

    foreach (['CAJA @ CHICA', 'CAJA #2'] as $cf3j_nombre) {
        $this->actingAs($this->admin)
            ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $cf3j_cuentaPadre->id, 'nombre_cuenta' => $cf3j_nombre])
            ->assertSessionHasErrors('nombre_cuenta');
    }

    // Tampoco signos de interrogación
    foreach (['<script>alert(1)</script>', '=SUMA(A1)', 'correo@empresa.com', '¿Pago anual?', 'Pago anual?'] as $cf3j_descripcion) {
        $this->actingAs($this->admin)
            ->put(route('plan_cuentas.update', $cf3j_cuentaCaja), ['nombre_cuenta' => 'CAJA', 'descripcion_uso' => $cf3j_descripcion])
            ->assertSessionHasErrors('descripcion_uso');
    }

    $cf3j_valida = 'Pagos de alquiler: oficina central (50%), anual. ¡Revisar! "Contrato" 1/2 & más; otros.';
    $this->actingAs($this->admin)
        ->put(route('plan_cuentas.update', $cf3j_cuentaCaja), ['nombre_cuenta' => 'CAJA (M/N), "CENTRAL" & OTROS.', 'descripcion_uso' => $cf3j_valida])
        ->assertSessionHasNoErrors();

    expect($cf3j_cuentaCaja->refresh()->descripcion_uso)->toBe($cf3j_valida);
});

test('eliminar la única subcuenta devuelve el movimiento al padre', function () {
    $cf3j_cuentaPadre = crearSubcuenta($this, cuenta('10101'), 'FONDOS');
    $cf3j_cuentaHija = crearSubcuenta($this, $cf3j_cuentaPadre);

    $this->actingAs($this->admin)->delete(route('plan_cuentas.destroy', $cf3j_cuentaHija));

    expect(Cuenta::find($cf3j_cuentaHija->id))->toBeNull()
        ->and($cf3j_cuentaPadre->fresh()->acepta_movimiento)->toBeTrue();
});

test('no se elimina una cuenta con subcuentas', function () {
    $this->actingAs($this->admin)->delete(route('plan_cuentas.destroy', cuenta('1010101')));

    expect(Cuenta::where('codigo_cuenta', '1010101')->exists())->toBeTrue();

    $this->actingAs($this->admin)
        ->get(route('plan_cuentas.index'))
        ->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->hasFlash('error', 'No se puede eliminar: la cuenta tiene subcuentas.'));
});

test('desactivar alcanza a todas las subcuentas y no se activa una hija con el padre inactivo', function () {
    $cf3j_cuentaGrupo = cuenta('10101');

    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', $cf3j_cuentaGrupo));

    expect(Cuenta::where('codigo_cuenta', 'like', '10101%')->where('estado', true)->exists())->toBeFalse()
        ->and(cuenta('10102')->estado)->toBeTrue();

    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', cuenta('1010101')));
    expect(cuenta('1010101')->estado)->toBeFalse();

    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', $cf3j_cuentaGrupo));
    expect(Cuenta::where('codigo_cuenta', 'like', '10101%')->where('estado', false)->exists())->toBeFalse();
});

test('al activar se puede activar solo la cuenta y dejar sus subcuentas desactivadas', function () {
    $cf3j_cuentaGrupo = cuenta('10101');
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', $cf3j_cuentaGrupo));

    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', $cf3j_cuentaGrupo), ['subcuentas' => false])
        ->assertSessionHas('inertia.flash_data.success', fn ($cf3j_mensaje) => str_contains($cf3j_mensaje, 'siguen desactivadas'));

    expect($cf3j_cuentaGrupo->refresh()->estado)->toBeTrue()
        ->and(Cuenta::where('codigo_cuenta', 'like', '10101_%')->where('estado', true)->exists())->toBeFalse();

    // Después se activa una subcuenta por separado
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', cuenta('1010102')), ['subcuentas' => false]);
    expect(cuenta('1010102')->estado)->toBeTrue()
        ->and(cuenta('1010101')->estado)->toBeFalse();
});

test('desactivar siempre alcanza a las subcuentas, aunque se pida lo contrario', function () {
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', cuenta('10101')), ['subcuentas' => false]);

    expect(Cuenta::where('codigo_cuenta', 'like', '10101%')->where('estado', true)->exists())->toBeFalse();
});

test('sin códigos libres no se abre el formulario de nueva subcuenta', function () {
    $cf3j_activo = cuenta('1');
    $cf3j_usados = Cuenta::where('cuenta_padre_id', $cf3j_activo->id)->pluck('codigo_cuenta');
    $cf3j_faltantes = collect(range(1, 99))
        ->map(fn ($cf3j_numero) => '1'.str_pad($cf3j_numero, 2, '0', STR_PAD_LEFT))
        ->diff($cf3j_usados)
        ->map(fn ($cf3j_codigo) => ['codigo_cuenta' => $cf3j_codigo, 'nombre_cuenta' => "RELLENO {$cf3j_codigo}", 'nivel' => 2,
            'cuenta_padre_id' => $cf3j_activo->id, 'acepta_movimiento' => true, 'estado' => true]);
    Cuenta::insert($cf3j_faltantes->values()->all());

    $this->actingAs($this->admin)->get(route('plan_cuentas.create', ['padre' => $cf3j_activo->id]))
        ->assertRedirect(route('plan_cuentas.index'))
        ->assertSessionHas('inertia.flash_data.error', 'Se agotaron los códigos disponibles para subcuentas de esta cuenta.');
});

test('el plan inicial no se vuelve a cargar si ya hay cuentas', function () {
    $cf3j_cuentaMovida = cuenta('1010101001');
    $cf3j_cuentaMovida->update(['codigo_cuenta' => '1010101900', 'nombre_cuenta' => 'CAJA CORREGIDA']);

    $this->seed(PlanCuentasSeeder::class);

    expect(Cuenta::count())->toBe(459)
        ->and(Cuenta::where('codigo_cuenta', '1010101001')->exists())->toBeFalse()
        ->and($cf3j_cuentaMovida->refresh()->nombre_cuenta)->toBe('CAJA CORREGIDA');
});

test('el contador no puede eliminar cuentas', function () {
    $cf3j_contador = Usuario::factory()->create()->assignRole(Usuario::ROL_CONTADOR);

    $this->actingAs($cf3j_contador)->delete(route('plan_cuentas.destroy', cuenta('1010101003')))->assertForbidden();
});

test('el plan de cuentas se exporta en CSV con todas las cuentas', function () {
    $cf3j_respuesta = $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', 'csv'));

    $cf3j_respuesta->assertOk()->assertDownload('plan-de-cuentas-'.now()->format('Y-m-d').'.csv');
    $cf3j_lineas = array_filter(explode("\n", $cf3j_respuesta->streamedContent()));

    expect(count($cf3j_lineas))->toBe(460) // encabezado + 459 cuentas
        ->and($cf3j_lineas[0])->toBe("\xEF\xBB\xBFCuenta;\"Nombre de la cuenta\";Nivel;Mayor;Tipo")
        ->and($cf3j_lineas[1])->toBe('1;ACTIVO;1;;ACTIVO')
        ->and($cf3j_lineas[2])->toBe('101;"ACTIVO CORRIENTE";2;1;ACTIVO')
        ->and($cf3j_respuesta->streamedContent())->not->toContain('Activa;')->not->toContain('Descripción');
});

test('el plan de cuentas se exporta en Excel', function () {
    $cf3j_respuesta = $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', 'xlsx'));

    $cf3j_respuesta->assertOk()->assertDownload('plan-de-cuentas-'.now()->format('Y-m-d').'.xlsx');
    expect(substr($cf3j_respuesta->streamedContent(), 0, 2))->toBe('PK'); // un .xlsx es un archivo zip

    $cf3j_archivo = tempnam(sys_get_temp_dir(), 'plan').'.xlsx';
    file_put_contents($cf3j_archivo, $cf3j_respuesta->streamedContent());
    $cf3j_hoja = IOFactory::load($cf3j_archivo)->getActiveSheet();
    unlink($cf3j_archivo);

    // Cinco columnas en orden y página carta horizontal
    expect($cf3j_hoja->rangeToArray('A5:F5')[0])->toBe(['Cuenta', 'Nombre de la cuenta', 'Nivel', 'Mayor', 'Tipo', null])
        ->and($cf3j_hoja->getPageSetup()->getPaperSize())->toBe(PageSetup::PAPERSIZE_LETTER)
        ->and($cf3j_hoja->getPageSetup()->getOrientation())->toBe(PageSetup::ORIENTATION_LANDSCAPE);

    // Estilo por nivel: [negrilla, subrayado, color] del nombre de cada código (se lee al momento: getStyle reutiliza el objeto)
    $cf3j_estilo = function (string $cf3j_codigo) use ($cf3j_hoja) {
        $cf3j_fila = collect(range(6, $cf3j_hoja->getHighestRow()))->first(fn ($cf3j_numero) => $cf3j_hoja->getCell("A{$cf3j_numero}")->getValue() === $cf3j_codigo);
        $cf3j_fuente = $cf3j_hoja->getStyle("B{$cf3j_fila}")->getFont();

        return [$cf3j_fuente->getBold(), $cf3j_fuente->getUnderline(), $cf3j_fuente->getColor()->getRGB()];
    };
    expect($cf3j_estilo('1'))->toBe([true, Font::UNDERLINE_SINGLE, '000000'])
        ->and($cf3j_estilo('101'))->toBe([true, Font::UNDERLINE_NONE, '000000'])
        ->and($cf3j_estilo('10101'))->toBe([true, Font::UNDERLINE_NONE, '1D4ED8'])
        ->and($cf3j_estilo('1010101'))->toBe([false, Font::UNDERLINE_NONE, '1D4ED8'])
        ->and($cf3j_estilo('1010101001'))->toBe([false, Font::UNDERLINE_NONE, '000000'])
        ->and($cf3j_estilo('4010102101'))->toBe([false, Font::UNDERLINE_NONE, '4B5563']);
});

test('el plan de cuentas se exporta en PDF', function () {
    $cf3j_respuesta = $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', 'pdf'));

    $cf3j_respuesta->assertOk()->assertDownload('plan-de-cuentas-'.now()->format('Y-m-d').'.pdf');
    expect(substr($cf3j_respuesta->getContent(), 0, 4))->toBe('%PDF');
});

// Códigos de las cuentas de un CSV exportado (sin la fila de encabezados)
function codigosCsv(string $cf3j_csv): array
{
    $cf3j_lineas = array_values(array_filter(explode("\n", $cf3j_csv)));

    return array_map(fn (string $cf3j_linea) => explode(';', $cf3j_linea)[0], array_slice($cf3j_lineas, 1));
}

test('se exportan solo las cuentas activas', function () {
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', cuenta('1010101002')));
    $cf3j_activas = Cuenta::where('estado', true)->count();

    $cf3j_respuesta = $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', ['formato' => 'csv', 'alcance' => 'activas']));

    $cf3j_respuesta->assertOk()->assertDownload('plan-de-cuentas-activas-'.now()->format('Y-m-d').'.csv');
    expect(codigosCsv($cf3j_respuesta->streamedContent()))->toHaveCount($cf3j_activas)->not->toContain('1010101002');
});

test('las cuentas desactivadas se exportan con sus cuentas padre para ver la jerarquía', function () {
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', cuenta('1010101002')));
    $cf3j_inactivas = Cuenta::where('estado', false)->pluck('codigo_cuenta')->all();

    $cf3j_respuesta = $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', ['formato' => 'csv', 'alcance' => 'inactivas']));
    $cf3j_respuesta->assertOk()->assertDownload('plan-de-cuentas-desactivadas-'.now()->format('Y-m-d').'.csv');

    // Las inactivas (la cuenta y sus subcuentas) más la cadena de padres 1 > 101 > 10101 > 1010101, en orden de código
    expect(codigosCsv($cf3j_respuesta->streamedContent()))->toBe(['1', '101', '10101', '1010101', ...$cf3j_inactivas]);

    foreach (['xlsx', 'pdf'] as $cf3j_formato) {
        $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', ['formato' => $cf3j_formato, 'alcance' => 'inactivas']))->assertOk();
    }
});

test('todas las cuentas se exportan y un alcance desconocido no existe', function () {
    $this->actingAs($this->admin)->patch(route('plan_cuentas.estado', cuenta('1010101002')));

    $cf3j_csv = $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', ['formato' => 'csv', 'alcance' => 'todas']))->streamedContent();
    expect(codigosCsv($cf3j_csv))->toHaveCount(459);

    $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', ['formato' => 'csv', 'alcance' => 'borradas']))->assertNotFound();
});

test('sin el permiso de exportar no se descarga el plan de cuentas', function () {
    $cf3j_usuario = Usuario::factory()->create()->givePermissionTo('plan_cuentas.ver');

    $this->actingAs($cf3j_usuario)->get(route('plan_cuentas.exportar', 'csv'))->assertForbidden();
    $this->actingAs($this->admin)->get('/plan-cuentas/exportar/doc')->assertNotFound();
});

test('el nombre de la cuenta se guarda en mayúsculas y sin espacios sobrantes', function () {
    $cf3j_cuentaNueva = crearSubcuenta($this, cuenta('1010101'), '  caja   chica oficina ');

    expect($cf3j_cuentaNueva->nombre_cuenta)->toBe('CAJA CHICA OFICINA');
});

test('no se repite el nombre entre cuentas hermanas ni se aceptan símbolos raros', function () {
    $cf3j_cuentaCaja = cuenta('1010101001');

    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $cf3j_cuentaCaja->cuenta_padre_id, 'nombre_cuenta' => strtolower($cf3j_cuentaCaja->nombre_cuenta)])
        ->assertSessionHasErrors('nombre_cuenta');

    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => $cf3j_cuentaCaja->cuenta_padre_id, 'nombre_cuenta' => 'CUENTA <script>'])
        ->assertSessionHasErrors('nombre_cuenta');

    // El mismo nombre sí se permite bajo otro padre
    $this->actingAs($this->admin)
        ->post(route('plan_cuentas.store'), ['cuenta_padre_id' => cuenta('2')->id, 'nombre_cuenta' => $cf3j_cuentaCaja->nombre_cuenta, 'flujo_efectivo' => 'OPERACION'])
        ->assertSessionHasNoErrors();
});

test('la exportación no convierte en fórmula un texto que empieza con =', function () {
    cuenta('101')->update(['nombre_cuenta' => '=HYPERLINK("http://ejemplo.com","clic")']);

    $cf3j_csv = $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', 'csv'))->streamedContent();
    expect($cf3j_csv)->toContain(";\"'=HYPERLINK(")->not->toContain(';"=HYPERLINK(');

    // En Excel la celda queda como texto, no como fórmula
    $cf3j_archivo = tempnam(sys_get_temp_dir(), 'plan').'.xlsx';
    file_put_contents($cf3j_archivo, $this->actingAs($this->admin)->get(route('plan_cuentas.exportar', 'xlsx'))->streamedContent());
    $cf3j_hoja = IOFactory::load($cf3j_archivo)->getActiveSheet();
    $cf3j_fila = collect(range(6, $cf3j_hoja->getHighestRow()))->first(fn ($cf3j_numeroFila) => $cf3j_hoja->getCell("A{$cf3j_numeroFila}")->getValue() === '101');
    unlink($cf3j_archivo);

    expect($cf3j_hoja->getCell("B{$cf3j_fila}")->getDataType())->toBe('s')
        ->and($cf3j_hoja->getCell("B{$cf3j_fila}")->getValue())->toStartWith('=HYPERLINK(');
});

test('un padre de bloque nunca acepta movimientos, tenga subcuentas o no', function () {
    $cf3j_bloque = crearPadreBloque($this);
    $cf3j_hija = crearSubcuenta($this, $cf3j_bloque, 'HIJA');

    // Al eliminar su última subcuenta sigue sin aceptarlos
    $this->delete(route('plan_cuentas.destroy', $cf3j_hija))->assertSessionHasNoErrors();
    expect($cf3j_bloque->fresh()->acepta_movimiento)->toBeFalse();
});

test('al cambiar el código entre hoja y padre de bloque cambia si acepta movimientos', function () {
    $cf3j_cuenta = cuenta('1010101003');
    $cf3j_cambiar = fn (string $cf3j_correlativo) => $this->actingAs($this->admin)
        ->put(route('plan_cuentas.update', $cf3j_cuenta), ['nombre_cuenta' => $cf3j_cuenta->nombre_cuenta, 'correlativo' => $cf3j_correlativo])
        ->assertSessionHasNoErrors();

    $cf3j_cambiar('200');
    expect($cf3j_cuenta->refresh()->codigo_cuenta)->toBe('1010101200')->and($cf3j_cuenta->acepta_movimiento)->toBeFalse();

    $cf3j_cambiar('050');
    expect($cf3j_cuenta->refresh()->codigo_cuenta)->toBe('1010101050')->and($cf3j_cuenta->acepta_movimiento)->toBeTrue();
});

test('el plan inicial trae la clasificación del flujo de efectivo', function () {
    // Todas las cuentas de movimiento de activo, pasivo y patrimonio la tienen; las demás clases, ninguna
    expect(Cuenta::where('acepta_movimiento', true)->get()
        ->every(fn (Cuenta $cf3j_cuenta) => $cf3j_cuenta->llevaFlujo() === ($cf3j_cuenta->flujo_efectivo !== null)))->toBeTrue()
        ->and(Cuenta::whereIn('codigo_cuenta', ['1', '2', '3', '4', '5'])->whereNotNull('flujo_efectivo')->exists())->toBeFalse();

    // Depreciación, amortización y previsiones no mueven efectivo: van en operación
    foreach (['1010101001' => 'EFECTIVO', '1010102001' => 'EFECTIVO', '1010601001' => 'OPERACION', '1020303001' => 'INVERSION', '1021002001' => 'INVERSION',
        '1020401001' => 'OPERACION', '1021007001' => 'OPERACION', '1020113' => 'OPERACION', '2010401' => 'OPERACION', '2020301' => 'OPERACION',
        '2020304' => 'OPERACION', '3010101001' => 'FINANCIACION', '3010301001' => 'FINANCIACION', '3010401001' => 'OPERACION'] as $cf3j_codigo => $cf3j_flujo) {
        expect(cuenta((string) $cf3j_codigo)->flujo_efectivo)->toBe($cf3j_flujo, (string) $cf3j_codigo);
    }
});

test('una cuenta nueva hereda la clasificación del flujo de su padre y se puede cambiar', function () {
    $cf3j_heredada = crearSubcuenta($this, cuenta('1020303'), 'MOTOCICLETAS');
    expect($cf3j_heredada->flujo_efectivo)->toBe('INVERSION');

    $cf3j_guardar = fn (mixed $cf3j_flujo) => $this->put(route('plan_cuentas.update', $cf3j_heredada), ['nombre_cuenta' => 'MOTOCICLETAS', 'flujo_efectivo' => $cf3j_flujo]);
    foreach (['', 'OTRA', ['x']] as $cf3j_malo) {
        $cf3j_guardar($cf3j_malo)->assertSessionHasErrors('flujo_efectivo');
    }
    $cf3j_guardar('OPERACION')->assertSessionHasNoErrors();
    expect($cf3j_heredada->fresh()->flujo_efectivo)->toBe('OPERACION');

    $this->get(route('plan_cuentas.show', $cf3j_heredada))->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('flujo', 'Operación'));

    // El nivel 2 no tiene de quién heredar: hay que elegirla
    $this->post(route('plan_cuentas.store'), ['cuenta_padre_id' => cuenta('2')->id, 'nombre_cuenta' => 'OTRO PASIVO'])->assertSessionHasErrors('flujo_efectivo');
});

test('las agrupadoras y las cuentas de ingresos y egresos no se clasifican a mano', function () {
    $this->actingAs($this->admin);

    foreach (['1020303', '5020201001'] as $cf3j_codigo) {
        $cf3j_cuenta = cuenta((string) $cf3j_codigo);
        $this->get(route('plan_cuentas.edit', $cf3j_cuenta))->assertInertia(fn (Assert $cf3j_pagina) => $cf3j_pagina->where('flujos', null));
        $this->put(route('plan_cuentas.update', $cf3j_cuenta), ['nombre_cuenta' => $cf3j_cuenta->nombre_cuenta, 'flujo_efectivo' => 'EFECTIVO'])->assertSessionHasNoErrors();
        expect($cf3j_cuenta->fresh()->flujo_efectivo)->toBe($cf3j_cuenta->flujo_efectivo);
    }

    $this->post(route('plan_cuentas.store'), ['cuenta_padre_id' => cuenta('5020201')->id, 'nombre_cuenta' => 'GASTO NUEVO', 'flujo_efectivo' => 'OPERACION'])->assertSessionHasNoErrors();
    expect(Cuenta::where('nombre_cuenta', 'GASTO NUEVO')->value('flujo_efectivo'))->toBeNull();
});
