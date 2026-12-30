<?php

use App\Models\User;
use App\Modules\Contenido\Slider;
use App\Modules\Pagos\MetodoPago;
use App\Modules\Pedidos\Reglas\ReglaCompra;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->cliente = clienteAprobado();
    Sanctum::actingAs($this->cliente);
});

it('da el slider con link codificado o con link1 según el front', function () {
    $slider = Slider::create(['imagen' => 'sliders/a.jpg', 'enlace' => 'https://tienda.example.com/promo?x=1', 'tipo' => 'principal']);
    $slider->productos()->attach(productoEn($this->cliente->sucursal));

    $this->getJson('/api/slider')
        ->assertOk()
        ->assertJsonPath('data.0.link', urlencode('https://tienda.example.com/promo?x=1'))
        ->assertJsonPath('data.0.device_type', 'todos')
        ->assertJsonCount(1, 'data.0.products');

    config(['farmadev.api_legado.variante' => 'dimefa']);

    $this->getJson('/api/slider')
        ->assertOk()
        ->assertJsonPath('data.0.link1', 'https://tienda.example.com/promo?x=1')
        ->assertJsonPath('data.0.banner', 'principal');
});

it('da la configuración pública en las dos formas de antes', function () {
    config(['farmadev.marca.nombre' => 'Farmacia Central']);
    ReglaCompra::create(['nombre' => 'Compra mínima', 'tipo' => 'min_monto', 'valor' => 1500]);

    $nombres = collect($this->getJson('/api/get-configuration-api')->assertOk()->json('data'))->pluck('value', 'name');
    expect($nombres['nombre_empresa'])->toBe('Farmacia Central')
        ->and($nombres)->toHaveKeys(['email_empresa', 'telefono_empresa', 'dir_empresa', 'logo', 'monto_minimo']);

    $this->getJson('/api/configuracion')->assertOk()->assertExactJson(['monto_minimo' => '1500']);
});

it('da métodos de pago, aviso y barra de promoción', function () {
    MetodoPago::create(['nombre' => 'Transferencia']);
    MetodoPago::create(['nombre' => 'Apagado', 'activo' => false]);

    $this->getJson('/api/metodos-pago')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Transferencia');
    $this->getJson('/api/modal')->assertOk()->assertExactJson([]);
    $this->getJson('/api/top-promo')->assertOk()->assertExactJson(['data' => null]);
    $this->getJson('/api/fake-noti')->assertOk()->assertJsonCount(0, 'data');
});

it('da sucursales y rutas sin sesión', function () {
    Sucursal::factory()->create(['activa' => false]);

    $this->app['auth']->forgetGuards();

    $this->getJson('/api/sucursales')->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonStructure(['data' => [['id', 'name', 'logo', 'description', 'address', 'phone', 'email', 'whatsapp', 'status', 'created_at', 'updated_at']]]);
    $this->getJson('/api/sucursal/'.$this->cliente->sucursal_id)->assertOk()->assertJsonPath('data.id', $this->cliente->sucursal_id);
    $this->getJson('/api/rutas')->assertOk();
});

it('maneja las notificaciones de la campana en sus dos formas', function () {
    $otro = User::factory()->create();

    foreach ([$this->cliente, $this->cliente, $otro] as $dueno) {
        DatabaseNotification::create([
            'id' => (string) Str::uuid(), 'type' => 'aviso', 'notifiable_type' => $dueno->getMorphClass(),
            'notifiable_id' => $dueno->id, 'data' => ['mensaje' => 'Hola'],
        ]);
    }

    $this->getJson('/api/noti-unread')->assertOk()->assertJsonCount(2);
    $id = $this->cliente->notifications()->first()->id;

    $this->getJson("/api/change-noti-read/{$id}")->assertOk()->assertExactJson(['msg' => 'Notificacion Vista']);
    $this->getJson('/api/noti-read')->assertOk()->assertJsonCount(1);

    $this->getJson("/api/notifications/{$otro->id}")
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('count', 2)
        ->assertJsonPath('data.0.notimsg', 'Hola');

    $ajena = $otro->notifications()->first()->id;
    $this->deleteJson("/api/notifications/{$ajena}")->assertStatus(404);

    $this->postJson('/api/noti-read-all')->assertOk()->assertJsonPath('count', 1);
    $this->deleteJson('/api/noti-delete-all')->assertOk()->assertJsonPath('count', 2);
    expect($otro->notifications()->count())->toBe(1);
});
