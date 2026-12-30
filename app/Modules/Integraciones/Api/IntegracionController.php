<?php

namespace App\Modules\Integraciones\Api;

use App\Http\Controllers\Controller;
use App\Modules\Catalogo\Producto;
use App\Modules\Integraciones\Api\Recursos\Manejador;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * API para que un sistema externo administre el catálogo. PUT crea o
 * actualiza por código y se puede repetir sin duplicar. Contrato en
 * docs/api-integracion.md.
 */
final class IntegracionController extends Controller
{
    public const MAX_LOTE = 200;

    public function estado(Request $request): JsonResponse
    {
        $llave = $this->llave($request);

        return response()->json(['llave' => $llave->nombre, 'permisos' => $llave->permisos, 'vence_en' => $llave->vence_en?->toIso8601String()]);
    }

    public function listar(Request $request, RecursoApi $recurso): JsonResponse
    {
        $this->autorizar($request, $recurso, 'leer');
        $filtros = $request->validate([
            'pagina' => ['integer', 'min:1'],
            'por_pagina' => ['integer', 'min:1', 'max:200'],
            'modificado_desde' => ['date'],
        ]);
        $manejador = $recurso->manejador();
        $pagina = $manejador->consulta()
            // Sin código, el sistema externo no tendría cómo nombrarla.
            ->whereNotNull($manejador->columna())
            ->when($filtros['modificado_desde'] ?? null, fn ($c, string $desde) => $c->where('updated_at', '>=', now()->parse($desde)->setTimezone(config('app.timezone'))))
            ->orderBy('id')
            ->paginate((int) ($filtros['por_pagina'] ?? 50), pageName: 'pagina');

        return response()->json([
            'datos' => array_map($manejador->presentar(...), $pagina->items()),
            'pagina' => $pagina->currentPage(),
            'paginas' => $pagina->lastPage(),
            'total' => $pagina->total(),
        ]);
    }

    public function mostrar(Request $request, RecursoApi $recurso, string $codigo): JsonResponse
    {
        $this->autorizar($request, $recurso, 'leer');
        $manejador = $recurso->manejador();
        $fila = $manejador->buscar($codigo);
        abort_if($fila === null, 404);

        return response()->json($manejador->presentar($fila));
    }

    public function guardar(Request $request, RecursoApi $recurso, string $codigo): JsonResponse
    {
        $this->autorizar($request, $recurso, 'escribir');
        [$fila, $creado] = $this->escribir($recurso, $recurso->manejador(), $codigo, $request->json()->all());
        $this->anotar($request, $recurso, $creado ? 'creado' : 'actualizado', [$codigo]);

        return response()->json($recurso->manejador()->presentar($fila), $creado ? 201 : 200);
    }

    public function eliminar(Request $request, RecursoApi $recurso, string $codigo): JsonResponse
    {
        $this->autorizar($request, $recurso, 'eliminar');
        $this->borrar($recurso->manejador(), $codigo);
        $this->anotar($request, $recurso, 'eliminado', [$codigo]);

        return response()->json(null, 204);
    }

    /**
     * Hasta 200 filas por petición. Cada una se guarda por separado: una mala
     * no detiene a las demás y la respuesta dice qué pasó con cada una.
     */
    public function lote(Request $request, RecursoApi $recurso): JsonResponse
    {
        $llave = $this->autorizar($request, $recurso, 'escribir');
        $filas = $request->validate([
            'filas' => ['required', 'list', 'max:'.self::MAX_LOTE],
            'filas.*' => ['required', 'array'],
        ])['filas'];
        $manejador = $recurso->manejador();
        $resultados = [];
        $hechos = [];

        foreach ($filas as $fila) {
            $codigo = is_scalar($fila['codigo'] ?? null) ? (string) $fila['codigo'] : '';
            $eliminar = ($fila['eliminar'] ?? false) === true;
            unset($fila['codigo'], $fila['eliminar']);

            try {
                if ($eliminar) {
                    abort_unless($llave->puede($recurso->value, 'eliminar'), 403, 'La llave no puede eliminar.');
                    $this->borrar($manejador, $codigo);
                    $resultado = 'eliminado';
                } else {
                    $resultado = $this->escribir($recurso, $manejador, $codigo, $fila)[1] ? 'creado' : 'actualizado';
                }

                $hechos[$resultado][] = $codigo;
                $resultados[] = ['codigo' => $codigo, 'resultado' => $resultado];
            } catch (ValidationException $error) {
                $resultados[] = ['codigo' => $codigo, 'resultado' => 'error', 'errores' => $error->errors()];
            } catch (HttpExceptionInterface $error) {
                $resultados[] = ['codigo' => $codigo, 'resultado' => 'error', 'mensaje' => $error->getMessage() ?: 'No se encontró.'];
            } catch (Throwable $error) {
                report($error);
                $resultados[] = ['codigo' => $codigo, 'resultado' => 'error', 'mensaje' => 'Error interno; intenta de nuevo.'];
            }
        }

        foreach ($hechos as $resultado => $codigos) {
            $this->anotar($request, $recurso, $resultado, $codigos);
        }

        $errores = count(array_filter($resultados, fn (array $r) => $r['resultado'] === 'error'));

        return response()->json(['correctas' => count($resultados) - $errores, 'errores' => $errores, 'resultados' => $resultados]);
    }

    /**
     * La imagen se sube como archivo: el servidor no descarga direcciones ajenas.
     */
    public function imagen(Request $request, string $codigo): JsonResponse
    {
        $this->autorizar($request, RecursoApi::Productos, 'escribir');
        $request->validate(['imagen' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']]);
        $producto = Producto::query()->where('sku', $codigo)->firstOrFail();
        $anterior = $producto->imagen;
        $ruta = $request->file('imagen')->store('productos', 'public');
        abort_if($ruta === false, 500);
        $producto->update(['imagen' => $ruta]);

        if (is_string($anterior) && $anterior !== '' && ! str_contains($anterior, '://')) {
            Storage::disk('public')->delete($anterior);
        }

        $this->anotar($request, RecursoApi::Productos, 'imagen', [$codigo]);

        return response()->json(['codigo' => $codigo, 'imagen' => Storage::disk('public')->url($ruta)]);
    }

    private function llave(Request $request): LlaveIntegracion
    {
        $llave = $request->attributes->get('llave');
        abort_unless($llave instanceof LlaveIntegracion, 401);

        return $llave;
    }

    private function autorizar(Request $request, RecursoApi $recurso, string $accion): LlaveIntegracion
    {
        abort_unless($recurso->activo() && in_array($accion, $recurso->acciones(), true), 404);
        $llave = $this->llave($request);
        abort_unless($llave->puede($recurso->value, $accion), 403, "La llave no tiene el permiso {$recurso->value}:{$accion}.");

        return $llave;
    }

    /**
     * @param  array<array-key, mixed>  $datos
     * @return array{Model, bool} la fila y si es nueva
     */
    private function escribir(RecursoApi $recurso, Manejador $manejador, string $codigo, array $datos): array
    {
        Validator::make(['codigo' => $codigo], ['codigo' => ['required', 'string', 'max:'.$manejador->largoDelCodigo()]])->validate();

        // Dos peticiones a la vez con el mismo código no lo crean dos veces.
        return Cache::lock('integracion:'.$recurso->value.':'.hash('sha256', $codigo), 30)->block(10, function () use ($manejador, $codigo, $datos) {
            $fila = $manejador->buscarParaEscribir($codigo);
            $borrada = $fila !== null && method_exists($fila, 'trashed') && $fila->trashed();
            $nueva = $fila === null || $borrada;
            $fila ??= $manejador->nuevo($codigo);
            $validos = $this->validar($manejador->reglas($fila), $datos, $fila->exists);

            try {
                DB::transaction(function () use ($manejador, $fila, $validos, $borrada) {
                    if ($borrada) {
                        $fila->setAttribute('deleted_at', null);
                    }

                    $manejador->guardar($fila, $validos);
                });
            } catch (QueryException $error) {
                report($error);

                throw new HttpException(409, 'La base no aceptó los datos: choca con otro registro o un valor está fuera de rango.', $error);
            }

            return [$fila, $nueva];
        });
    }

    /**
     * @param  array<string, list<mixed>>  $reglas
     * @param  array<array-key, mixed>  $datos
     * @return array<string, mixed>
     */
    private function validar(array $reglas, array $datos, bool $existe): array
    {
        $desconocidos = array_diff(array_map(strval(...), array_keys($datos)), array_filter(array_keys($reglas), fn (string $c) => ! str_contains($c, '.')));

        // Un campo mal escrito se avisa, en lugar de perderse en silencio.
        if ($desconocidos !== []) {
            throw ValidationException::withMessages(array_fill_keys($desconocidos, 'Este campo no existe.'));
        }

        if ($existe) {
            $reglas = array_map(fn (array $r) => ['sometimes', ...$r], $reglas);
        }

        /** @var array<string, mixed> */
        return Validator::make($datos, $reglas)->validate();
    }

    private function borrar(Manejador $manejador, string $codigo): void
    {
        $fila = $manejador->buscar($codigo);
        abort_if($fila === null, 404, 'No se encontró.');

        if (($motivo = $manejador->enUso($fila)) !== null) {
            abort(409, $motivo);
        }

        try {
            $fila->delete();
        } catch (Throwable $error) {
            throw_unless($error instanceof QueryException, $error);
            abort(409, 'No se puede eliminar porque está en uso.');
        }
    }

    /**
     * @param  list<string>  $codigos
     */
    private function anotar(Request $request, RecursoApi $recurso, string $que, array $codigos): void
    {
        activity('integraciones')
            ->withProperties(['llave' => $this->llave($request)->nombre, 'recurso' => $recurso->value, 'resultado' => $que, 'codigos' => $codigos])
            ->log("API de integración: {$recurso->value} {$que}");
    }
}
