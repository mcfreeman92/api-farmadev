<?php

namespace App\Modules\ApiLegado\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\ApiLegado\ConsultaCatalogo;
use App\Modules\ApiLegado\Recursos\SliderRecurso;
use App\Modules\Contenido\Aviso;
use App\Modules\Contenido\BarraPromocion;
use App\Modules\Contenido\NotificacionCompra;
use App\Modules\Contenido\Slider;
use App\Modules\Pagos\MetodoPago;
use App\Modules\Pedidos\Reglas\ReglasDeCompra;
use App\Support\Archivos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Contenido del ecommerce y configuración pública, con la forma de antes.
 */
final class ContenidoController extends Controller
{
    public function slider(ConsultaCatalogo $consulta): AnonymousResourceCollection
    {
        $sliders = Slider::query()
            ->where('activo', true)
            ->where(fn (Builder $q) => $q->whereNull('inicia_en')->orWhere('inicia_en', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('termina_en')->orWhere('termina_en', '>=', now()))
            ->with(['productos' => fn ($q) => $q->where('productos.activo', true)->with($consulta->relacionesCortas())])
            ->orderBy('orden')
            ->orderBy('id')
            ->get();

        return SliderRecurso::collection($sliders);
    }

    /**
     * Aviso emergente vigente (antes "modal").
     */
    public function modal(): JsonResponse
    {
        $aviso = Aviso::query()
            ->where('activo', true)
            ->where(fn (Builder $q) => $q->whereNull('inicia_en')->orWhere('inicia_en', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('termina_en')->orWhere('termina_en', '>=', now()))
            ->latest('id')
            ->first();

        if (! $aviso instanceof Aviso) {
            return response()->json(null);
        }

        return response()->json(['data' => [
            'id' => $aviso->id,
            'link' => $aviso->enlace,
            'img' => Archivos::url($aviso->imagen),
            'status' => 1,
            'created_at' => $aviso->created_at,
            'updated_at' => $aviso->updated_at,
        ]]);
    }

    /**
     * Barra superior de promoción (antes "top-promo").
     */
    public function barraPromocion(): JsonResponse
    {
        $barra = BarraPromocion::query()->where('activa', true)->latest('id')->first();

        return response()->json(['data' => $barra instanceof BarraPromocion ? [
            'id' => $barra->id,
            'img' => Archivos::url($barra->imagen),
            'text' => $barra->texto,
            'link' => $barra->enlace,
            'counter' => $barra->cuenta_hasta?->toDateString(),
            'active' => 1,
        ] : null]);
    }

    /**
     * Mensajes de "alguien compró…" que muestra el front (antes "fake-noti").
     */
    public function notificacionesCompra(): JsonResponse
    {
        $avisos = NotificacionCompra::query()->where('activa', true)->orderBy('id')->get()
            ->map(fn (NotificacionCompra $aviso) => [
                'id' => $aviso->id,
                'produc_name' => $aviso->producto,
                'user_name' => $aviso->cliente,
                'img_product' => Archivos::url($aviso->imagen),
                'created_at' => $aviso->created_at,
                'updated_at' => $aviso->updated_at,
            ]);

        return response()->json(['data' => $avisos]);
    }

    public function metodosPago(): JsonResponse
    {
        $metodos = MetodoPago::query()->where('activo', true)->orderBy('orden')->orderBy('id')->get()
            ->map(fn (MetodoPago $metodo) => [
                'id' => $metodo->id,
                'name' => $metodo->nombre,
                'img' => Archivos::url($metodo->imagen),
                'created_at' => $metodo->created_at,
                'updated_at' => $metodo->updated_at,
            ]);

        return response()->json(['data' => $metodos]);
    }

    /**
     * Lista nombre/valor de antes (get-configuration-api). Solo datos
     * públicos del negocio; nada de llaves ni ajustes internos.
     */
    public function configuracion(ReglasDeCompra $reglas): JsonResponse
    {
        $valores = [];

        foreach ([...$this->configuracionPublica(), 'monto_minimo' => (string) $reglas->compraMinimaGeneral()] as $nombre => $valor) {
            $valores[] = ['id' => count($valores) + 1, 'name' => $nombre, 'value' => $valor];
        }

        return response()->json(['data' => $valores]);
    }

    /**
     * Forma de Dimefa (/configuracion): objeto nombre => valor.
     */
    public function configuracionDimefa(ReglasDeCompra $reglas): JsonResponse
    {
        return response()->json(['monto_minimo' => (string) $reglas->compraMinimaGeneral()]);
    }

    /**
     * @return array<string, string|null>
     */
    private function configuracionPublica(): array
    {
        $texto = fn (string $clave): ?string => is_scalar(config($clave)) ? (string) config($clave) : null;

        return [
            'nombre_empresa' => $texto('farmadev.marca.nombre'),
            'email_empresa' => $texto('farmadev.marca.correo_contacto'),
            'telefono_empresa' => $texto('farmadev.marca.telefono'),
            'whatsapp_empresa' => $texto('farmadev.marca.whatsapp'),
            'dir_empresa' => $texto('farmadev.marca.direccion'),
            'logo' => Archivos::url($texto('farmadev.marca.logo')),
        ];
    }
}
