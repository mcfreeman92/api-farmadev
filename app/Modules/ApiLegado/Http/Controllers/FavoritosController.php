<?php

namespace App\Modules\ApiLegado\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiLegado\ConsultaCatalogo;
use App\Modules\ApiLegado\Recursos\FavoritoRecurso;
use App\Modules\Carrito\Favorito;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

final class FavoritosController extends Controller
{
    public function __construct(private readonly ConsultaCatalogo $consulta) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return FavoritoRecurso::collection($this->favoritos($request)->get());
    }

    public function show(Request $request, string $id): FavoritoRecurso|JsonResponse
    {
        $favorito = $this->favoritos($request)->find((int) $id);

        return $favorito instanceof Favorito ? FavoritoRecurso::make($favorito) : $this->noEncontrado();
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('productos', 'id')->where('activo', true)->whereNull('deleted_at')],
        ]);

        $favorito = Favorito::query()->firstOrCreate([
            'user_id' => $this->usuario($request)->id,
            'producto_id' => (int) $datos['product_id'],
        ]);

        $favorito = $this->favoritos($request)->findOrFail($favorito->id);

        return response()->json(['msg' => 'Producto añadido a favorito', 'id' => FavoritoRecurso::make($favorito)]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $datos = $request->validate([
            'product_id' => ['required', 'integer', Rule::exists('productos', 'id')->where('activo', true)->whereNull('deleted_at')],
        ]);

        $favorito = Favorito::query()->where('user_id', $this->usuario($request)->id)->find((int) $id);

        if (! $favorito instanceof Favorito) {
            return $this->noEncontrado();
        }

        $favorito->update(['producto_id' => (int) $datos['product_id']]);

        return response()->json(['msg' => 'Producto Favorito Editado', 'id' => $favorito->id]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $borrados = Favorito::query()->where('user_id', $this->usuario($request)->id)->whereKey((int) $id)->delete();

        return $borrados > 0 ? response()->json(['msg' => 'Producto Eliminado de Favoritos']) : $this->noEncontrado();
    }

    public function destroyAll(Request $request): JsonResponse
    {
        Favorito::query()->where('user_id', $this->usuario($request)->id)->delete();

        return response()->json(['msg' => 'Productos Eliminados']);
    }

    /**
     * @return Builder<Favorito>
     */
    private function favoritos(Request $request): Builder
    {
        return Favorito::query()
            ->where('user_id', $this->usuario($request)->id)
            ->with(['producto' => fn ($q) => $q->with($this->consulta->relaciones())])
            ->orderBy('id');
    }

    private function noEncontrado(): JsonResponse
    {
        return response()->json(['msg' => 'No se encuentra ese producto en favoritos.'], 404);
    }

    private function usuario(Request $request): User
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 401);

        return $usuario;
    }
}
