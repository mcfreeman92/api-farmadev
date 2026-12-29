<?php

use App\Models\User;
use App\Modules\Catalogo\Categoria;
use App\Modules\Catalogo\Producto;
use App\Modules\Clientes\Cliente;
use App\Modules\Clientes\EstadoCliente;
use App\Modules\Clientes\Notificaciones\CuentaRevisada;
use App\Modules\Lealtad\Bolsa;
use App\Modules\Lealtad\EstadoCanje;
use App\Modules\Lealtad\Premio;
use App\Modules\Lealtad\PremioExistencia;
use App\Modules\Lealtad\Servicios\Monedero;
use App\Modules\Pedidos\EstadoEnvio;
use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\Pedido;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

/**
 * Usuario del panel con un rol propio: global o limitado a su sucursal.
 *
 * @param  list<string>  $permisos
 */
function usuarioPanel(array $permisos, ?Sucursal $sucursal = null): User
{
    $rol = Rol::create(['name' => 'Rol '.uniqid(), 'guard_name' => 'web', 'alcance' => $sucursal ? 'sucursal' : 'global']);
    $rol->givePermissionTo([Acceso::PANEL, ...$permisos]);
    $fabrica = User::factory()->conRol($rol);

    return ($sucursal ? $fabrica->enSucursal($sucursal) : $fabrica)->create();
}

function pedidoEn(Sucursal $sucursal, array $datos = []): Pedido
{
    return Pedido::factory()->create(['sucursal_id' => $sucursal->id, 'user_id' => clienteAprobado($sucursal)->id, ...$datos]);
}

beforeEach(function () {
    $this->norte = Sucursal::factory()->create(['nombre' => 'Norte']);
    $this->sur = Sucursal::factory()->create(['nombre' => 'Sur']);
    $this->admin = User::factory()->administrador()->create();
});

describe('pedidos', function () {
    it('lista solo los pedidos de la sucursal del usuario', function () {
        $propio = pedidoEn($this->norte);
        pedidoEn($this->sur);
        $gerente = usuarioPanel(['pedidos.ver'], $this->norte);

        $this->actingAs($gerente)->get(route('pedidos.index'))
            ->assertInertia(fn ($page) => $page->component('pedidos/index')
                ->has('pedidos.data', 1)
                ->where('pedidos.data.0.folio', $propio->folio));
    });

    it('no deja ver un pedido de otra sucursal', function () {
        $ajeno = pedidoEn($this->sur);

        $this->actingAs(usuarioPanel(['pedidos.ver'], $this->norte))
            ->get(route('pedidos.show', $ajeno))
            ->assertNotFound();
    });

    it('filtra con el selector de sucursal del administrador', function () {
        pedidoEn($this->norte);
        pedidoEn($this->sur);

        $this->actingAs($this->admin)->post(route('panel.sucursal'), ['sucursal_id' => $this->sur->id])->assertRedirect();

        $this->actingAs($this->admin)->get(route('pedidos.index'))
            ->assertInertia(fn ($page) => $page->has('pedidos.data', 1)->where('panel.sucursal', $this->sur->id));
    });

    it('cambia el estado de envío, confirma un pago y no cancela lo pagado', function () {
        $pedido = pedidoEn($this->norte);
        $enCamino = EstadoEnvio::query()->where('clave', '!=', EstadoEnvio::PENDIENTE)->orderBy('orden')->firstOrFail();

        $this->actingAs($this->admin)->patch(route('pedidos.envio', $pedido), ['estado_envio_id' => $enCamino->id])->assertRedirect();
        expect($pedido->fresh()->estado_envio_id)->toBe($enCamino->id);

        $this->actingAs($this->admin)->post(route('pedidos.pago', $pedido), ['referencia' => 'SPEI-123'])->assertRedirect();
        expect($pedido->fresh()->estadoPago->clave)->toBe(EstadoPago::PAGADO);

        $this->actingAs($this->admin)->post(route('pedidos.cancelar', $pedido), ['motivo' => 'Ya no lo quiere'])
            ->assertSessionHasErrors();
        expect($pedido->fresh()->estadoPago->clave)->toBe(EstadoPago::PAGADO);
    });

    it('cancela un pedido sin pagar', function () {
        $pedido = pedidoEn($this->norte);

        $this->actingAs($this->admin)->post(route('pedidos.cancelar', $pedido), ['motivo' => 'Duplicado'])->assertRedirect();

        expect($pedido->fresh()->estadoPago->clave)->toBe('cancelado');
    });

    it('pide permiso para confirmar pagos', function () {
        $pedido = pedidoEn($this->norte);

        $this->actingAs(usuarioPanel(['pedidos.ver', 'pedidos.editar'], $this->norte))
            ->post(route('pedidos.pago', $pedido), ['referencia' => 'X'])
            ->assertForbidden();
    });
});

describe('clientes', function () {
    it('aprueba una solicitud de acceso y avisa al cliente', function () {
        Notification::fake();
        $cliente = User::factory()->cliente()->enSucursal($this->norte)->create();
        Cliente::factory()->pendiente()->for($cliente)->create();
        $gerente = usuarioPanel(['clientes.ver', 'clientes.editar'], $this->norte);

        $this->actingAs($gerente)->get(route('clientes.index', ['estado' => 'pendiente']))
            ->assertInertia(fn ($page) => $page->has('clientes.data', 1)->where('panel.contadores.solicitudes_acceso', 1));

        $this->actingAs($gerente)->post(route('clientes.revisar', $cliente), ['decision' => 'aprobar'])->assertRedirect();

        expect($cliente->cliente->fresh()->estado)->toBe(EstadoCliente::Aprobado);
        Notification::assertSentTo($cliente, CuentaRevisada::class);
    });

    it('no deja revisar clientes de otra sucursal', function () {
        $cliente = User::factory()->cliente()->enSucursal($this->sur)->create();
        Cliente::factory()->pendiente()->for($cliente)->create();

        $this->actingAs(usuarioPanel(['clientes.ver', 'clientes.editar'], $this->norte))
            ->post(route('clientes.revisar', $cliente), ['decision' => 'aprobar'])
            ->assertNotFound();
    });
});

describe('productos', function () {
    it('crea un producto y guarda precios por sucursal', function () {
        $categoria = Categoria::factory()->create();

        $this->actingAs($this->admin)->post(route('productos.store'), [
            'sku' => 'SKU-NUEVO', 'nombre' => 'Paracetamol 500', 'iva_tasa' => '0',
            'venta_maxima_diaria' => 0, 'activo' => true, 'categorias' => [$categoria->id],
        ])->assertRedirect();

        $producto = Producto::query()->where('sku', 'SKU-NUEVO')->firstOrFail();
        expect($producto->categorias()->pluck('categorias.id')->all())->toBe([$categoria->id]);

        $this->actingAs($this->admin)->put(route('productos.precios', $producto), ['precios' => [
            ['sucursal_id' => $this->norte->id, 'precio' => '25.50', 'existencia' => 10],
        ]])->assertRedirect();

        expect((float) Precio::query()->where('producto_id', $producto->id)->where('sucursal_id', $this->norte->id)->value('precio'))->toBe(25.5);
    });

    it('un gerente solo cambia precios de su sucursal', function () {
        $producto = productoEn($this->sur, 100);

        $this->actingAs(usuarioPanel(['catalogo.ver', 'precios.editar'], $this->norte))
            ->put(route('productos.precios', $producto), ['precios' => [
                ['sucursal_id' => $this->sur->id, 'precio' => '1', 'existencia' => 0],
            ]]);

        expect((float) Precio::query()->where('producto_id', $producto->id)->where('sucursal_id', $this->sur->id)->value('precio'))->toBe(100.0);
    });

    it('muestra la vista de productos sin stock', function () {
        productoEn($this->norte, 50, 0, ['nombre' => 'Agotado']);
        productoEn($this->norte, 50, 5, ['nombre' => 'Con stock']);

        $this->actingAs($this->admin)->get(route('productos.index', ['vista' => 'sin_stock']))
            ->assertInertia(fn ($page) => $page->has('productos.data', 1)->where('productos.data.0.nombre', 'Agotado'));
    });
});

describe('promociones', function () {
    it('valida y crea una promoción por volumen', function () {
        $producto = productoEn($this->norte);
        $base = ['nombre' => 'Volumen', 'producto_id' => $producto->id, 'jerarquia' => 1, 'inicia_el' => now()->toDateString(), 'termina_el' => now()->addMonth()->toDateString()];

        $this->actingAs($this->admin)->post(route('promociones.store'), [...$base, 'tipo' => 'volumen', 'descuento' => 10])
            ->assertSessionHasErrors('cantidad_minima');

        $this->actingAs($this->admin)->post(route('promociones.store'), [...$base, 'tipo' => 'volumen', 'descuento' => 10, 'cantidad_minima' => 5])
            ->assertRedirect(route('promociones.index'));

        expect(Promocion::query()->where('nombre', 'Volumen')->exists())->toBeTrue();
    });

    it('un gerente no cambia promociones de todas las sucursales', function () {
        $promocion = Promocion::factory()->create(['sucursal_id' => null]);

        $this->actingAs(usuarioPanel(['precios.ver', 'precios.eliminar'], $this->norte))
            ->delete(route('promociones.destroy', $promocion))
            ->assertForbidden();
    });
});

describe('catálogos genéricos', function () {
    it('crea, edita y borra una categoría', function () {
        $this->actingAs($this->admin)->post(route('recursos.store', 'categorias'), ['nombre' => 'Vitaminas', 'activa' => '1'])->assertRedirect();
        $categoria = Categoria::query()->where('nombre', 'Vitaminas')->firstOrFail();

        $this->actingAs($this->admin)->post(route('recursos.update', ['categorias', $categoria->id]), ['nombre' => 'Vitaminas y minerales', 'activa' => '1'])->assertRedirect();
        expect($categoria->fresh()->nombre)->toBe('Vitaminas y minerales');

        $this->actingAs($this->admin)->delete(route('recursos.destroy', ['categorias', $categoria->id]))->assertRedirect();
        expect(Categoria::query()->find($categoria->id))->toBeNull();
    });

    it('responde 404 con un catálogo que no existe y 403 sin permiso', function () {
        $this->actingAs($this->admin)->get(route('recursos.index', 'no-existe'))->assertNotFound();
        $this->actingAs(usuarioPanel(['clientes.ver']))->get(route('recursos.index', 'categorias'))->assertForbidden();
    });
});

describe('lealtad', function () {
    it('guarda existencias de un premio y atiende un canje', function () {
        $bolsa = Bolsa::create(['tipo' => 'general', 'nombre' => 'General']);
        $premio = Premio::create(['bolsa_id' => $bolsa->id, 'nombre' => 'Termo', 'puntos' => 10]);

        $this->actingAs($this->admin)->put(route('lealtad.existencias.guardar', $premio), ['filas' => [
            ['sucursal_id' => $this->norte->id, 'existencia' => 3],
        ]])->assertRedirect();
        expect(PremioExistencia::query()->where('premio_id', $premio->id)->value('existencia'))->toBe(3);

        $cliente = clienteAprobado($this->norte);
        $monedero = app(Monedero::class);
        $monedero->ajustar($cliente, $bolsa, 50, 'Regalo');
        $canje = $monedero->canjear($cliente, $premio);

        $this->actingAs($this->admin)->get(route('lealtad.canjes'))
            ->assertInertia(fn ($page) => $page->has('canjes.data', 1)->where('canjes.data.0.siguientes.0.clave', 'aprobado'));

        $this->actingAs($this->admin)->patch(route('lealtad.canjes.estado', $canje), ['estado' => 'aprobado'])->assertRedirect();
        expect($canje->fresh()->estado)->toBe(EstadoCanje::Aprobado);

        $this->actingAs($this->admin)->patch(route('lealtad.canjes.estado', $canje), ['estado' => 'entregado'])
            ->assertSessionHas('inertia.flash_data.toast.type', 'error');
    });
});

describe('dashboard y notificaciones', function () {
    it('calcula ventas del periodo sin contar lo cancelado', function () {
        $aprobado = EstadoPago::query()->where('clave', EstadoPago::PAGADO)->value('id');
        $cancelado = EstadoPago::query()->where('clave', 'cancelado')->value('id');
        pedidoEn($this->norte, ['total' => 100, 'estado_pago_id' => $aprobado]);
        pedidoEn($this->sur, ['total' => 300, 'estado_pago_id' => $aprobado]);
        pedidoEn($this->norte, ['total' => 999, 'estado_pago_id' => $cancelado]);

        $this->actingAs($this->admin)->get(route('dashboard', ['dias' => 7]))
            ->assertInertia(fn ($page) => $page->component('dashboard')
                ->where('metricas.resumen.ventas', 400)
                ->where('metricas.resumen.pedidos', 2)
                ->where('metricas.resumen.ticket', 200)
                ->has('metricas.por_dia', 7)
                ->has('metricas.por_sucursal', 2));

        $this->actingAs(usuarioPanel(['pedidos.ver'], $this->norte))->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('metricas.resumen.ventas', 100)->where('metricas.resumen.ganancia', null));
    });

    it('no muestra métricas a quien no ve pedidos', function () {
        $this->actingAs(usuarioPanel([]))->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('metricas', null));
    });

    it('marca notificaciones como leídas', function () {
        $this->admin->notify(new CuentaRevisada(true));

        $this->actingAs($this->admin)->getJson(route('notificaciones.recientes'))->assertJsonPath('sin_leer', 1);
        $this->actingAs($this->admin)->post(route('notificaciones.leer-todas'))->assertRedirect();
        $this->actingAs($this->admin)->getJson(route('notificaciones.recientes'))->assertJsonPath('sin_leer', 0);
    });

    it('un usuario con sucursal no puede elegir otra', function () {
        $this->actingAs(usuarioPanel(['pedidos.ver'], $this->norte))
            ->post(route('panel.sucursal'), ['sucursal_id' => $this->sur->id])
            ->assertForbidden();
    });
});

describe('exportar a Excel', function () {
    it('descarga el listado con sus filtros y neutraliza fórmulas', function () {
        pedidoEn($this->norte, ['folio' => '=HYPERLINK("x")']);
        pedidoEn($this->sur);

        $respuesta = $this->actingAs($this->admin)->get(route('pedidos.index', ['exportar' => 1, 'q' => 'HYPERLINK']));
        $respuesta->assertOk()->assertDownload();
        $csv = $respuesta->streamedContent();

        expect($csv)->toStartWith("\xEF\xBB\xBF")
            ->toContain('Folio,Fecha,Cliente')
            ->toContain("'=HYPERLINK")
            ->and(substr_count(trim($csv), "\n"))->toBe(1);
    });

    it('exporta un catálogo genérico y pide el permiso de exportar', function () {
        Categoria::factory()->create(['nombre' => 'Vitaminas']);

        $csv = $this->actingAs($this->admin)->get(route('recursos.index', ['categorias', 'exportar' => 1]))->streamedContent();
        expect($csv)->toContain('Vitaminas');

        $this->actingAs(usuarioPanel(['catalogo.ver']))->get(route('recursos.index', ['categorias', 'exportar' => 1]))->assertForbidden();
    });
});

it('sube archivos y solo borra los que nadie usa', function () {
    Storage::fake('public');
    Storage::disk('public')->put('categorias/usada.png', 'x');
    Categoria::factory()->create(['imagen' => 'categorias/usada.png']);

    $this->actingAs($this->admin)->post(route('archivos.store'), ['archivo' => UploadedFile::fake()->image('nueva.png')])->assertRedirect();
    $nueva = collect(Storage::disk('public')->files('archivos'))->first();

    $this->actingAs($this->admin)->get(route('archivos.index'))
        ->assertInertia(fn ($page) => $page->has('archivos.data', 2)->where('archivos.data.0.ruta', 'categorias/usada.png')->where('archivos.data.0.en_uso', true)->where('archivos.data.1.en_uso', false));

    $this->actingAs($this->admin)->delete(route('archivos.destroy'), ['ruta' => 'categorias/usada.png'])->assertSessionHas('inertia.flash_data.toast.type', 'error');
    $this->actingAs($this->admin)->delete(route('archivos.destroy'), ['ruta' => $nueva])->assertRedirect();
    $this->actingAs($this->admin)->delete(route('archivos.destroy'), ['ruta' => '../.env'])->assertNotFound();

    expect(Storage::disk('public')->exists('categorias/usada.png'))->toBeTrue()
        ->and(Storage::disk('public')->exists($nueva))->toBeFalse();
});

it('un gerente no cambia rutas globales ni otras sucursales', function () {
    $global = App\Modules\Clientes\Ruta::create(['nombre' => 'Todas']);
    $propia = App\Modules\Clientes\Ruta::create(['nombre' => 'Norte', 'sucursal_id' => $this->norte->id]);
    $gerente = usuarioPanel(['clientes.ver', 'clientes.editar', 'sucursales.ver', 'sucursales.editar', 'sucursales.crear', 'sucursales.eliminar'], $this->norte);

    $this->actingAs($gerente)->post(route('recursos.update', ['rutas', $global->id]), ['nombre' => 'Mía', 'activa' => '1'])->assertForbidden();
    $this->actingAs($gerente)->post(route('recursos.update', ['rutas', $propia->id]), ['nombre' => 'Norte 2', 'activa' => '1'])->assertRedirect();
    expect($global->fresh()->sucursal_id)->toBeNull()->and($propia->fresh()->nombre)->toBe('Norte 2');

    $this->actingAs($gerente)->post(route('recursos.update', ['sucursales', $this->sur->id]), ['nombre' => 'Otra', 'activa' => '1'])->assertNotFound();
    $this->actingAs($gerente)->post(route('recursos.store', 'sucursales'), ['nombre' => 'Nueva', 'activa' => '1'])->assertForbidden();
    $this->actingAs($gerente)->post(route('recursos.update', ['sucursales', $this->norte->id]), ['nombre' => 'Norte centro', 'activa' => '1'])->assertRedirect();
    expect($this->norte->fresh()->nombre)->toBe('Norte centro');
});
