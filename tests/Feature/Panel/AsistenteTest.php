<?php

use App\Models\User;
use App\Modules\Asistente\AgentePanel;
use App\Modules\Asistente\AgenteTienda;
use App\Modules\Asistente\Configuracion;
use App\Modules\Asistente\Herramientas\ProponerPedido;
use App\Modules\Asistente\Herramientas\VentasDelPeriodo;
use App\Modules\Reportes\Tablero\Metricas;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Tools\Request as PeticionHerramienta;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->admin = User::factory()->administrador()->create();
    $this->sucursal = Sucursal::factory()->create();
});

function encenderAsistente(array $datos = []): void
{
    Configuracion::actual()->fill(['proveedor' => 'anthropic', 'api_key' => 'llave-falsa-de-prueba', 'en_panel' => true, 'en_tienda' => true, ...$datos])->save();
}

it('guarda la llave cifrada y nunca la manda al navegador', function () {
    $this->actingAs($this->admin)->withSession(['auth.password_confirmed_at' => time()])
        ->put(route('asistente.configurar'), ['proveedor' => 'openai', 'modelo' => 'mi-modelo', 'api_key' => 'llave-falsa-guardada', 'en_panel' => true, 'en_tienda' => false])
        ->assertRedirect();

    expect(Configuracion::actual()->api_key)->toBe('llave-falsa-guardada')
        ->and(DB::table('asistente_configuracion')->value('api_key'))->not->toContain('llave-falsa-guardada');

    $this->actingAs($this->admin)->get(route('asistente.index'))
        ->assertInertia(fn ($page) => $page->where('configuracion.tiene_llave', true)->where('disponible', true)->missing('configuracion.api_key'))
        ->assertDontSee('llave-falsa-guardada');

    expect(json_encode(DB::table('activity_log')->where('log_name', 'asistente')->get()))->not->toContain('llave-falsa-guardada');
});

it('pide confirmar la contraseña para cambiar la configuración', function () {
    $this->actingAs($this->admin)->put(route('asistente.configurar'), ['proveedor' => 'openai'])->assertRedirect(route('password.confirm'));
});

it('contesta en el panel con el proveedor configurado', function () {
    encenderAsistente();
    AgentePanel::fake(['Esta semana vendieron $400.']);

    $this->actingAs($this->admin)->postJson(route('asistente.preguntar'), [
        'mensaje' => '¿Cuánto vendimos?',
        'historial' => [['rol' => 'usuario', 'texto' => 'Hola'], ['rol' => 'asistente', 'texto' => 'Hola, ¿en qué te ayudo?']],
    ])->assertOk()->assertJsonPath('respuesta', 'Esta semana vendieron $400.');

    AgentePanel::assertPrompted('¿Cuánto vendimos?');
    expect(config('ai.providers.anthropic.key'))->toBe('llave-falsa-de-prueba');
});

it('no contesta si está apagado o sin permiso', function () {
    encenderAsistente(['en_panel' => false]);
    $this->actingAs($this->admin)->postJson(route('asistente.preguntar'), ['mensaje' => 'Hola'])->assertStatus(409);

    $rol = Rol::create(['name' => 'Sin asistente', 'guard_name' => 'web']);
    $rol->givePermissionTo(Acceso::PANEL);
    $this->actingAs(User::factory()->conRol($rol)->create())->postJson(route('asistente.preguntar'), ['mensaje' => 'Hola'])->assertForbidden();
});

it('las ventas del asistente respetan los permisos de quien pregunta', function () {
    $rol = Rol::create(['name' => 'Sin ventas', 'guard_name' => 'web']);
    $rol->givePermissionTo([Acceso::PANEL, 'asistente.ver']);
    $herramienta = new VentasDelPeriodo(User::factory()->conRol($rol)->create(), null, app(Metricas::class));

    expect($herramienta->handle(new PeticionHerramienta(['desde' => '2026-12-01', 'hasta' => '2026-12-28'])))->toContain('no tiene permiso');

    $admin = new VentasDelPeriodo($this->admin, null, app(Metricas::class));
    expect(json_decode($admin->handle(new PeticionHerramienta(['desde' => '2026-12-01', 'hasta' => '2026-12-28'])), true))->toHaveKey('resumen.ventas');
});

it('arma propuestas en la tienda sin tocar el carrito', function () {
    encenderAsistente();
    $cliente = clienteAprobado($this->sucursal);
    $producto = productoEn($this->sucursal, 116, 4);

    $proponer = app()->make(ProponerPedido::class, ['cliente' => $cliente]);
    $resultado = json_decode($proponer->handle(new PeticionHerramienta(['renglones' => [['producto_id' => $producto->id, 'cantidad' => 10], ['producto_id' => 999999, 'cantidad' => 1]]])), true);

    expect($resultado['renglones'][0]['cantidad'])->toBe(4)
        ->and($resultado['total'])->toBe('464.00')
        ->and($resultado['avisos'])->toHaveCount(2);

    AgenteTienda::fake(['Te armé el pedido.']);
    Sanctum::actingAs($cliente);
    $this->postJson('/api/v2/asistente', ['mensaje' => 'Quiero paracetamol'])
        ->assertOk()->assertJsonPath('respuesta', 'Te armé el pedido.')->assertJsonPath('propuesta', null);
    expect($cliente->fresh()->carrito()->count())->toBe(0);
});
