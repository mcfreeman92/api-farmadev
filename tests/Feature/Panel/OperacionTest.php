<?php

use App\Models\User;
use App\Modules\Clientes\Ruta;
use App\Modules\Clientes\RutaHorario;
use App\Modules\Inventario\Movimiento;
use App\Modules\Pagos\EstadoTransaccion;
use App\Modules\Pagos\Pasarela;
use App\Modules\Pagos\RegistrarPago;
use App\Modules\Pedidos\Calificacion;
use App\Modules\Pedidos\Notificaciones\FacturaAtendida;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\SolicitudFactura;
use App\Modules\Precios\ListaPrecio;
use App\Modules\Precios\ListaPrecioProducto;
use App\Modules\Precios\Precio;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['farmadev.precios.incluyen_iva' => true]);
    $this->sucursal = Sucursal::factory()->create();
    $this->admin = User::factory()->administrador()->create();
});

describe('listas de precios', function () {
    it('usa la lista del cliente, luego la de su ruta y luego la de su sucursal', function () {
        $producto = productoEn($this->sucursal, 116);
        $deSucursal = ListaPrecio::create(['nombre' => 'Mayoreo']);
        $deRuta = ListaPrecio::create(['nombre' => 'Ruta norte']);
        ListaPrecioProducto::create(['lista_precio_id' => $deSucursal->id, 'producto_id' => $producto->id, 'precio' => 100]);
        ListaPrecioProducto::create(['lista_precio_id' => $deRuta->id, 'producto_id' => $producto->id, 'precio' => 90]);
        $this->sucursal->update(['lista_precio_id' => $deSucursal->id]);

        $cliente = clienteAprobado($this->sucursal);
        Sanctum::actingAs($cliente);
        $this->getJson('/api/v2/productos/'.$producto->slug)->assertJsonPath('precio.lista_con_iva', '100.00');

        $ruta = Ruta::create(['nombre' => 'Norte', 'lista_precio_id' => $deRuta->id]);
        $otro = clienteAprobado($this->sucursal);
        $otro->cliente->update(['ruta_id' => $ruta->id]);
        Sanctum::actingAs($otro->fresh());
        $this->getJson('/api/v2/productos/'.$producto->slug)->assertJsonPath('precio.lista_con_iva', '90.00');

        $deRuta->update(['activa' => false]);
        $tercero = clienteAprobado($this->sucursal);
        $tercero->cliente->update(['ruta_id' => $ruta->id]);
        Sanctum::actingAs($tercero->fresh());
        $this->getJson('/api/v2/productos/'.$producto->slug)->assertJsonPath('precio.lista_con_iva', '100.00');
    });

    it('administra los productos de una lista', function () {
        $producto = productoEn($this->sucursal);
        $lista = ListaPrecio::create(['nombre' => 'Especial']);

        $this->actingAs($this->admin)->put(route('listas-precios.guardar', $lista), ['producto_id' => $producto->id, 'precio' => '55.5'])->assertRedirect();
        $this->actingAs($this->admin)->get(route('listas-precios.show', $lista))
            ->assertInertia(fn ($page) => $page->component('listas-precios/show')->where('productos.data.0.precio', '55.50'));

        $fila = ListaPrecioProducto::query()->firstOrFail();
        $this->actingAs($this->admin)->delete(route('listas-precios.quitar', [$lista, $fila]))->assertRedirect();
        expect(ListaPrecioProducto::query()->count())->toBe(0);
    });
});

describe('inventario', function () {
    it('registra movimientos y muestra alertas', function () {
        $producto = productoEn($this->sucursal, 50, 10);
        Precio::query()->where('producto_id', $producto->id)->update(['existencia_minima' => 5]);

        $this->actingAs($this->admin)->post(route('inventario.mover'), [
            'producto_id' => $producto->id, 'sucursal_id' => $this->sucursal->id, 'tipo' => 'salida', 'cantidad' => 7, 'motivo' => 'Merma',
        ])->assertRedirect();

        $movimiento = Movimiento::query()->sole();
        expect($movimiento->cantidad)->toBe(-7)->and($movimiento->existencia_nueva)->toBe(3);

        $this->actingAs($this->admin)->get(route('inventario.index', ['alerta' => 'bajo']))
            ->assertInertia(fn ($page) => $page->has('filas.data', 1)->where('conteos.bajo', 1)->where('conteos.sin_stock', 0));

        $this->actingAs($this->admin)->get(route('inventario.movimientos'))
            ->assertInertia(fn ($page) => $page->where('movimientos.data.0.motivo', 'Merma'));
    });

    it('no deja mover existencias de otra sucursal', function () {
        $otra = Sucursal::factory()->create();
        $producto = productoEn($otra);
        $rol = Rol::create(['name' => 'Almacén', 'guard_name' => 'web', 'alcance' => 'sucursal']);
        $rol->givePermissionTo(['acceso.panel', 'inventario.ver', 'inventario.editar']);
        $almacen = User::factory()->conRol($rol)->enSucursal($this->sucursal)->create();

        $this->actingAs($almacen)->post(route('inventario.mover'), [
            'producto_id' => $producto->id, 'sucursal_id' => $otra->id, 'tipo' => 'ajuste', 'cantidad' => 0, 'motivo' => 'x',
        ])->assertForbidden();
    });

    it('anota el ajuste hecho desde la ficha del producto', function () {
        $producto = productoEn($this->sucursal, 50, 10);

        $this->actingAs($this->admin)->put(route('productos.precios', $producto), ['precios' => [
            ['sucursal_id' => $this->sucursal->id, 'precio' => '50', 'existencia' => 12, 'existencia_minima' => 2],
        ]]);

        expect(Movimiento::query()->sole()->cantidad)->toBe(2)
            ->and(Precio::query()->where('producto_id', $producto->id)->value('existencia_minima'))->toBe(2);
    });
});

describe('facturación y calificaciones', function () {
    it('abre la solicitud al pagar, la atiende y el cliente descarga la factura', function () {
        Storage::fake('local');
        Notification::fake();
        $cliente = clienteAprobado($this->sucursal);
        $pedido = Pedido::factory()->create(['user_id' => $cliente->id, 'sucursal_id' => $this->sucursal->id, 'tipo_comprobante' => 'factura', 'datos_facturacion' => ['rfc' => 'XAXX010101000', 'razon_social' => 'Cliente']]);

        app(RegistrarPago::class)($pedido, Pasarela::Transferencia, 'ref-1', EstadoTransaccion::Aprobado, (float) $pedido->total);
        $solicitud = SolicitudFactura::query()->sole();
        expect($solicitud->estado)->toBe('pendiente');

        $this->actingAs($this->admin)->get(route('facturacion.index'))->assertInertia(fn ($page) => $page->has('solicitudes.data', 1)->where('panel.contadores.facturas', 1));

        $this->actingAs($this->admin)->post(route('facturacion.atender', $solicitud), ['estado' => 'emitida'])->assertSessionHasErrors('pdf');
        $this->actingAs($this->admin)->post(route('facturacion.atender', $solicitud), [
            'estado' => 'emitida', 'folio_fiscal' => 'ABC-123', 'pdf' => UploadedFile::fake()->create('f.pdf', 10, 'application/pdf'),
        ])->assertRedirect();

        Notification::assertSentTo($cliente, FacturaAtendida::class);
        Sanctum::actingAs($cliente);
        $this->getJson('/api/v2/pedidos/'.$pedido->folio)->assertJsonPath('factura.estado', 'emitida')->assertJsonPath('factura.folio_fiscal', 'ABC-123');
        $this->get('/api/v2/pedidos/'.$pedido->folio.'/factura/pdf')->assertOk()->assertDownload();
        $this->get('/api/v2/pedidos/'.$pedido->folio.'/factura/xml')->assertNotFound();
    });

    it('el cliente pide factura de un pedido pagado que no la pidió', function () {
        $cliente = clienteAprobado($this->sucursal);
        $pedido = Pedido::factory()->create(['user_id' => $cliente->id, 'sucursal_id' => $this->sucursal->id, 'tipo_comprobante' => 'ticket', 'datos_facturacion' => ['rfc' => 'XAXX010101000']]);
        Sanctum::actingAs($cliente);

        $this->postJson('/api/v2/pedidos/'.$pedido->folio.'/factura')->assertStatus(422)->assertJsonPath('codigo', 'pedido-sin-pagar');

        app(RegistrarPago::class)($pedido, Pasarela::Transferencia, 'ref-2', EstadoTransaccion::Aprobado, (float) $pedido->total);
        expect(SolicitudFactura::query()->count())->toBe(0);

        $this->postJson('/api/v2/pedidos/'.$pedido->folio.'/factura', ['notas' => 'Uso G03'])->assertCreated()->assertJsonPath('factura.estado', 'pendiente');
    });

    it('el cliente califica y el panel responde', function () {
        $cliente = clienteAprobado($this->sucursal);
        $pedido = Pedido::factory()->create(['user_id' => $cliente->id, 'sucursal_id' => $this->sucursal->id]);
        Sanctum::actingAs($cliente);

        $this->putJson('/api/v2/pedidos/'.$pedido->folio.'/calificacion', ['estrellas' => 5])->assertStatus(422);

        app(RegistrarPago::class)($pedido, Pasarela::Transferencia, 'ref-3', EstadoTransaccion::Aprobado, (float) $pedido->total);
        $this->putJson('/api/v2/pedidos/'.$pedido->folio.'/calificacion', ['estrellas' => 4, 'comentario' => 'Rápido'])
            ->assertOk()->assertJsonPath('calificacion.estrellas', 4);

        $calificacion = Calificacion::query()->sole();
        $this->actingAs($this->admin)->patch(route('calificaciones.responder', $calificacion), ['respuesta' => 'Gracias'])->assertRedirect();
        $this->actingAs($this->admin)->get(route('calificaciones.index'))
            ->assertInertia(fn ($page) => $page->where('resumen.promedio', 4)->where('calificaciones.data.0.respuesta', 'Gracias'));
    });
});

it('guarda los horarios de una ruta', function () {
    $ruta = Ruta::create(['nombre' => 'Centro', 'sucursal_id' => $this->sucursal->id]);
    $dias = array_map(fn (int $d) => ['dia' => $d, 'activo' => $d <= 2, 'hora_corte' => '10:00', 'entrega_desde' => '12:00', 'entrega_hasta' => '18:00', 'nota' => null], range(1, 7));

    $this->actingAs($this->admin)->put(route('rutas.horarios.guardar', $ruta), ['dias' => $dias])->assertRedirect();

    expect(RutaHorario::query()->where('ruta_id', $ruta->id)->pluck('dia')->all())->toBe([1, 2]);
    $this->actingAs($this->admin)->get(route('rutas.horarios', $ruta))->assertInertia(fn ($page) => $page->where('dias.0.hora_corte', '10:00')->where('dias.2.activo', false));
});
