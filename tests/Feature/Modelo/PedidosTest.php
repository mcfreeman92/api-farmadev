<?php

use App\Models\User;
use App\Modules\Catalogo\Producto;
use App\Modules\Clientes\DireccionEnvio;
use App\Modules\Pagos\Pago;
use App\Modules\Pagos\WebhookEvento;
use App\Modules\Pedidos\EstadoEnvio;
use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\SincronizarEstados;
use App\Modules\Pedidos\TipoComprobante;
use App\Modules\Pedidos\TipoEntrega;
use Illuminate\Database\UniqueConstraintViolationException;

it('carga los estados de pago y envío con los textos que mandan los fronts', function () {
    expect(EstadoPago::where('clave', 'pagado')->sole()->alias)->toBe(['Pagado'])
        ->and(EstadoPago::where('clave', 'cancelado')->sole()->alias)->toContain('Cancelado por el cliente')
        ->and(EstadoEnvio::pluck('clave')->all())->toContain('pendiente', 'entregado');
});

it('no duplica estados al volver a cargarlos', function () {
    app(SincronizarEstados::class)();
    $this->artisan('farmadev:catalogos')->assertSuccessful();

    expect(EstadoPago::count())->toBe(count(SincronizarEstados::PAGO))
        ->and(EstadoEnvio::count())->toBe(count(SincronizarEstados::ENVIO));
});

it('usa recogida y factura por defecto', function () {
    $pedido = Pedido::factory()->create()->fresh();

    expect($pedido->tipo_entrega)->toBe(TipoEntrega::Recogida)
        ->and($pedido->tipo_comprobante)->toBe(TipoComprobante::Factura)
        ->and($pedido->estadoPago->clave)->toBe('pendiente');
});

it('guarda la copia de la dirección aunque el cliente la borre después', function () {
    $cliente = User::factory()->cliente()->create();
    $direccion = DireccionEnvio::factory()->for($cliente)->create(['calle' => 'Av. Juárez']);
    $pedido = Pedido::factory()->for($cliente)->create([
        'direccion_envio_id' => $direccion->id,
        'direccion_envio' => $direccion->copia(),
    ]);

    $direccion->delete();
    $pedido->refresh();

    expect($pedido->direccion_envio_id)->toBeNull()
        ->and($pedido->direccion_envio['calle'])->toBe('Av. Juárez');
});

it('conserva las líneas con su copia del producto aunque el producto se borre', function () {
    $producto = Producto::factory()->create(['nombre' => 'Paracetamol 500 mg']);
    $pedido = Pedido::factory()->create();
    $pedido->lineas()->create([
        'producto_id' => $producto->id, 'sku' => $producto->sku, 'nombre' => $producto->nombre,
        'cantidad' => 2, 'precio_unitario' => 10, 'subtotal' => 20, 'total' => 20,
    ]);

    $producto->delete();
    $linea = $pedido->lineas()->with('producto')->sole();

    expect($linea->nombre)->toBe('Paracetamol 500 mg')
        ->and($linea->producto?->trashed())->toBeTrue();
});

it('no registra dos veces el mismo cobro ni el mismo aviso de la pasarela', function () {
    $pedido = Pedido::factory()->create();
    Pago::create(['pedido_id' => $pedido->id, 'pasarela' => 'paypal', 'referencia_externa' => 'ABC', 'monto' => 100]);

    expect(fn () => Pago::create(['pedido_id' => $pedido->id, 'pasarela' => 'paypal', 'referencia_externa' => 'ABC', 'monto' => 100]))
        ->toThrow(UniqueConstraintViolationException::class);

    WebhookEvento::create(['pasarela' => 'openpay', 'evento_id' => 'evt_1']);

    expect(fn () => WebhookEvento::create(['pasarela' => 'openpay', 'evento_id' => 'evt_1']))
        ->toThrow(UniqueConstraintViolationException::class);
});
