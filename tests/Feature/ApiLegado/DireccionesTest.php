<?php

use App\Modules\Clientes\DatosFacturacion;
use App\Modules\Clientes\DireccionEnvio;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->cliente = clienteAprobado();
    Sanctum::actingAs($this->cliente);
});

$direccion = fn (array $cambios = []) => [
    'calle' => 'Reforma', 'num_ext' => '10', 'colonia' => 'Centro', 'postal' => '06000',
    'ciudad' => 'CDMX', 'estado' => 'CDMX', 'anotaciones' => 'Portón azul', ...$cambios,
];

it('guarda direcciones con los nombres de antes y deja una sola predeterminada', function () use ($direccion) {
    $this->postJson('/api/shipping-address', $direccion(['predeterminada' => 1]))
        ->assertOk()->assertExactJson(['msg' => 'Direccion de envio almacenada']);
    $this->postJson('/api/shipping-address', $direccion(['calle' => 'Juárez', 'predeterminada' => 1]))->assertOk();

    expect(DireccionEnvio::where('predeterminada', true)->sole()->calle)->toBe('Juárez');

    $this->getJson('/api/shipping-address')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonStructure(['data' => [['id', 'user_id', 'nombre', 'calle', 'num_ext', 'num_int', 'colonia', 'postal', 'ciudad', 'estado', 'anotaciones', 'predeterminada', 'created_at', 'updated_at', 'name']]]);

    $this->getJson('/api/shipping-address-default')->assertOk()->assertJsonPath('data.calle', 'Juárez');
});

it('edita y borra solo direcciones propias', function () {
    $propia = DireccionEnvio::factory()->for($this->cliente)->create();
    $ajena = DireccionEnvio::factory()->for(clienteAprobado())->create();

    $this->putJson("/api/shipping-address/{$propia->id}", ['calle' => 'Nueva'])
        ->assertOk()->assertExactJson(['msg' => 'Direccion de envio editada']);
    expect($propia->fresh()->calle)->toBe('Nueva');

    $this->putJson("/api/shipping-address/{$ajena->id}", ['calle' => 'X'])
        ->assertStatus(404)->assertExactJson(['msg' => 'No se encuentra esa dirección.']);
    $this->deleteJson("/api/shipping-address/{$ajena->id}")->assertStatus(404);
    $this->deleteJson("/api/shipping-address/{$propia->id}")->assertOk()->assertExactJson(['msg' => 'Direccion de envio eliminada']);
});

it('valida los campos de la dirección', function () {
    $this->postJson('/api/shipping-address', ['calle' => 'Sin código postal'])
        ->assertStatus(422)
        ->assertJsonPath('msg', 'Error de validación')
        ->assertJsonValidationErrors(['postal', 'ciudad', 'estado']);
});

it('guarda datos fiscales con el campo rcf de antes', function () {
    $this->postJson('/api/billing-address', [
        'rcf' => 'xaxx010101000', 'razon_social' => 'Farmacia SA', 'regimen_fiscal' => '601',
        'cfdi' => 'G03', 'postal' => '06000', 'predeterminada' => 1,
    ])->assertOk()->assertExactJson(['msg' => 'Direccion   almacenada']);

    expect(DatosFacturacion::sole()->rfc)->toBe('XAXX010101000');

    $this->getJson('/api/billing-address-default')
        ->assertOk()
        ->assertJsonPath('data.rcf', 'XAXX010101000')
        ->assertJsonPath('data.cfdi', 'G03')
        ->assertJsonPath('data.predeterminada', 1);
});

it('responde data null si no hay predeterminada', function () {
    $this->getJson('/api/billing-address-default')->assertOk()->assertExactJson(['data' => null]);
});
