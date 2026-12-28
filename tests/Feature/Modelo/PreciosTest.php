<?php

use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Promocion;
use App\Modules\Precios\TipoPromocion;
use App\Modules\Sucursales\Sucursal;

it('guarda los tres tipos de promoción', function () {
    $producto = Producto::factory()->create();

    Promocion::factory()->for($producto)->create();
    Promocion::factory()->for($producto)->volumen(6, 5)->create();
    Promocion::factory()->for($producto)->axb(3, 2)->create();

    expect($producto->promociones()->pluck('tipo')->all())
        ->toBe([TipoPromocion::Normal, TipoPromocion::Volumen, TipoPromocion::AxB]);
});

it('toma como vigentes las de la sucursal y las de todas las sucursales, dentro de fechas', function () {
    $producto = Producto::factory()->create();
    $norte = Sucursal::factory()->create();
    $sur = Sucursal::factory()->create();

    $general = Promocion::factory()->for($producto)->create(['sucursal_id' => null]);
    $delNorte = Promocion::factory()->for($producto)->create(['sucursal_id' => $norte->id]);
    Promocion::factory()->for($producto)->create(['sucursal_id' => $sur->id]);
    Promocion::factory()->for($producto)->vencida()->create(['sucursal_id' => $norte->id]);

    expect(Promocion::vigentes($norte->id)->pluck('id')->sort()->values()->all())
        ->toBe(collect([$general->id, $delNorte->id])->sort()->values()->all());
});
