<?php

namespace App\Modules\Integraciones\Api\Recursos;

use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Promocion;
use App\Modules\Precios\TipoPromocion;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Promociones creadas por la API; las del panel y las de SAP no se ven ni se
 * tocan desde aquí. Sin sucursal, aplica a todas.
 */
final class Promociones extends Manejador
{
    public function columna(): string
    {
        return 'codigo_externo';
    }

    public function consulta(): Builder
    {
        return Promocion::query()->where('origen', 'api')->with(['producto:id,sku', 'sucursal:id,codigo_almacen']);
    }

    public function nuevo(string $codigo): Model
    {
        return new Promocion(['codigo_externo' => $codigo, 'origen' => 'api', 'cantidad_minima' => 1, 'jerarquia' => 0, 'descuento' => 0]);
    }

    public function reglas(Model $fila): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'tipo' => ['required', Rule::enum(TipoPromocion::class)],
            'producto' => ['required', 'string', Rule::exists('productos', 'sku')->whereNull('deleted_at')],
            'sucursal' => ['nullable', 'string', Rule::exists('sucursales', 'codigo_almacen')],
            'descuento' => ['numeric', 'min:0', 'max:100'],
            'cantidad_minima' => ['integer', 'min:1', 'max:1000000'],
            'piezas_lleva' => ['nullable', 'integer', 'min:2', 'max:1000000'],
            'piezas_paga' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'jerarquia' => ['integer', 'min:0', 'max:1000'],
            'inicia_el' => ['required', 'date_format:Y-m-d'],
            'termina_el' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function guardar(Model $fila, array $datos): void
    {
        if (! $fila instanceof Promocion) {
            throw new InvalidArgumentException('Se esperaba una promoción.');
        }

        $fila->fill(Arr::except($datos, ['producto', 'sucursal']));

        if (isset($datos['producto'])) {
            $fila->producto_id = (int) Producto::query()->where('sku', $datos['producto'])->value('id');
        }

        if (array_key_exists('sucursal', $datos)) {
            $fila->sucursal_id = $datos['sucursal'] === null ? null : (int) Sucursal::query()->where('codigo_almacen', $datos['sucursal'])->value('id');
        }

        // Se revisa el resultado completo: un cambio puede traer solo una parte.
        $this->revisar($fila);

        if ($fila->tipo === TipoPromocion::AxB) {
            $fila->fill(['descuento' => 0, 'cantidad_minima' => 1]);
        } else {
            $fila->fill(['piezas_lleva' => null, 'piezas_paga' => null]);
        }

        if ($fila->tipo === TipoPromocion::Normal) {
            $fila->cantidad_minima = 1;
        }

        $fila->save();
        $fila->unsetRelations();
        $fila->load(['producto:id,sku', 'sucursal:id,codigo_almacen']);
    }

    public function presentar(Model $fila): array
    {
        if (! $fila instanceof Promocion) {
            return [];
        }

        return [
            'codigo' => $fila->codigo_externo,
            ...$fila->only(['nombre', 'descripcion', 'cantidad_minima', 'piezas_lleva', 'piezas_paga', 'jerarquia']),
            'tipo' => $fila->tipo->value,
            'descuento' => (float) $fila->descuento,
            'producto' => $fila->producto?->sku,
            'sucursal' => $fila->sucursal?->codigo_almacen,
            'inicia_el' => $fila->inicia_el->toDateString(),
            'termina_el' => $fila->termina_el->toDateString(),
        ];
    }

    public function largoDelCodigo(): int
    {
        return 60;
    }

    private function revisar(Promocion $promocion): void
    {
        $errores = [];

        if ($promocion->termina_el < $promocion->inicia_el) {
            $errores['termina_el'] = 'Debe ser igual o posterior a inicia_el.';
        }

        if ($promocion->tipo === TipoPromocion::AxB) {
            if (! $promocion->piezas_lleva || ! $promocion->piezas_paga || $promocion->piezas_paga >= $promocion->piezas_lleva) {
                $errores['piezas_paga'] = 'En axb hacen falta piezas_lleva y piezas_paga, y paga debe ser menor.';
            }
        } elseif ((float) $promocion->descuento <= 0) {
            $errores['descuento'] = 'Hace falta un descuento mayor que 0.';
        }

        if ($errores !== []) {
            throw ValidationException::withMessages($errores);
        }
    }
}
