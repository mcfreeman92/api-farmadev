<?php

use App\Models\User;
use App\Modules\Catalogo\Producto;
use App\Modules\Clientes\Cliente;
use App\Modules\Precios\Precio;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Unit');

/*
|--------------------------------------------------------------------------
| Ayudas para las pruebas de la API legado
|--------------------------------------------------------------------------
*/

/**
 * Cliente aprobado en una sucursal (se crea si no se da).
 */
function clienteAprobado(?Sucursal $sucursal = null, array $usuario = []): User
{
    $sucursal ??= Sucursal::factory()->create();
    $user = User::factory()->cliente()->enSucursal($sucursal)->create($usuario);
    Cliente::factory()->for($user)->create();

    return $user->fresh();
}

/**
 * Producto activo con precio y existencia en una sucursal.
 */
function productoEn(Sucursal $sucursal, float $precio = 116, int $existencia = 50, array $producto = []): Producto
{
    $nuevo = Producto::factory()->create(['iva_tasa' => 16, 'activo' => true, 'venta_maxima_diaria' => 0, ...$producto]);
    Precio::factory()->create([
        'producto_id' => $nuevo->id,
        'sucursal_id' => $sucursal->id,
        'precio' => $precio,
        'existencia' => $existencia,
    ]);

    return $nuevo;
}
