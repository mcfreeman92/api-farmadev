<?php

use App\Modules\Catalogo\Categoria;
use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use App\Modules\Sucursales\Sucursal;
use Laravel\Sanctum\Sanctum;

const CAMPOS_PRODUCTO = [
    'id', 'name', 'short_desc', 'log_desc', 'img_main', 'status', 'imgs_gallery', 'categorys', 'data_suc',
    'laboratorios', 'sku', 'codigo_barras', 'slug', 'departamento', 'piezas_bulto', 'fecha_oferta_inicio',
    'fecha_oferta_fin', 'por_cien_descuento_oferta', 'iva', 'iva_percentage', 'contenido', 'sustancia_activa_1',
    'sustancia_activa_3', 'sustancia_activa_4', 'sustancia_activa_5', 'sustancia_activa_6', 'laboratorio_text',
    'categoria_text', 'productos_ralacionados', 'max_sale', 'temporada', 'remate', 'created_at', 'updated_at',
    'deleted_at', 'isFavorite',
];

beforeEach(function () {
    config(['farmadev.precios.incluyen_iva' => true]);
    $this->sucursal = Sucursal::factory()->create();
    $this->cliente = clienteAprobado($this->sucursal);
    Sanctum::actingAs($this->cliente);
});

it('lista solo productos activos con precio en la sucursal del cliente', function () {
    $visible = productoEn($this->sucursal);
    productoEn(Sucursal::factory()->create());
    productoEn($this->sucursal, producto: ['activo' => false]);
    $sinPrecio = Producto::factory()->create();
    Precio::factory()->create(['producto_id' => $sinPrecio->id, 'sucursal_id' => $this->sucursal->id, 'precio' => null]);

    $this->getJson('/api/products/10')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $visible->id)
        ->assertJsonStructure(['data' => [CAMPOS_PRODUCTO], 'links', 'meta' => ['current_page', 'per_page', 'total']]);
});

it('anuncia la promoción con precios sin IVA como antes', function () {
    $producto = productoEn($this->sucursal, precio: 116);
    Promocion::factory()->create(['producto_id' => $producto->id, 'descuento' => 10, 'nombre' => 'Diez']);

    $this->getJson("/api/product/{$producto->id}")
        ->assertOk()
        ->assertJsonPath('data.data_suc.price', 90)
        ->assertJsonPath('data.data_suc.iva_amount', 14.4)
        ->assertJsonPath('data.data_suc.iva_percentage', 16)
        ->assertJsonPath('data.data_suc.promocion.old_price', 100)
        ->assertJsonPath('data.data_suc.promocion.old_price_iva', 16)
        ->assertJsonPath('data.data_suc.promocion.discount', '10% de Descuento')
        ->assertJsonPath('data.data_suc.promocion.type', 'normal')
        ->assertJsonPath('data.discount', '10% de Descuento')
        ->assertJsonPath('data.old_price', 100)
        ->assertJsonPath('data.iva', 14.4)
        ->assertJsonPath('data.isFavorite', false);
});

it('nombra las promociones de volumen y AxB como antes', function () {
    $volumen = productoEn($this->sucursal);
    Promocion::factory()->volumen(6, 15)->create(['producto_id' => $volumen->id]);
    $axb = productoEn($this->sucursal);
    Promocion::factory()->axb(3, 2)->create(['producto_id' => $axb->id]);

    $this->getJson("/api/product/{$volumen->id}")
        ->assertJsonPath('data.data_suc.promocion.type', 'volume')
        ->assertJsonPath('data.data_suc.promocion.discount', 'Por 6 Piezas 15% de Descuento')
        ->assertJsonPath('data.data_suc.promocion.min_quantity', 6);

    $this->getJson("/api/product/{$axb->id}")
        ->assertJsonPath('data.data_suc.promocion.type', 'axb')
        ->assertJsonPath('data.data_suc.promocion.discount', 'Si compra 3 solo paga 2')
        ->assertJsonPath('data.data_suc.price', 100);
});

it('busca por id, por slug con SKU y avisa si no existe', function () {
    $producto = productoEn($this->sucursal, producto: ['sku' => 'AB-123', 'slug' => 'paracetamol-500']);

    $this->getJson('/api/product/paracetamol-500')->assertOk()->assertJsonPath('data.id', $producto->id);
    $this->getJson('/api/product/paracetamol-500-mg-AB-123')->assertOk()->assertJsonPath('data.id', $producto->id);
    $this->getJson('/api/product/no-existe')
        ->assertStatus(404)
        ->assertExactJson(['msg' => 'El producto con identificador no-existe no existe.']);
});

it('filtra por categoría, promoción y precio, y ordena', function () {
    $categoria = Categoria::factory()->create();
    $barato = productoEn($this->sucursal, precio: 50);
    $caro = productoEn($this->sucursal, precio: 500);
    $caro->categorias()->attach($categoria);
    Promocion::factory()->create(['producto_id' => $barato->id]);

    $this->getJson("/api/products/10?category={$categoria->id}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $caro->id);
    $this->getJson('/api/products/10?onlyPromo=true')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $barato->id);
    $this->getJson('/api/products/10?orderBy=price&sortBy=desc')->assertJsonPath('data.0.id', $caro->id);
    $this->getJson('/api/products/10?maxPrice=100')->assertJsonCount(1, 'data');
});

it('busca con todas las palabras', function () {
    $buscado = productoEn($this->sucursal, producto: ['nombre' => 'Paracetamol infantil 120 ml']);
    productoEn($this->sucursal, producto: ['nombre' => 'Paracetamol adulto 500 mg']);

    $this->getJson('/api/products-search/paracetamol infantil/10')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $buscado->id);
});

it('da los listados de temporada, nuevos y recientes', function () {
    productoEn($this->sucursal, producto: ['temporada' => true]);
    $viejo = productoEn($this->sucursal);
    $viejo->forceFill(['created_at' => now()->subDays(40)])->saveQuietly();

    $this->getJson('/api/allproducts/productos-temporada')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/products-new/10')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/products-last-week/10')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/products-latest')->assertOk()->assertJsonCount(2, 'data');
});

it('da el listado corto sin galería', function () {
    productoEn($this->sucursal);

    $respuesta = $this->getJson('/api/allproducts/productos/20')->assertOk();

    expect($respuesta->json('data.0'))->toHaveKeys(['id', 'name', 'data_suc', 'sku', 'max_sale'])
        ->not->toHaveKey('imgs_gallery');
});

it('cuenta productos por categoría y laboratorio', function () {
    $categoria = Categoria::factory()->create();
    $producto = productoEn($this->sucursal);
    $producto->categorias()->attach($categoria);

    $this->getJson('/api/category-product')
        ->assertOk()
        ->assertJsonPath('data.0.name', $categoria->nombre)
        ->assertJsonPath('data.0.products_count', 1)
        ->assertJsonStructure(['data' => [['id', 'name', 'desc', 'img', 'products_count', 'created_at', 'updated_at']]]);

    $this->getJson('/api/laboratorios')
        ->assertOk()
        ->assertJsonStructure(['data' => [['id', 'name', 'products_count']]]);
});

it('lista las promociones vigentes de la sucursal con su producto', function () {
    $producto = productoEn($this->sucursal);
    Promocion::factory()->create(['producto_id' => $producto->id, 'jerarquia' => 1]);
    Promocion::factory()->create(['producto_id' => $producto->id, 'jerarquia' => 5, 'descuento' => 20]);
    Promocion::factory()->vencida()->create(['producto_id' => productoEn($this->sucursal)->id]);

    $this->getJson('/api/product-promociones')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.hierarchy', 5)
        ->assertJsonPath('data.0.product.id', $producto->id);
});

it('acota cuántos productos se piden por página', function () {
    productoEn($this->sucursal);

    $this->getJson('/api/products/100000')->assertOk()->assertJsonPath('meta.per_page', 200);
});
