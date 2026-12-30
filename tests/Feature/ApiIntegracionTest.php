<?php

use App\Models\User;
use App\Modules\Catalogo\Categoria;
use App\Modules\Catalogo\Producto;
use App\Modules\Integraciones\Api\LlaveIntegracion;
use App\Modules\Inventario\Movimiento;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

const INTEGRACION = '/api/integracion/v1';

/** Texto completo de una llave con esos permisos. */
function llaveDe(array $permisos, array $extra = []): string
{
    return LlaveIntegracion::emitir([
        'nombre' => 'Robot', 'permisos' => $permisos, 'ips' => null, 'vence_en' => null,
        'user_id' => User::factory()->administrador()->create()->id, ...$extra,
    ])[1];
}

it('solo entra con una llave vigente, y solo a esta API', function () {
    $llave = llaveDe(['productos:leer']);
    $this->getJson(INTEGRACION)->assertUnauthorized()->assertJsonPath('codigo', 'llave-invalida');
    $this->withToken($llave)->getJson(INTEGRACION)->assertOk()->assertJsonPath('permisos', ['productos:leer']);
    $this->withToken(substr($llave, 0, -1).'0')->getJson(INTEGRACION)->assertUnauthorized();

    // La llave no abre la API de la tienda, ni un token de usuario abre esta.
    $this->withToken($llave)->getJson('/api/v2/yo')->assertUnauthorized();
    $token = User::factory()->administrador()->create()->createToken('panel')->plainTextToken;
    $this->withToken($token)->getJson(INTEGRACION)->assertUnauthorized();

    expect(DB::table('llaves_integracion')->value('hash'))->not->toContain(substr($llave, -48));
    LlaveIntegracion::query()->update(['revocada_en' => now()]);
    $this->withToken($llave)->getJson(INTEGRACION)->assertUnauthorized();
    $this->withToken(llaveDe([], ['vence_en' => now()->subMinute()]))->getJson(INTEGRACION)->assertUnauthorized();
});

it('respeta las IP permitidas y frena los intentos fallidos', function () {
    $this->withToken(llaveDe([], ['ips' => ['10.0.0.0/8']]))->getJson(INTEGRACION)->assertForbidden()->assertJsonPath('codigo', 'ip-no-permitida');
    $this->withToken(llaveDe([], ['ips' => ['127.0.0.1']]))->getJson(INTEGRACION)->assertOk();

    foreach (range(1, 20) as $i) {
        $this->withToken('mala')->getJson(INTEGRACION);
    }
    $this->withToken('mala')->getJson(INTEGRACION)->assertTooManyRequests()->assertHeader('Retry-After');
});

it('limita las peticiones de cada llave por separado', function () {
    $llave = llaveDe([]);
    RateLimiter::increment('integracion:'.LlaveIntegracion::sole()->id, amount: 300);
    $this->withToken($llave)->getJson(INTEGRACION)->assertTooManyRequests();
    $this->withToken(llaveDe([]))->getJson(INTEGRACION)->assertOk();
});

it('cada permiso abre solo lo suyo', function () {
    $this->withToken(llaveDe(['productos:leer']));
    $this->getJson(INTEGRACION.'/productos')->assertOk();
    $this->getJson(INTEGRACION.'/sucursales')->assertForbidden();
    $this->putJson(INTEGRACION.'/productos/A', ['nombre' => 'X'])->assertForbidden();
    $this->deleteJson(INTEGRACION.'/productos/A')->assertForbidden();
    $this->postJson(INTEGRACION.'/precios/lote', ['filas' => [[]]])->assertForbidden();
    $this->getJson(INTEGRACION.'/usuarios')->assertNotFound();

    config(['farmadev.modulos' => ['catalogo']]);
    $this->getJson(INTEGRACION.'/productos')->assertNotFound();
});

it('crea, actualiza en parte y elimina un producto con sus relaciones por código', function () {
    $this->withToken(llaveDe(['productos:leer', 'productos:escribir', 'productos:eliminar', 'laboratorios:escribir', 'categorias:escribir', 'principios-activos:escribir']));
    $this->putJson(INTEGRACION.'/laboratorios/7', ['nombre' => 'Lab Siete'])->assertCreated();
    $this->putJson(INTEGRACION.'/categorias/GEN', ['nombre' => 'Genéricos'])->assertCreated();
    $this->putJson(INTEGRACION.'/principios-activos/Paracetamol')->assertCreated();

    $datos = ['nombre' => 'Paracetamol 500', 'laboratorio' => '7', 'categorias' => ['GEN'], 'principios_activos' => ['Paracetamol'], 'iva_tasa' => 16, 'costo' => 5];
    // Un SKU puede llevar diagonal.
    $this->putJson(INTEGRACION.'/productos/A-1/B', $datos)->assertCreated()->assertJsonPath('laboratorio', '7')->assertJsonPath('categorias', ['GEN'])->assertJsonMissing(['costo' => 5]);
    $this->putJson(INTEGRACION.'/productos/A-1/B', $datos)->assertOk();
    $this->putJson(INTEGRACION.'/productos/A-1/B', ['presentacion' => 'Caja'])->assertOk()->assertJsonPath('nombre', 'Paracetamol 500')->assertJsonPath('categorias', ['GEN']);

    expect(Producto::sole())->sku->toBe('A-1/B')->costo->toBe('5.00')->slug->toBe('paracetamol-500');
    $this->deleteJson(INTEGRACION.'/productos/A-1/B')->assertNoContent();
    $this->getJson(INTEGRACION.'/productos/A-1/B')->assertNotFound()->assertJsonPath('codigo', 'no-encontrado');

    // Mandarlo otra vez lo restaura.
    $this->putJson(INTEGRACION.'/productos/A-1/B', ['nombre' => 'Otra vez'])->assertCreated();
    expect(Producto::sole()->nombre)->toBe('Otra vez');
});

it('valida y avisa de campos que no existen', function () {
    $this->withToken(llaveDe(['productos:escribir']));
    $this->putJson(INTEGRACION.'/productos/A', [])->assertUnprocessable()->assertJsonPath('codigo', 'datos-invalidos')->assertJsonStructure(['errores' => ['nombre']]);
    $this->putJson(INTEGRACION.'/productos/A', ['nombre' => 'X', 'laboratorio' => 'NO'])->assertJsonStructure(['errores' => ['laboratorio']]);
    $this->putJson(INTEGRACION.'/productos/A', ['nombre' => 'X', 'presio' => 3, 'id' => 9])->assertJsonStructure(['errores' => ['presio', 'id']]);
    $this->putJson(INTEGRACION.'/productos/'.str_repeat('A', 61), ['nombre' => 'X'])->assertJsonStructure(['errores' => ['codigo']]);
    expect(Producto::count())->toBe(0);
});

it('no borra una sucursal con clientes o pedidos', function () {
    $this->withToken(llaveDe(['sucursales:escribir', 'sucursales:eliminar']));
    $this->putJson(INTEGRACION.'/sucursales/101', ['nombre' => 'Centro', 'correo' => 'centro@example.com'])->assertCreated();
    $sucursal = Sucursal::where('codigo_almacen', '101')->sole();
    $cliente = User::factory()->create(['sucursal_id' => $sucursal->id]);

    $this->deleteJson(INTEGRACION.'/sucursales/101')->assertConflict();
    $this->putJson(INTEGRACION.'/sucursales/101', ['activa' => false])->assertOk()->assertJsonPath('activa', false);
    $cliente->update(['sucursal_id' => null]);
    $this->deleteJson(INTEGRACION.'/sucursales/101')->assertNoContent();
});

it('procesa lotes fila por fila', function () {
    $llave = llaveDe(['productos:escribir']);
    Producto::factory()->create(['sku' => 'VIEJO']);
    $lote = ['filas' => [
        ['codigo' => 'N-1', 'nombre' => 'Uno'],
        ['codigo' => 'N-2'],
        ['nombre' => 'Sin código'],
        ['codigo' => 'VIEJO', 'eliminar' => true],
        ['codigo' => 'N-3', 'nombre' => 'Tres'],
    ]];
    $this->withToken($llave)->postJson(INTEGRACION.'/productos/lote', $lote)->assertOk()
        ->assertJsonPath('correctas', 2)->assertJsonPath('errores', 3)
        ->assertJsonPath('resultados.0.resultado', 'creado')->assertJsonPath('resultados.1.resultado', 'error')
        ->assertJsonPath('resultados.3.mensaje', 'La llave no puede eliminar.');
    expect(Producto::where('sku', 'VIEJO')->exists())->toBeTrue();

    $this->withToken(llaveDe(['productos:escribir', 'productos:eliminar']))->postJson(INTEGRACION.'/productos/lote', $lote)
        ->assertJsonPath('resultados.0.resultado', 'actualizado')->assertJsonPath('resultados.3.resultado', 'eliminado');
    $this->postJson(INTEGRACION.'/productos/lote', ['filas' => array_fill(0, 201, ['codigo' => 'X', 'nombre' => 'X'])])->assertUnprocessable();
});

it('fija precios y existencias por SKU y sucursal, y deja el movimiento', function () {
    $producto = Producto::factory()->create(['sku' => 'A-1']);
    $sucursal = Sucursal::factory()->create(['codigo_almacen' => '101']);
    $this->withToken(llaveDe(['precios:leer', 'precios:escribir']));

    $this->postJson(INTEGRACION.'/precios/lote', ['filas' => [
        ['producto' => 'A-1', 'sucursal' => '101', 'precio' => 12.5, 'existencia' => 40],
        ['producto' => 'NO', 'sucursal' => '101', 'precio' => 1],
        ['producto' => 'A-1', 'sucursal' => '101', 'existencia' => -1],
    ]])->assertOk()->assertJsonPath('correctas', 1)->assertJsonPath('errores', 2);
    // Solo la existencia: el precio se conserva.
    $this->postJson(INTEGRACION.'/precios/lote', ['filas' => [['producto' => 'A-1', 'sucursal' => '101', 'existencia' => 38]]])->assertJsonPath('correctas', 1);

    expect(Precio::where('producto_id', $producto->id)->where('sucursal_id', $sucursal->id)->sole())->precio->toBe('12.50')->existencia->toBe(38)
        ->and(Movimiento::where('producto_id', $producto->id)->where('motivo', 'API: Robot')->count())->toBe(2);
    $this->getJson(INTEGRACION.'/precios?producto=A-1')->assertJsonPath('datos.0.precio', 12.5)->assertJsonPath('datos.0.existencia', 38);
});

it('administra sus promociones sin ver las del panel', function () {
    Producto::factory()->create(['sku' => 'A-1']);
    Promocion::factory()->create(['origen' => 'manual', 'codigo_externo' => 'P1']);
    $this->withToken(llaveDe(['promociones:leer', 'promociones:escribir', 'promociones:eliminar']));
    $datos = ['nombre' => '3x2', 'tipo' => 'axb', 'producto' => 'A-1', 'piezas_lleva' => 3, 'piezas_paga' => 2, 'inicia_el' => '2027-01-01', 'termina_el' => '2027-01-31'];

    $this->putJson(INTEGRACION.'/promociones/P1', [...$datos, 'piezas_paga' => 3])->assertJsonStructure(['errores' => ['piezas_paga']]);
    $this->putJson(INTEGRACION.'/promociones/P1', $datos)->assertCreated();
    $this->putJson(INTEGRACION.'/promociones/P1', ['termina_el' => '2026-12-31'])->assertJsonStructure(['errores' => ['termina_el']]);
    $this->putJson(INTEGRACION.'/promociones/P1', ['tipo' => 'normal', 'descuento' => 10])->assertOk()->assertJsonPath('piezas_lleva', null);
    $this->getJson(INTEGRACION.'/promociones')->assertJsonPath('total', 1);
    $this->deleteJson(INTEGRACION.'/promociones/P1')->assertNoContent();
    expect(Promocion::sole()->origen)->toBe('manual');
});

it('lista por páginas y por fecha de cambio', function () {
    Producto::factory()->count(3)->create();
    Producto::query()->oldest('id')->limit(1)->update(['updated_at' => now()->subYear()]);
    Categoria::factory()->create(['codigo_externo' => null]);
    $this->withToken(llaveDe(['productos:leer', 'categorias:leer']));

    $this->getJson(INTEGRACION.'/productos?por_pagina=2')->assertJsonCount(2, 'datos')->assertJsonPath('paginas', 2);
    $this->getJson(INTEGRACION.'/productos?modificado_desde='.urlencode(now()->subDay()->toIso8601String()))->assertJsonPath('total', 2);
    $this->getJson(INTEGRACION.'/categorias')->assertJsonPath('total', 0);
});

it('sube la imagen como archivo', function () {
    Storage::fake('public');
    $producto = Producto::factory()->create(['sku' => 'A/1', 'imagen' => null]);
    $this->withToken(llaveDe(['productos:escribir']));
    $this->post(INTEGRACION.'/productos/A/1/imagen', ['imagen' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertOk();
    Storage::disk('public')->assertExists($producto->refresh()->imagen);
    $this->post(INTEGRACION.'/productos/A/1/imagen', ['imagen' => UploadedFile::fake()->create('a.php', 1)], ['Accept' => 'application/json'])->assertUnprocessable();
});

it('las llaves se crean y revocan en el panel, y se ven una sola vez', function () {
    $this->actingAs(User::factory()->administrador()->create())->withSession(['auth.password_confirmed_at' => time()]);
    $this->post(route('integraciones.llaves.store'), ['nombre' => 'Robot', 'permisos' => ['productos:leer'], 'ips' => '10.0.0.1, 10.1.0.0/16', 'vence_en' => now()->addMonth()->toDateString()])
        ->assertSessionHasNoErrors();
    $llave = LlaveIntegracion::sole();
    expect($llave->ips)->toBe(['10.0.0.1', '10.1.0.0/16']);
    $this->get(route('integraciones.llaves.index'));
    $this->get(route('integraciones.llaves.index'))->assertOk()->assertDontSee($llave->hash)
        ->assertInertia(fn ($p) => $p->component('integraciones/llaves')->where('llaves.0.estado', 'activa'));

    foreach ([['permisos' => ['usuarios:leer']], ['permisos' => ['precios:eliminar']], ['ips' => 'casa'], ['ips' => '10.0.0.1/99'], ['permisos' => []]] as $malo) {
        $this->post(route('integraciones.llaves.store'), ['nombre' => 'X', 'permisos' => ['productos:leer'], ...$malo])->assertSessionHasErrors();
    }

    $this->delete(route('integraciones.llaves.destroy', $llave))->assertRedirect();
    expect($llave->refresh()->vigente())->toBeFalse();
});

it('nadie da a una llave más permisos de los que tiene', function () {
    $rol = Rol::create(['name' => 'Integrador', 'guard_name' => 'web', 'alcance' => 'global']);
    $rol->givePermissionTo([Acceso::PANEL, 'integraciones.ver', 'integraciones.crear', 'catalogo.ver']);
    $this->actingAs(User::factory()->conRol($rol)->create())->withSession(['auth.password_confirmed_at' => time()]);

    $this->post(route('integraciones.llaves.store'), ['nombre' => 'A', 'permisos' => ['productos:escribir']])->assertSessionHasErrors('permisos.0');
    $this->post(route('integraciones.llaves.store'), ['nombre' => 'A', 'permisos' => ['productos:leer']])->assertSessionHasNoErrors();
    $this->delete(route('integraciones.llaves.destroy', LlaveIntegracion::sole()))->assertForbidden();
});
