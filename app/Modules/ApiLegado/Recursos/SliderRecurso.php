<?php

namespace App\Modules\ApiLegado\Recursos;

use App\Modules\Contenido\Slider;
use App\Support\Archivos;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Slider como SliderRes. El front de Dimefa lee "link1" y "banner"; los demás
 * leen "link" ya codificado. Lo decide el ajuste de variante de la API legado.
 *
 * @mixin Slider
 */
class SliderRecurso extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Slider $slider */
        $slider = $this->resource;
        $imagen = Archivos::url($slider->imagen);
        $productos = ProductoCortoRecurso::collection($slider->productos)->resolve($request);

        if (config('farmadev.api_legado.variante') === 'dimefa') {
            return [
                'id' => $slider->id,
                'img' => $imagen,
                'banner' => $slider->tipo,
                'link1' => $slider->enlace,
                'link2' => null,
                'link3' => null,
                'products' => $productos,
            ];
        }

        return [
            'id' => $slider->id,
            'img' => $imagen,
            'link' => urlencode((string) $slider->enlace),
            'link2' => null,
            'link3' => null,
            'type' => $slider->tipo,
            'device_type' => $slider->dispositivo->value,
            'products' => $productos,
        ];
    }
}
