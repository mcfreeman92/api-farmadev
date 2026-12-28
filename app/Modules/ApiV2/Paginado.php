<?php

namespace App\Modules\ApiV2;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class Paginado
{
    public static function porPagina(Request $request): int
    {
        return min(100, max(1, $request->integer('por_pagina', 20)));
    }

    /**
     * @param  LengthAwarePaginator<int, mixed>  $pagina
     * @param  list<mixed>  $datos
     */
    public static function respuesta(LengthAwarePaginator $pagina, array $datos): JsonResponse
    {
        return response()->json([
            'datos' => $datos,
            'paginacion' => [
                'pagina' => $pagina->currentPage(),
                'por_pagina' => $pagina->perPage(),
                'total' => $pagina->total(),
                'paginas' => $pagina->lastPage(),
            ],
        ]);
    }
}
