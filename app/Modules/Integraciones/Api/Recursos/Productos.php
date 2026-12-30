<?php

namespace App\Modules\Integraciones\Api\Recursos;

use App\Modules\Catalogo\Categoria;
use App\Modules\Catalogo\Laboratorio;
use App\Modules\Catalogo\PrincipioActivo;
use App\Modules\Catalogo\Producto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * El código es el SKU. Laboratorio, categorías y principios activos se mandan
 * por su código y deben existir.
 */
final class Productos extends Manejador
{
    public function columna(): string
    {
        return 'sku';
    }

    public function consulta(): Builder
    {
        return Producto::query()->with(['laboratorio:id,codigo_fabricante', 'categorias:id,codigo_externo', 'principiosActivos:id,nombre']);
    }

    public function nuevo(string $codigo): Model
    {
        return new Producto(['sku' => $codigo, 'iva_tasa' => 0, 'venta_maxima_diaria' => 0]);
    }

    public function reglas(Model $fila): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'codigo_barras' => ['nullable', 'string', 'max:60'],
            'descripcion_corta' => ['nullable', 'string', 'max:500'],
            'descripcion' => ['nullable', 'string', 'max:20000'],
            'laboratorio' => ['nullable', 'string', 'max:50', Rule::exists('laboratorios', 'codigo_fabricante')->whereNull('deleted_at')],
            'departamento' => ['nullable', 'string', 'max:100'],
            'presentacion' => ['nullable', 'string', 'max:255'],
            'piezas_por_caja' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'iva_tasa' => ['numeric', Rule::in([0, 8, 16])],
            'costo' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'venta_maxima_diaria' => ['integer', 'min:0', 'max:1000000'],
            'temporada' => ['boolean'],
            'remate' => ['boolean'],
            'caducidad' => ['nullable', 'date_format:Y-m-d'],
            'activo' => ['boolean'],
            'categorias' => ['array', 'list', 'max:50'],
            'categorias.*' => ['string', 'distinct', Rule::exists('categorias', 'codigo_externo')->whereNull('deleted_at')],
            'principios_activos' => ['array', 'list', 'max:50'],
            'principios_activos.*' => ['string', 'distinct', Rule::exists('principios_activos', 'nombre')],
        ];
    }

    public function guardar(Model $fila, array $datos): void
    {
        if (! $fila instanceof Producto) {
            throw new InvalidArgumentException('Se esperaba un producto.');
        }

        $fila->fill(Arr::except($datos, ['laboratorio', 'categorias', 'principios_activos']));

        if (array_key_exists('laboratorio', $datos)) {
            $fila->laboratorio_id = $datos['laboratorio'] === null ? null : Laboratorio::query()->where('codigo_fabricante', $datos['laboratorio'])->value('id');
        }

        if (! $fila->exists) {
            $fila->slug = $this->slug((string) $fila->nombre);
        }

        $fila->save();

        if (isset($datos['categorias'])) {
            $fila->categorias()->sync(Categoria::query()->whereIn('codigo_externo', $datos['categorias'])->pluck('id')->all());
        }

        if (isset($datos['principios_activos'])) {
            $ids = PrincipioActivo::query()->whereIn('nombre', $datos['principios_activos'])->pluck('id', 'nombre');
            $orden = [];

            foreach (array_values($datos['principios_activos']) as $i => $nombre) {
                if (isset($ids[$nombre])) {
                    $orden[$ids[$nombre]] = ['orden' => $i];
                }
            }

            $fila->principiosActivos()->sync($orden);
        }

        $fila->unsetRelations();
        $fila->load(['laboratorio:id,codigo_fabricante', 'categorias:id,codigo_externo', 'principiosActivos:id,nombre']);
    }

    /**
     * El costo se recibe pero no se devuelve: en el panel solo lo ve quien
     * tiene permiso de reportes.
     */
    public function presentar(Model $fila): array
    {
        if (! $fila instanceof Producto) {
            return [];
        }

        return [
            'codigo' => $fila->sku,
            ...$fila->only(['nombre', 'codigo_barras', 'codigo_sap', 'descripcion_corta', 'descripcion', 'departamento', 'presentacion', 'piezas_por_caja', 'venta_maxima_diaria', 'temporada', 'remate', 'activo']),
            'iva_tasa' => (float) $fila->iva_tasa,
            'caducidad' => $fila->caducidad?->toDateString(),
            'laboratorio' => $fila->laboratorio?->codigo_fabricante,
            'categorias' => $fila->categorias->pluck('codigo_externo')->filter()->values()->all(),
            'principios_activos' => $fila->principiosActivos->pluck('nombre')->all(),
            'actualizado_en' => $fila->updated_at?->toIso8601String(),
        ];
    }

    public function largoDelCodigo(): int
    {
        return 60;
    }

    private function slug(string $nombre): string
    {
        $base = Str::limit(Str::slug($nombre) ?: 'producto', 180, '');
        $slug = $base;

        for ($i = 2; Producto::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
