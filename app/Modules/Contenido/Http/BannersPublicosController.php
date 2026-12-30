<?php

namespace App\Modules\Contenido\Http;

use App\Http\Controllers\Controller;
use App\Modules\Contenido\BannerLogin;
use App\Support\Archivos;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/**
 * Banners de la pantalla de acceso. Son públicos: ahí todavía no hay sesión.
 */
final class BannersPublicosController extends Controller
{
    /**
     * GET /api/login-banners, con la respuesta de Luin.
     */
    public function __invoke(): JsonResponse
    {
        $banners = BannerLogin::query()->publicables()->enOrden()->get();
        $predeterminado = $banners->firstWhere('predeterminado', true);

        return response()->json([
            'data' => $banners->where('predeterminado', false)->map(fn (BannerLogin $b) => $this->comoLuin($b))->values(),
            'default' => $predeterminado instanceof BannerLogin ? $this->comoLuin($predeterminado) : null,
        ]);
    }

    /**
     * GET /api/v2/banners-acceso
     */
    public function v2(): JsonResponse
    {
        $banners = BannerLogin::query()->publicables()->enOrden()->get();
        $predeterminado = $banners->firstWhere('predeterminado', true);

        return response()->json([
            'datos' => $banners->where('predeterminado', false)->map(fn (BannerLogin $b) => $this->comoV2($b))->values(),
            'predeterminado' => $predeterminado instanceof BannerLogin ? $this->comoV2($predeterminado) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function comoLuin(BannerLogin $b): array
    {
        $fecha = fn (?CarbonInterface $f, string $siFalta) => ($f ?? Carbon::parse($siFalta))->format('Y-m-d\TH:i:sP');

        return [
            'id' => (string) $b->id,
            'internalName' => $b->nombre_interno,
            'title' => (string) $b->titulo,
            'description' => (string) $b->descripcion,
            'tag' => $b->etiqueta ?: null,
            'desktopImage' => Archivos::url($b->imagen_escritorio),
            'mobileImage' => Archivos::url($b->imagen_movil ?: $b->imagen_escritorio),
            'startsAt' => $fecha($b->inicia_en, '2000-01-01 00:00:00'),
            'endsAt' => $fecha($b->termina_en, '2100-01-01 00:00:00'),
            'priority' => $b->prioridad,
            'active' => $b->predeterminado || $b->activo,
            'ctaText' => $b->boton_texto ?: null,
            'ctaUrl' => $b->boton_enlace ?: null,
            'textPosition' => $b->posicion_texto,
            'focalPoint' => $b->punto_focal,
            'overlay' => round((float) $b->opacidad, 2),
            'order' => $b->orden,
            'isDefault' => $b->predeterminado,
            'updatedAt' => $b->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function comoV2(BannerLogin $b): array
    {
        return [
            'id' => $b->id,
            'titulo' => (string) $b->titulo,
            'descripcion' => $b->descripcion,
            'etiqueta' => $b->etiqueta,
            'imagen_escritorio' => Archivos::url($b->imagen_escritorio),
            'imagen_movil' => Archivos::url($b->imagen_movil ?: $b->imagen_escritorio),
            'inicia_en' => $b->predeterminado ? null : $b->inicia_en?->toIso8601String(),
            'termina_en' => $b->predeterminado ? null : $b->termina_en?->toIso8601String(),
            'boton' => filled($b->boton_texto) && filled($b->boton_enlace) ? ['texto' => $b->boton_texto, 'enlace' => $b->boton_enlace] : null,
            'posicion_texto' => $b->posicion_texto,
            'punto_focal' => $b->punto_focal,
            'oscurecer' => round((float) $b->opacidad, 2),
        ];
    }
}
