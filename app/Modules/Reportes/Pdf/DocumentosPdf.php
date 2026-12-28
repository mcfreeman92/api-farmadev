<?php

namespace App\Modules\Reportes\Pdf;

use App\Modules\Catalogo\Producto;
use App\Modules\Pedidos\Pedido;
use App\Modules\Precios\MotorPrecios;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use App\Modules\Sucursales\Sucursal;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Documento;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * PDFs del sistema: pedido en carta, ticket térmico de 80 mm, catálogo de
 * precios y catálogo de ofertas de una sucursal.
 *
 * Los importes del pedido salen de lo que se guardó al comprar. Los
 * catálogos usan el mismo motor de precios que el carrito.
 */
final class DocumentosPdf
{
    /** Máximo de productos por catálogo para no agotar la memoria. */
    public const MAXIMO_CATALOGO = 3000;

    /** 80 mm de ancho en puntos; el alto crece con los renglones. */
    private const ANCHO_TICKET = 226.77;

    public function __construct(private readonly MotorPrecios $motor) {}

    public function pedido(Pedido $pedido): Documento
    {
        return Pdf::loadView('pdf.pedido', $this->datosPedido($pedido))->setPaper('letter');
    }

    public function ticket(Pedido $pedido): Documento
    {
        $datos = $this->datosPedido($pedido);
        $alto = 240 + 30 * $datos['pedido']->lineas->count();

        return Pdf::loadView('pdf.ticket', $datos)->setPaper([0, 0, self::ANCHO_TICKET, $alto]);
    }

    public function catalogo(Sucursal $sucursal, ?int $cantidad = null): Documento
    {
        return Pdf::loadView('pdf.catalogo', [
            ...$this->marca(),
            'titulo' => 'Catálogo de productos',
            'sucursal' => $sucursal,
            'productos' => $this->filasCatalogo($sucursal, $cantidad),
        ]);
    }

    public function ofertas(Sucursal $sucursal): Documento
    {
        return Pdf::loadView('pdf.ofertas', [
            ...$this->marca(),
            'titulo' => 'Catálogo de ofertas',
            'sucursal' => $sucursal,
            'ofertas' => $this->filasOfertas($sucursal),
        ]);
    }

    /**
     * @return Collection<int, array{nombre: string, sku: string, laboratorio: string|null, precio: float, oferta: string|null}>
     */
    public function filasCatalogo(Sucursal $sucursal, ?int $cantidad = null): Collection
    {
        return $this->productos($sucursal, $cantidad)->map(function (Producto $producto) {
            /** @var Precio $precio */
            $precio = $producto->precioEnSucursal;
            $promocion = $this->motor->promocionAnunciada($producto->promociones);

            return [
                'nombre' => $producto->nombre,
                'sku' => $producto->sku,
                'laboratorio' => $producto->laboratorio?->nombre,
                'precio' => $this->motor->cotizar($producto, $precio, 1, collect())->precioUnitarioConIva,
                'oferta' => $promocion === null ? null : $this->motor->etiqueta($promocion),
            ];
        });
    }

    /**
     * Una fila por producto con oferta vigente: la promoción anunciada (la de
     * mayor jerarquía) y el precio por pieza al comprar la cantidad que pide.
     *
     * @return Collection<int, array{nombre: string, sku: string, laboratorio: string|null, precio: float, con_oferta: float, oferta: string, hasta: Carbon}>
     */
    public function filasOfertas(Sucursal $sucursal): Collection
    {
        return $this->productos($sucursal, null, soloConOferta: true)->map(function (Producto $producto) {
            /** @var Precio $precio */
            $precio = $producto->precioEnSucursal;
            /** @var Promocion $promocion */
            $promocion = $this->motor->promocionAnunciada($producto->promociones);
            $minima = max(1, $promocion->cantidad_minima ?? 1, $promocion->piezas_lleva ?? 1);
            $cotizacion = $this->motor->cotizar($producto, $precio, $minima, $producto->promociones);

            return [
                'nombre' => $producto->nombre,
                'sku' => $producto->sku,
                'laboratorio' => $producto->laboratorio?->nombre,
                'precio' => $cotizacion->precioUnitarioConIva,
                'con_oferta' => round($cotizacion->total / $minima, 2),
                'oferta' => $this->motor->etiqueta($promocion),
                'hasta' => $promocion->termina_el,
            ];
        });
    }

    /**
     * @return Collection<int, Producto>
     */
    private function productos(Sucursal $sucursal, ?int $cantidad, bool $soloConOferta = false): Collection
    {
        $limite = min(self::MAXIMO_CATALOGO, $cantidad !== null && $cantidad > 0 ? $cantidad : self::MAXIMO_CATALOGO);

        return Producto::query()
            ->select('productos.*')
            ->join('producto_sucursal as ps', function ($join) use ($sucursal) {
                $join->on('ps.producto_id', '=', 'productos.id')
                    ->where('ps.sucursal_id', $sucursal->id)
                    ->whereNotNull('ps.precio');
            })
            ->where('productos.activo', true)
            ->when($soloConOferta, fn ($q) => $q->whereHas('promociones', fn ($p) => Promocion::limitarAVigentes($p, $sucursal->id)))
            ->with([
                'laboratorio',
                'precioEnSucursal' => fn (HasOne $q) => $q->where('sucursal_id', $sucursal->id),
                'promociones' => fn (HasMany $q) => Promocion::limitarAVigentes($q, $sucursal->id),
            ])
            ->orderBy('productos.nombre')
            ->limit($limite)
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function datosPedido(Pedido $pedido): array
    {
        $pedido->loadMissing(['lineas', 'sucursal', 'user', 'estadoPago', 'estadoEnvio', 'vendedor']);

        return [...$this->marca(), 'pedido' => $pedido];
    }

    /**
     * @return array<string, mixed>
     */
    private function marca(): array
    {
        $logo = config('farmadev.marca.logo');
        $ruta = is_string($logo) && $logo !== '' && ! str_contains($logo, '://') ? public_path('storage/'.ltrim($logo, '/')) : null;

        return [
            'marca' => config('farmadev.marca'),
            'logo' => $ruta !== null && is_file($ruta) ? $ruta : null,
            'generado' => now(),
        ];
    }
}
