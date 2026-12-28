<?php

use App\Modules\Catalogo\Producto;
use App\Modules\Precios\MotorPrecios;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use App\Modules\Precios\TipoPromocion;

function producto(float $iva = 16): Producto
{
    return new Producto(['iva_tasa' => $iva]);
}

function precio(float $monto): Precio
{
    return new Precio(['precio' => $monto]);
}

function promo(TipoPromocion $tipo, array $datos = []): Promocion
{
    return new Promocion(['tipo' => $tipo, 'descuento' => 0, 'cantidad_minima' => 1, 'jerarquia' => 1, ...$datos]);
}

function motor(bool $incluyenIva = true): MotorPrecios
{
    config(['farmadev.precios.incluyen_iva' => $incluyenIva]);

    return app(MotorPrecios::class);
}

it('sin promoción cobra el precio por la cantidad y separa el IVA', function () {
    $c = motor()->cotizar(producto(16), precio(116), 2, collect());

    expect($c->total)->toBe(232.0)
        ->and($c->iva)->toBe(32.0)
        ->and($c->subtotal)->toBe(200.0)
        ->and($c->descuento)->toBe(0.0)
        ->and($c->promocion)->toBeNull();
});

it('suma la tasa del producto cuando los precios se cargan sin IVA (regla 4)', function () {
    $c = motor(incluyenIva: false)->cotizar(producto(16), precio(100), 1, collect());

    expect($c->precioUnitarioConIva)->toBe(116.0)
        ->and($c->total)->toBe(116.0)
        ->and($c->iva)->toBe(16.0);
});

it('aplica el porcentaje de la promoción normal sobre el precio con IVA', function () {
    $c = motor()->cotizar(producto(16), precio(116), 3, collect([promo(TipoPromocion::Normal, ['descuento' => 10])]));

    expect($c->total)->toBe(313.2)
        ->and($c->descuento)->toBe(34.8)
        ->and($c->etiqueta)->toBe('10% de Descuento');
});

it('en volumen descuenta solo los grupos completos y cobra el resto a precio normal', function () {
    $volumen = promo(TipoPromocion::Volumen, ['descuento' => 10, 'cantidad_minima' => 6]);

    // 14 piezas: 12 en grupos de 6 con 10% y 2 a precio normal.
    $c = motor()->cotizar(producto(0), precio(10), 14, collect([$volumen]));

    expect($c->total)->toBe(128.0)
        ->and($c->descuento)->toBe(12.0);

    // Menos de 6 piezas: no aplica.
    expect(motor()->cotizar(producto(0), precio(10), 5, collect([$volumen]))->promocion)->toBeNull();
});

it('elige el escalón de volumen más alto que alcanza la cantidad', function () {
    $escalones = collect([
        promo(TipoPromocion::Volumen, ['descuento' => 5, 'cantidad_minima' => 6, 'jerarquia' => 2]),
        promo(TipoPromocion::Volumen, ['descuento' => 8, 'cantidad_minima' => 12, 'jerarquia' => 2]),
    ]);

    expect(motor()->cotizar(producto(0), precio(10), 12, $escalones)->total)->toBe(110.4)
        ->and(motor()->cotizar(producto(0), precio(10), 7, $escalones)->total)->toBe(67.0);
});

it('en AxB cobra Y de cada X piezas', function () {
    $c = motor()->cotizar(producto(0), precio(30), 7, collect([promo(TipoPromocion::AxB, ['piezas_lleva' => 3, 'piezas_paga' => 2, 'cantidad_minima' => 3])]));

    // 7 piezas: dos grupos de 3 pagan 4 y 1 suelta = 5 pagadas.
    expect($c->total)->toBe(150.0)
        ->and($c->descuento)->toBe(60.0)
        ->and($c->etiqueta)->toBe('Si compra 3 solo paga 2');
});

it('gana la promoción de mayor jerarquía aunque otra dé más descuento (reglas 1 a 3)', function () {
    $c = motor()->cotizar(producto(0), precio(100), 1, collect([
        promo(TipoPromocion::Normal, ['descuento' => 30, 'jerarquia' => 1]),
        promo(TipoPromocion::Normal, ['descuento' => 10, 'jerarquia' => 5]),
    ]));

    expect($c->total)->toBe(90.0);
});

it('ignora promociones vacías', function () {
    $c = motor()->cotizar(producto(0), precio(100), 1, collect([
        promo(TipoPromocion::Normal, ['descuento' => 0, 'jerarquia' => 9]),
        promo(TipoPromocion::AxB, ['piezas_lleva' => 2, 'piezas_paga' => 2, 'jerarquia' => 9]),
    ]));

    expect($c->promocion)->toBeNull()->and($c->total)->toBe(100.0);
});
