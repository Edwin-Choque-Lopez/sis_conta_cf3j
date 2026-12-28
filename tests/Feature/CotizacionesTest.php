<?php

// Cotizaciones: dólar y UFV de la API (simulada), registro a mano cuando falla, permisos y tipo de cambio y clase de asiento del comprobante

use App\Models\Comprobante;
use App\Models\Cotizacion;
use App\Models\Cuenta;
use App\Models\Entidad;
use App\Models\Usuario;
use Database\Seeders\RolesPermisosSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesPermisosSeeder::class, UsuariosSeeder::class]);
    $this->contador = Usuario::where('email', 'contador@campoferial3dejulio.com')->first();
    $this->travelTo(Carbon::parse('2026-12-22 10:00:00'));
});

// Simula las dos respuestas de la API con la forma real de cucu
function simularApi(array $cf3j_dolar = [], array $cf3j_ufv = []): void
{
    Http::fake([
        '*/tc/oficial*' => Http::response(['tc_oficial' => [...['regimen' => 'flexible', 'valor' => 11.71, 'fecha' => '2026-12-22', 'desactualizado' => false], ...$cf3j_dolar]]),
        '*/tc/ufv*' => Http::response(['ufv' => [...['valor' => 3.39879, 'fecha' => '2026-12-22', 'desactualizado' => false], ...$cf3j_ufv]]),
    ]);
}

// Comprobante cuadrado de hoy, con los cambios indicados
function comprobanteDeHoy(array $cf3j_cambios = []): array
{
    $cf3j_cuentas = collect(['101' => 'CAJA', '102' => 'BANCO'])->map(fn (string $cf3j_nombre, int $cf3j_codigo) => Cuenta::firstOrCreate(
        ['codigo_cuenta' => (string) $cf3j_codigo],
        ['nombre_cuenta' => $cf3j_nombre, 'nivel' => 2, 'acepta_movimiento' => true, 'estado' => true],
    )->id)->values();

    return [...[
        'tipo_comprobante' => 'TRASPASO',
        'fecha' => '2026-12-22',
        'moneda' => 'BOB',
        'glosa_general' => 'Traspaso entre cuentas propias',
        'destinatario_tipo' => 'entidad',
        'entidad_id' => (Entidad::first() ?? Entidad::factory()->create())->id,
        'detalles' => [
            ['cuenta_id' => $cf3j_cuentas[0], 'debe' => '100', 'haber' => ''],
            ['cuenta_id' => $cf3j_cuentas[1], 'debe' => '', 'haber' => '100'],
        ],
    ], ...$cf3j_cambios];
}

test('la cotización de hoy llega de la API, se guarda y no se vuelve a consultar', function () {
    simularApi();

    foreach ([1, 2] as $cf3j_vez) {
        $this->actingAs($this->contador)->get(route('cotizaciones.index'))
            ->assertInertia(fn (Assert $page) => $page->component('cotizaciones/Index')->missing('deHoy')
                ->loadDeferredProps(fn (Assert $page) => $page->where('deHoy.valor_usd', '11.71')->where('deHoy.valor_ufv', '3.39879')->where('deHoy.origen', 'API')));
    }

    Http::assertSentCount(2);
    expect(Cotizacion::count())->toBe(1);
});

test('si la API falla no se guarda nada, no se insiste enseguida y se puede registrar a mano', function () {
    Http::fake(['*' => Http::response('', 500)]);

    expect(Cotizacion::delDia('2026-12-22'))->toBeNull()
        ->and(Cotizacion::delDia('2026-12-22'))->toBeNull();
    Http::assertSentCount(2);

    $this->actingAs($this->contador)
        ->post(route('cotizaciones.store'), ['fecha' => '2026-12-22', 'valor_usd' => '11.7', 'valor_ufv' => '3.39879'])
        ->assertSessionHasNoErrors();

    $cf3j_cotizacion = Cotizacion::delDia('2026-12-22');
    expect($cf3j_cotizacion->valor_usd)->toBe('11.7000')->and($cf3j_cotizacion->origen)->toBe('MANUAL');
});

test('sin conexión con la API tampoco falla la página', function () {
    Http::fake(fn () => Http::failedConnection());

    expect(Cotizacion::delDia('2026-12-22'))->toBeNull();
});

test('rechaza respuestas de la API que no son confiables', function (array $cf3j_dolar, array $cf3j_ufv) {
    simularApi($cf3j_dolar, $cf3j_ufv);

    expect(Cotizacion::delDia('2026-12-22'))->toBeNull()->and(Cotizacion::count())->toBe(0);
})->with([
    'dólar en cero' => [['valor' => 0], []],
    'dólar nulo' => [['valor' => null], []],
    'UFV como texto' => [[], ['valor' => 'abc']],
    'UFV de otro día' => [[], ['fecha' => '2026-12-21']],
    'dólar de hace más de una semana' => [['fecha' => '2026-12-14'], []],
    'dato desactualizado' => [['desactualizado' => true], []],
]);

test('un fin de semana rige el dólar del último día publicado', function () {
    simularApi(['fecha' => '2026-12-19', 'valor' => 11.74], ['fecha' => '2026-12-20', 'valor' => 3.39755]);

    expect(Cotizacion::delDia('2026-12-20')->valor_usd)->toBe('11.7400');
    Http::assertSent(fn ($cf3j_envio) => str_contains($cf3j_envio->url(), 'fecha=2026-12-20'));
});

test('antes del régimen flexible no adivina entre compra y venta', function () {
    simularApi(['regimen' => 'anterior', 'valor' => 6.86, 'fecha' => '2026-06-05'], ['fecha' => '2026-06-05', 'valor' => 3.25]);

    $this->actingAs($this->contador)->post(route('cotizaciones.obtener'), ['fecha' => '2026-06-05'])->assertRedirect();
    expect(Cotizacion::count())->toBe(0);
});

test('obtener reemplaza un valor guardado solo con permiso de editar', function () {
    simularApi();
    Cotizacion::create(['fecha' => '2026-12-22', 'valor_usd' => '9', 'valor_ufv' => '3', 'origen' => 'MANUAL']);
    $cf3j_rol = Role::create(['name' => 'AUXILIAR'])->givePermissionTo(['cotizaciones.ver', 'cotizaciones.crear']);
    $cf3j_auxiliar = Usuario::factory()->create()->assignRole($cf3j_rol);

    $this->actingAs($cf3j_auxiliar)->post(route('cotizaciones.obtener'), ['fecha' => '2026-12-22']);
    expect(Cotizacion::first()->valor_usd)->toBe('9.0000');
    $this->put(route('cotizaciones.update', Cotizacion::first()), ['valor_usd' => '1', 'valor_ufv' => '1'])->assertForbidden();

    $this->actingAs($this->contador)->post(route('cotizaciones.obtener'), ['fecha' => '2026-12-22']);
    expect(Cotizacion::first()->valor_usd)->toBe('11.7100')->and(Cotizacion::first()->origen)->toBe('API');
});

test('valida el registro a mano y lo corrige', function () {
    $this->actingAs($this->contador);
    $cf3j_datos = ['fecha' => '2026-12-22', 'valor_usd' => '11.71', 'valor_ufv' => '3.39879'];

    foreach ([['valor_usd', '0'], ['valor_usd', '11.71234'], ['valor_usd', '-1'], ['valor_ufv', '3.398791'], ['valor_ufv', ''], ['fecha', '2026-12-23'], ['fecha', ['x']]] as [$cf3j_campo, $cf3j_malo]) {
        $this->post(route('cotizaciones.store'), [...$cf3j_datos, $cf3j_campo => $cf3j_malo])->assertSessionHasErrors([$cf3j_campo]);
    }

    $this->post(route('cotizaciones.store'), $cf3j_datos)->assertSessionHasNoErrors();
    $this->post(route('cotizaciones.store'), $cf3j_datos)->assertSessionHasErrors(['fecha']);

    $this->put(route('cotizaciones.update', Cotizacion::first()), ['valor_usd' => '11.8', 'valor_ufv' => '3.4'])->assertSessionHasNoErrors();
    expect(Cotizacion::first()->valor_usd)->toBe('11.8000');
});

test('sin permiso no se entra a cotizaciones', function () {
    $this->actingAs(Usuario::factory()->create())->get(route('cotizaciones.index'))->assertForbidden();
});

test('el formulario del comprobante recibe el dólar de su fecha', function () {
    simularApi();
    Cotizacion::create(['fecha' => '2026-12-10', 'valor_usd' => '12.05', 'valor_ufv' => '3.39051', 'origen' => 'API']);

    $this->actingAs($this->contador)->get(route('comprobantes.create'))
        ->assertInertia(fn (Assert $page) => $page->missing('cotizacion')
            ->loadDeferredProps(fn (Assert $page) => $page->where('cotizacion', ['fecha' => '2026-12-22', 'valor_usd' => '11.71'])));

    $this->get(route('comprobantes.create', ['fecha_cotizacion' => '2026-12-10']))
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $page) => $page->where('cotizacion', ['fecha' => '2026-12-10', 'valor_usd' => '12.05'])));

    // Una fecha futura (hoy + 2 días se acepta en el comprobante) no se consulta y queda para escribirla
    $this->get(route('comprobantes.create', ['fecha_cotizacion' => '2026-12-24']))
        ->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $page) => $page->where('cotizacion', ['fecha' => '2026-12-24', 'valor_usd' => ''])));
});

test('el comprobante guarda su tipo de cambio y no cambia si se corrige la cotización', function () {
    $cf3j_cotizacion = Cotizacion::create(['fecha' => '2026-12-22', 'valor_usd' => '11.71', 'valor_ufv' => '3.39879', 'origen' => 'API']);

    $this->actingAs($this->contador)->post(route('comprobantes.store'), comprobanteDeHoy(['tipo_cambio' => '11.71']))->assertSessionHasNoErrors();
    $cf3j_cotizacion->update(['valor_usd' => '12']);

    $cf3j_comprobante = Comprobante::first();
    expect($cf3j_comprobante->tipo_cambio)->toBe('11.7100');
    $this->get(route('comprobantes.show', $cf3j_comprobante))
        ->assertInertia(fn (Assert $page) => $page->where('comprobante.tipo_cambio', '11.71')->where('comprobante.clase_asiento', 'Normal'));
    $this->get(route('comprobantes.pdf', $cf3j_comprobante))->assertOk();
});

test('solo se registra en bolivianos y el tipo de cambio es opcional', function () {
    $this->actingAs($this->contador);

    $this->post(route('comprobantes.store'), comprobanteDeHoy(['moneda' => 'USD', 'tipo_cambio' => '11.71']))->assertSessionHasErrors(['moneda']);
    $this->post(route('comprobantes.store'), comprobanteDeHoy(['tipo_cambio' => '0']))->assertSessionHasErrors(['tipo_cambio']);
    $this->post(route('comprobantes.store'), comprobanteDeHoy(['tipo_cambio' => '']))->assertSessionHasNoErrors();
    $this->post(route('comprobantes.store'), comprobanteDeHoy(['tipo_cambio' => '11.71']))->assertSessionHasNoErrors();
    expect(Comprobante::pluck('moneda')->unique()->all())->toBe(['BOB']);

    // Un comprobante antiguo en dólares no se edita: se anula y se registra en bolivianos
    $cf3j_antiguo = Comprobante::first();
    $cf3j_antiguo->update(['moneda' => 'USD']);
    $this->put(route('comprobantes.update', $cf3j_antiguo), comprobanteDeHoy(['moneda' => 'USD']))->assertSessionHasErrors(['moneda']);
    $this->put(route('comprobantes.update', $cf3j_antiguo), comprobanteDeHoy())->assertSessionHasErrors(['moneda']);
});

test('guarda, cambia y conserva la clase de asiento', function () {
    $this->actingAs($this->contador);

    $this->post(route('comprobantes.store'), comprobanteDeHoy(['clase_asiento' => 'OTRA']))->assertSessionHasErrors(['clase_asiento']);
    $this->post(route('comprobantes.store'), comprobanteDeHoy())->assertSessionHasNoErrors();
    $cf3j_comprobante = Comprobante::first();
    expect($cf3j_comprobante->clase_asiento)->toBe('NORMAL');

    $this->put(route('comprobantes.update', $cf3j_comprobante), comprobanteDeHoy(['clase_asiento' => 'CIERRE']))->assertSessionHasNoErrors();
    expect($cf3j_comprobante->refresh()->clase_asiento)->toBe('CIERRE');

    $this->put(route('comprobantes.update', $cf3j_comprobante), comprobanteDeHoy())->assertSessionHasNoErrors();
    expect($cf3j_comprobante->refresh()->clase_asiento)->toBe('CIERRE');
    $this->get(route('comprobantes.index'))->assertInertia(fn (Assert $page) => $page->where('comprobantes.data.0.clase_asiento', 'Cierre'));
});
