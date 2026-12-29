<?php

namespace App\Modules\ApiLegado\Recursos;

use App\Modules\ApiLegado\ContextoCliente;
use App\Modules\ApiLegado\PreciosLegado;
use App\Modules\Catalogo\Categoria;
use App\Modules\Catalogo\Laboratorio;
use App\Modules\Catalogo\Producto;
use App\Modules\Catalogo\ProductoImagen;
use App\Modules\Precios\TipoPromocion;
use App\Support\Archivos;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Producto con los nombres de campo del backend anterior (ProductRes). Junta
 * los campos de los cuatro backends; los que ya no existen salen en null.
 *
 * @mixin Producto
 */
class ProductoRecurso extends JsonResource
{
    /**
     * Completo: galería, categorías, laboratorios, relacionados y favorito.
     * Corto: lo de los listados masivos (ProductResShort).
     */
    protected bool $completo = true;

    protected bool $conRelacionados = true;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Producto $producto */
        $producto = $this->resource;
        $precios = app(PreciosLegado::class);
        $datosSucursal = $precios->datosSucursal($producto);
        $promocion = $precios->promocion($producto);
        $principios = $producto->principiosActivos->pluck('nombre')->values();

        $campos = [
            'id' => $producto->id,
            'name' => $producto->nombre,
            'short_desc' => $producto->descripcion_corta,
            'log_desc' => $producto->descripcion,
            'img_main' => Archivos::url($producto->imagen, asset('img/sin-producto.svg')),
            'status' => $producto->activo ? 1 : 0,
        ];

        if ($this->completo) {
            $campos['imgs_gallery'] = $producto->imagenes
                ->map(fn (ProductoImagen $imagen) => Archivos::url($imagen->ruta))
                ->values();
            $campos['categorys'] = $producto->categorias->map(fn (Categoria $c) => CategoriaRecurso::basico($c))->values();
        }

        $campos['data_suc'] = $datosSucursal;

        if ($this->completo) {
            $campos['laboratorios'] = $producto->laboratorio instanceof Laboratorio
                ? [LaboratorioRecurso::basico($producto->laboratorio)]
                : [];
        }

        $campos += [
            'sku' => $producto->sku,
            'codigo_barras' => $producto->codigo_barras,
            'slug' => $producto->slug,
            'temporada' => $producto->temporada ? 1 : 0,
            'remate' => $producto->remate ? 1 : 0,
            'departamento' => $producto->departamento,
            'piezas_bulto' => $producto->piezas_por_caja,
            'fecha_oferta_inicio' => $promocion?->inicia_el?->toDateString(),
            'fecha_oferta_fin' => $promocion?->termina_el?->toDateString(),
            'por_cien_descuento_oferta' => $promocion !== null && $promocion->tipo !== TipoPromocion::AxB
                ? (float) $promocion->descuento
                : null,
            'iva' => $this->completo ? ($datosSucursal['iva_amount'] ?? 0) : round((float) $producto->iva_tasa, 2),
            'iva_percentage' => round((float) $producto->iva_tasa, 2),
            'contenido' => $producto->presentacion,
            'sustancia_activa_1' => $principios->get(0),
            'sustancia_activa_3' => $principios->get(1),
            'sustancia_activa_4' => $principios->get(2),
            'sustancia_activa_5' => $principios->get(3),
            'sustancia_activa_6' => $principios->get(4),
            'laboratorio_text' => $producto->laboratorio?->nombre,
            'categoria_text' => $producto->categorias->pluck('nombre')->implode(', '),
            'max_sale' => $producto->venta_maxima_diaria,
            'created_at' => $producto->created_at,
            'updated_at' => $producto->updated_at,
            'deleted_at' => $producto->deleted_at,
        ];

        if ($this->completo && $this->conRelacionados) {
            $campos['productos_ralacionados'] = $producto->relationLoaded('relacionados')
                ? ProductoRelacionadoRecurso::collection($producto->relacionados)->resolve($request)
                : [];
        }

        if ($this->completo && isset($datosSucursal['promocion'])) {
            $campos['discount'] = $datosSucursal['promocion']['discount'];
            $campos['old_price'] = $datosSucursal['promocion']['old_price'];
        }

        if ($this->completo) {
            $campos['isFavorite'] = app(ContextoCliente::class)->esFavorito($producto->id);
        }

        return $campos;
    }
}
