<?php

namespace App\Modules\Asistente\Herramientas;

use App\Modules\ApiLegado\ConsultaCatalogo;
use App\Modules\ApiLegado\ContextoCliente;
use App\Modules\ApiV2\Formato;
use App\Modules\Catalogo\Producto;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Tienda: busca productos que el cliente puede comprar en su sucursal.
 */
final class BuscarEnCatalogo implements Tool
{
    public function __construct(
        private readonly ConsultaCatalogo $consulta,
        private readonly ContextoCliente $contexto,
        private readonly Formato $formato,
    ) {}

    public function description(): string
    {
        return 'Busca productos en el catálogo de la sucursal del cliente. Usa palabras clave cortas (nombre, sustancia activa, laboratorio o categoría), no frases. Regresa id, precio final con IVA, promoción y existencia.';
    }

    public function handle(Request $request): string
    {
        $texto = mb_substr(trim((string) ($request['palabras'] ?? '')), 0, 100);

        if ($texto === '') {
            return 'Escribe al menos una palabra clave.';
        }

        $consulta = Producto::query()
            ->select('productos.*')
            ->join('producto_sucursal as ps', fn ($join) => $join->on('ps.producto_id', '=', 'productos.id')
                ->where('ps.sucursal_id', $this->contexto->sucursalId())
                ->whereNotNull('ps.precio'))
            ->where('productos.activo', true)
            ->with($this->consulta->relacionesCortas());

        $productos = $this->consulta->buscar($consulta, $texto)->orderBy('productos.nombre')->limit(10)->get();

        if ($productos->isEmpty()) {
            return 'Sin resultados para "'.$texto.'". Prueba con otra palabra (por ejemplo la sustancia activa).';
        }

        return (string) json_encode($productos->map(function (Producto $p) {
            $datos = $this->formato->producto($p);

            return [
                'id' => $datos['id'],
                'nombre' => $datos['nombre'],
                'laboratorio' => $datos['laboratorio'],
                'principios_activos' => $datos['principios_activos'],
                'precio_final_con_iva' => $datos['precio']['final_con_iva'] ?? null,
                'promocion' => $datos['promocion']['etiqueta'] ?? null,
                'existencia' => $datos['existencia'],
            ];
        })->values()->all(), JSON_UNESCAPED_UNICODE);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'palabras' => $schema->string()->description('Palabras clave, por ejemplo "paracetamol 500" o "ibuprofeno infantil".')->required(),
        ];
    }
}
