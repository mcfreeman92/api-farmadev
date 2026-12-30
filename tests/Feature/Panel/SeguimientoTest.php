<?php

use App\Models\User;
use App\Modules\Carrito\CarritoAviso;
use App\Modules\Carrito\CarritoItem;
use App\Modules\Clientes\ActividadCliente;
use App\Modules\Clientes\Notificaciones\CarritoPendiente;
use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\Pedido;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->sucursal = Sucursal::factory()->create();
    $this->admin = User::factory()->administrador()->create();
    $this->pagado = EstadoPago::query()->where('clave', EstadoPago::PAGADO)->value('id');
});

it('registra la actividad del cliente y la muestra en línea', function () {
    $cliente = clienteAprobado($this->sucursal);
    $producto = productoEn($this->sucursal, 20);
    CarritoItem::create(['user_id' => $cliente->id, 'producto_id' => $producto->id, 'cantidad' => 3]);
    Sanctum::actingAs($cliente);

    $this->postJson('/api/actividad', ['plataforma' => 'android', 'pantalla' => 'Carrito'])->assertNoContent();
    $this->postJson('/api/v2/actividad', ['plataforma' => 'nave'])->assertStatus(422);

    $this->actingAs($this->admin)->get(route('seguimiento.en-linea'))
        ->assertInertia(fn ($page) => $page->has('clientes', 1)
            ->where('clientes.0.conectado', true)
            ->where('clientes.0.pantalla', 'Carrito')
            ->where('clientes.0.carrito.piezas', 3));

    ActividadCliente::query()->update(['visto_en' => now()->subMinutes(30)]);
    $this->actingAs($this->admin)->get(route('seguimiento.en-linea'))->assertInertia(fn ($page) => $page->where('clientes.0.conectado', false));
});

it('lista carritos abandonados y manda el recordatorio por correo', function () {
    Notification::fake();
    $cliente = clienteAprobado($this->sucursal);
    $reciente = clienteAprobado($this->sucursal);
    $producto = productoEn($this->sucursal, 10);
    $viejo = CarritoItem::create(['user_id' => $cliente->id, 'producto_id' => $producto->id, 'cantidad' => 2]);
    $viejo->forceFill(['updated_at' => now()->subHours(6)])->saveQuietly();
    CarritoItem::create(['user_id' => $reciente->id, 'producto_id' => $producto->id, 'cantidad' => 1]);

    $this->actingAs($this->admin)->get(route('seguimiento.carritos'))
        ->assertInertia(fn ($page) => $page->has('carritos.data', 1)->where('carritos.data.0.id', $cliente->id)->where('carritos.data.0.importe', 20));

    $this->actingAs($this->admin)->post(route('seguimiento.carritos.aviso', $cliente), ['canal' => 'correo'])->assertRedirect();

    Notification::assertSentTo($cliente, CarritoPendiente::class, fn ($n) => $n->piezas === 2);
    expect(CarritoAviso::query()->where('user_id', $cliente->id)->value('canal'))->toBe('correo');
});

it('muestra clientes que dejaron de comprar con su sugerencia', function () {
    $dormido = clienteAprobado($this->sucursal);
    $activo = clienteAprobado($this->sucursal);
    $viejo = Pedido::factory()->create(['user_id' => $dormido->id, 'sucursal_id' => $this->sucursal->id, 'estado_pago_id' => $this->pagado]);
    $viejo->forceFill(['created_at' => now()->subDays(100)])->saveQuietly();
    $viejo->lineas()->create(['producto_id' => productoEn($this->sucursal)->id, 'sku' => 'A1', 'nombre' => 'Paracetamol', 'cantidad' => 5, 'precio_unitario' => 10, 'iva_tasa' => 0, 'subtotal' => 50, 'descuento' => 0, 'iva' => 0, 'total' => 50]);
    Pedido::factory()->create(['user_id' => $activo->id, 'sucursal_id' => $this->sucursal->id, 'estado_pago_id' => $this->pagado]);

    $this->actingAs($this->admin)->get(route('seguimiento.inactivos', ['dias' => 60]))
        ->assertInertia(fn ($page) => $page->has('clientes.data', 1)
            ->where('clientes.data.0.id', $dormido->id)
            ->where('clientes.data.0.sugerencia', ['Paracetamol']));

    $this->actingAs($this->admin)->get(route('clientes.index', ['segmento' => 'en_riesgo']))
        ->assertInertia(fn ($page) => $page->has('clientes.data', 1)->where('clientes.data.0.id', $dormido->id));
});

it('muestra la cartera y la meta de quien atiende clientes con un rol editable', function () {
    $rol = Rol::create(['name' => 'Vendedor', 'guard_name' => 'web', 'alcance' => 'sucursal']);
    $rol->givePermissionTo([Acceso::PANEL, Acceso::OPERAR_COMO_CLIENTE]);
    $vendedor = User::factory()->conRol($rol)->enSucursal($this->sucursal)->create(['name' => 'Vero Vendedora']);
    $cliente = clienteAprobado($this->sucursal);
    $cliente->cliente->update(['vendedor_id' => $vendedor->id]);
    Pedido::factory()->create(['user_id' => $cliente->id, 'sucursal_id' => $this->sucursal->id, 'vendedor_id' => $vendedor->id, 'estado_pago_id' => $this->pagado, 'total' => 500]);
    $periodo = now()->format('Y-m');

    $this->actingAs($this->admin)->put(route('asistentes-compra.meta', $vendedor), ['periodo' => $periodo, 'monto' => 1000])->assertRedirect();

    $this->actingAs($this->admin)->get(route('asistentes-compra.index'))
        ->assertInertia(fn ($page) => $page->has('asistentes', 1)
            ->where('asistentes.0.clientes', 1)
            ->where('asistentes.0.gestionable', false)
            ->where('asistentes.0.ventas', 500)
            ->where('asistentes.0.avance', 50));

    $this->actingAs($this->admin)->get(route('asistentes-compra.show', $vendedor))
        ->assertInertia(fn ($page) => $page->where('clientes.0.ventas', 500)->where('asistente.meta', '1000.00'));
});
