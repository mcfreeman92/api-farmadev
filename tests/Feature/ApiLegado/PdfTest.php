<?php

use App\Modules\Pedidos\Pedido;
use App\Modules\Precios\Promocion;
use App\Modules\Reportes\Pdf\DocumentosPdf;
use App\Modules\Sucursales\Sucursal;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['farmadev.precios.incluyen_iva' => true]);
    $this->sucursal = Sucursal::factory()->create(['nombre' => 'Centro']);
    $this->cliente = clienteAprobado($this->sucursal);
    Sanctum::actingAs($this->cliente);
});

it('da el PDF del pedido solo a su dueño', function () {
    $producto = productoEn($this->sucursal, precio: 116);
    $id = $this->postJson('/api/compra', ['products' => [['id' => $producto->id, 'cant' => 2]]])->json('id_compra');

    $respuesta = $this->get("/api/compra-pdf/{$id}")->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($respuesta->getContent())->toStartWith('%PDF');

    Sanctum::actingAs(clienteAprobado($this->sucursal));
    $this->getJson("/api/compra-pdf/{$id}")->assertNotFound();
});

it('arma el ticket térmico y el pedido con los importes guardados', function () {
    $producto = productoEn($this->sucursal, precio: 116);
    $id = $this->postJson('/api/compra', ['products' => [['id' => $producto->id, 'cant' => 1]]])->json('id_compra');
    $pedido = Pedido::findOrFail($id);
    $documentos = app(DocumentosPdf::class);

    $html = view('pdf.ticket', ['pedido' => $pedido->load('lineas', 'sucursal', 'user', 'estadoPago', 'estadoEnvio', 'vendedor'), 'marca' => config('farmadev.marca'), 'logo' => null, 'generado' => now()])->render();
    expect($html)->toContain($pedido->folio)->toContain('$116.00')
        ->and($documentos->ticket($pedido)->output())->toStartWith('%PDF')
        ->and($documentos->pedido($pedido)->output())->toStartWith('%PDF');
});

it('descarga el catálogo de precios y el de ofertas de la sucursal del cliente', function () {
    $conOferta = productoEn($this->sucursal, precio: 116, producto: ['nombre' => 'Aspirina']);
    Promocion::factory()->create(['producto_id' => $conOferta->id, 'descuento' => 10]);
    productoEn($this->sucursal, precio: 50, producto: ['nombre' => 'Bálsamo']);
    productoEn(Sucursal::factory()->create(), precio: 50, producto: ['nombre' => 'De otra sucursal']);

    $this->get('/api/product/catalogo/null')->assertOk()->assertDownload('catalogo-productos-sucursal-'.$this->sucursal->id.'.pdf');
    $this->get('/api/promociones/catalogo-pdf')->assertOk()->assertHeader('content-type', 'application/pdf');

    $documentos = app(DocumentosPdf::class);
    expect($documentos->filasCatalogo($this->sucursal)->pluck('nombre')->all())->toBe(['Aspirina', 'Bálsamo'])
        ->and($documentos->filasCatalogo($this->sucursal, 1))->toHaveCount(1);

    $oferta = $documentos->filasOfertas($this->sucursal)->sole();
    expect($oferta['nombre'])->toBe('Aspirina')
        ->and($oferta['precio'])->toBe(116.0)
        ->and($oferta['con_oferta'])->toBe(104.4);
});
