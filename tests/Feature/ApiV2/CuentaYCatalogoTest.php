<?php

use App\Models\User;
use App\Modules\Catalogo\Laboratorio;
use App\Modules\Clientes\EstadoCliente;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sucursales\Sucursal;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['farmadev.precios.incluyen_iva' => true]);
    $this->sucursal = Sucursal::factory()->create();
});

it('inicia sesión con token que vence y responde errores como problem+json', function () {
    config(['sanctum.expiration' => 60]);
    $cliente = clienteAprobado($this->sucursal, ['email' => 'ana@example.com']);

    $this->postJson('/api/v2/sesiones', ['correo' => 'ana@example.com', 'contrasena' => 'mala', 'dispositivo' => 'iPhone'])
        ->assertStatus(401)
        ->assertHeader('content-type', 'application/problem+json')
        ->assertJsonPath('codigo', 'credenciales-incorrectas');

    $respuesta = $this->postJson('/api/v2/sesiones', ['correo' => 'ana@example.com', 'contrasena' => 'password', 'dispositivo' => 'iPhone'])
        ->assertCreated()
        ->assertJsonPath('usuario.id', $cliente->id)
        ->assertJsonPath('usuario.roles', ['Cliente'])
        ->assertJsonPath('usuario.cliente.estado', 'aprobado');

    expect($respuesta->json('vence_en'))->not->toBeNull();

    $this->withToken($respuesta->json('token'))->getJson('/api/v2/yo')->assertOk()->assertJsonPath('correo', 'ana@example.com');
    $this->withToken($respuesta->json('token'))->deleteJson('/api/v2/sesiones')->assertNoContent();
    expect($cliente->tokens()->count())->toBe(0);

    $this->postJson('/api/v2/sesiones', [])->assertStatus(422)->assertJsonPath('codigo', 'datos-invalidos')->assertJsonStructure(['errores' => ['correo']]);
    app('auth')->forgetGuards();
    $this->getJson('/api/v2/yo')->assertStatus(401)->assertJsonPath('codigo', 'no-autenticado');
});

it('no da sesión a registros sin aprobar', function () {
    $pendiente = clienteAprobado($this->sucursal, ['email' => 'pepe@example.com']);
    $pendiente->cliente->update(['estado' => EstadoCliente::Pendiente]);

    $this->postJson('/api/v2/sesiones', ['correo' => 'pepe@example.com', 'contrasena' => 'password', 'dispositivo' => 'web'])
        ->assertStatus(403)->assertJsonPath('codigo', 'acceso-denegado');
});

it('lista productos de la sucursal con precio, promoción y paginación', function () {
    Sanctum::actingAs(clienteAprobado($this->sucursal));
    $lab = Laboratorio::factory()->create();
    $a = productoEn($this->sucursal, precio: 116, producto: ['nombre' => 'Aspirina', 'laboratorio_id' => $lab->id]);
    Promocion::factory()->create(['producto_id' => $a->id, 'descuento' => 10]);
    productoEn($this->sucursal, precio: 50, existencia: 0, producto: ['nombre' => 'Bálsamo']);
    $sinPrecio = productoEn($this->sucursal, producto: ['nombre' => 'Sin precio']);
    Precio::where('producto_id', $sinPrecio->id)->update(['precio' => null]);
    productoEn(Sucursal::factory()->create(), producto: ['nombre' => 'De otra']);

    $this->getJson('/api/v2/productos')
        ->assertOk()
        ->assertJsonPath('paginacion.total', 2)
        ->assertJsonPath('datos.0.nombre', 'Aspirina')
        ->assertJsonPath('datos.0.precio.lista_con_iva', '116.00')
        ->assertJsonPath('datos.0.precio.final_con_iva', '104.40')
        ->assertJsonPath('datos.0.promocion.tipo', 'normal')
        ->assertJsonPath('datos.0.promocion.etiqueta', '10% de Descuento');

    $this->getJson('/api/v2/productos?disponibles=1&orden=-precio')->assertJsonPath('paginacion.total', 1);
    $this->getJson('/api/v2/productos?laboratorio='.$lab->id)->assertJsonPath('datos.0.id', $a->id)->assertJsonPath('paginacion.total', 1);
    $this->getJson('/api/v2/productos?con_promocion=true')->assertJsonPath('paginacion.total', 1);
    $this->getJson('/api/v2/productos?buscar=b%C3%A1lsa')->assertJsonPath('datos.0.nombre', 'Bálsamo');
    $this->getJson('/api/v2/productos?por_pagina=1&pagina=2')->assertJsonPath('paginacion.paginas', 2)->assertJsonCount(1, 'datos');
    $this->getJson('/api/v2/productos?orden=raro')->assertStatus(422);

    $this->getJson('/api/v2/productos/'.$a->slug)->assertOk()->assertJsonPath('id', $a->id);
    $this->getJson('/api/v2/productos/no-existe')->assertNotFound()->assertJsonPath('codigo', 'no-encontrado');
});

it('pide al vendedor elegir cliente con un problema de la v2', function () {
    $rol = Rol::create(['name' => 'Vendedor', 'guard_name' => 'web', 'alcance' => 'sucursal']);
    $rol->givePermissionTo(Acceso::OPERAR_COMO_CLIENTE);
    $vendedor = User::factory()->conRol($rol)->enSucursal($this->sucursal)->create();
    $cliente = clienteAprobado($this->sucursal);
    Sanctum::actingAs($vendedor);

    $this->getJson('/api/v2/carrito')->assertStatus(428)->assertJsonPath('codigo', 'cliente-requerido');
    $this->getJson('/api/v2/yo')->assertOk()->assertJsonPath('id', $vendedor->id);
    $this->withHeader('X-Operar-Como', (string) $cliente->id)->getJson('/api/v2/carrito')->assertOk();
    $this->withHeader('X-Operar-Como', (string) clienteAprobado()->id)->getJson('/api/v2/carrito')->assertStatus(403)->assertJsonPath('codigo', 'acceso-denegado');
});
