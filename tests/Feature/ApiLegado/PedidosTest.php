<?php

use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\PedidoLinea;
use Laravel\Sanctum\Sanctum;

const CAMPOS_PEDIDO = [
    'id', 'cod_compra', 'user_id', 'sucursal_id', 'capturado_por', 'sucursal', 'total', 'subtotal', 'total_iva',
    'total_discount', 'tipo_pago', 'tipo_comprobante', 'tipo_envio', 'status_pago', 'status_envio', 'productos',
    'amount_save', 'dir_envio', 'dir_fact', 'created_at', 'updated_at',
];

beforeEach(function () {
    $this->cliente = clienteAprobado();
    Sanctum::actingAs($this->cliente);
});

function pedidoDe($cliente, array $datos = []): Pedido
{
    $pedido = Pedido::factory()->create(['user_id' => $cliente->id, 'sucursal_id' => $cliente->sucursal_id, ...$datos]);
    PedidoLinea::create([
        'pedido_id' => $pedido->id, 'sku' => 'AB-1', 'nombre' => 'Paracetamol', 'cantidad' => 2,
        'precio_unitario' => 100, 'iva_tasa' => 16, 'subtotal' => 200, 'iva' => 32, 'total' => 232,
    ]);

    return $pedido;
}

it('lista los pedidos propios con la forma de antes', function () {
    pedidoDe($this->cliente);
    pedidoDe(clienteAprobado());

    $this->getJson('/api/compra')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonStructure(['data' => [CAMPOS_PEDIDO]])
        ->assertJsonPath('data.0.productos.0.cant', 2)
        ->assertJsonPath('data.0.productos.0.all_sale', 232)
        ->assertJsonPath('data.0.tipo_envio', 'Recogida')
        ->assertJsonPath('data.0.tipo_comprobante', 'Factura');
});

it('muestra un pedido propio y no el de otro', function () {
    $propio = pedidoDe($this->cliente);
    $ajeno = pedidoDe(clienteAprobado());

    $this->getJson("/api/compra/{$propio->id}")->assertOk()->assertJsonPath('data.cod_compra', $propio->folio);
    $this->getJson("/api/purchases/details/{$propio->id}")->assertOk();
    $this->getJson("/api/compra/{$ajeno->id}")->assertStatus(404)->assertExactJson(['msg' => 'No se encuentra el pedido']);
});

it('filtra pedidos solo por campos permitidos', function () {
    $pagado = EstadoPago::where('clave', 'pagado')->sole();
    pedidoDe($this->cliente, ['estado_pago_id' => $pagado->id]);
    pedidoDe($this->cliente);

    $this->postJson('/api/purchases', ['filters' => [['property' => 'status_pago', 'operator' => '=', 'value' => 'Pagado']]])
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status_pago', 'Pagado')
        ->assertJsonStructure(['data', 'links', 'meta']);

    $this->postJson('/api/purchases', ['filters' => [['property' => 'user_id', 'operator' => '=', 'value' => 1]]])
        ->assertStatus(422);
});

it('avisa que crear pedidos y pagar llega después', function () {
    $this->postJson('/api/compra', ['products' => []])
        ->assertStatus(501)
        ->assertJsonPath('code', 'no-disponible');
});
