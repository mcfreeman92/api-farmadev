<?php

namespace App\Modules\ApiLegado\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiLegado\Recursos\DireccionRecurso;
use App\Modules\ApiLegado\Recursos\FacturacionRecurso;
use App\Modules\Clientes\DatosFacturacion;
use App\Modules\Clientes\DireccionEnvio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

/**
 * Direcciones de envío (shipping-address) y datos fiscales (billing-address).
 * Mismas rutas y mensajes que antes; ahora se validan los campos y cada
 * cliente solo ve y cambia lo suyo.
 */
final class DireccionesController extends Controller
{
    private const TIPOS = [
        'envio' => [
            'modelo' => DireccionEnvio::class,
            'recurso' => DireccionRecurso::class,
            'entrada' => DireccionRecurso::ENTRADA,
            'guardado' => 'Direccion de envio almacenada',
            'editado' => 'Direccion de envio editada',
            'eliminado' => 'Direccion de envio eliminada',
            'no_existe' => 'No se encuentra esa dirección.',
        ],
        'facturacion' => [
            'modelo' => DatosFacturacion::class,
            'recurso' => FacturacionRecurso::class,
            'entrada' => FacturacionRecurso::ENTRADA,
            'guardado' => 'Direccion   almacenada',
            'editado' => 'Direccion  editada',
            'eliminado' => 'Direccion  eliminada',
            'no_existe' => 'No se encuentran esos datos fiscales.',
        ],
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        $tipo = $this->tipo($request);
        $recurso = self::TIPOS[$tipo]['recurso'];

        return $recurso::collection($this->query($request, $tipo)->orderBy('id')->get());
    }

    public function predeterminada(Request $request): JsonResource|JsonResponse
    {
        $tipo = $this->tipo($request);
        $registro = $this->query($request, $tipo)->where('predeterminada', true)->latest('id')->first();
        $recurso = self::TIPOS[$tipo]['recurso'];

        return $registro instanceof Model ? $recurso::make($registro) : response()->json(['data' => null]);
    }

    public function store(Request $request): JsonResponse
    {
        $tipo = $this->tipo($request);
        $datos = $this->validar($request, $tipo, false);
        $usuario = $this->usuario($request);

        DB::transaction(function () use ($datos, $usuario, $tipo) {
            if ($datos['predeterminada'] ?? false) {
                $this->query(null, $tipo, $usuario)->update(['predeterminada' => false]);
            }

            self::TIPOS[$tipo]['modelo']::query()->create([...$datos, 'user_id' => $usuario->id]);
        });

        return response()->json(['msg' => self::TIPOS[$tipo]['guardado']]);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $tipo = $this->tipo($request);
        $registro = $this->query($request, $tipo)->find((int) $id);

        if (! $registro instanceof Model) {
            return response()->json(['msg' => self::TIPOS[$tipo]['no_existe']], 404);
        }

        $datos = $this->validar($request, $tipo, true);

        DB::transaction(function () use ($datos, $registro, $request, $tipo) {
            if ($datos['predeterminada'] ?? false) {
                $this->query($request, $tipo)->whereKeyNot($registro->getKey())->update(['predeterminada' => false]);
            }

            $registro->update($datos);
        });

        return response()->json(['msg' => self::TIPOS[$tipo]['editado']]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $tipo = $this->tipo($request);
        $borrados = $this->query($request, $tipo)->whereKey((int) $id)->delete();

        return $borrados > 0
            ? response()->json(['msg' => self::TIPOS[$tipo]['eliminado']])
            : response()->json(['msg' => self::TIPOS[$tipo]['no_existe']], 404);
    }

    /**
     * Valida con los nombres de antes y devuelve las columnas nuevas.
     *
     * @return array<string, mixed>
     */
    private function validar(Request $request, string $tipo, bool $parcial): array
    {
        $requerido = $parcial ? 'sometimes' : 'required';

        $reglas = $tipo === 'envio'
            ? [
                'nombre' => ['nullable', 'string', 'max:255'],
                'calle' => [$requerido, 'string', 'max:255'],
                'num_ext' => ['nullable', 'string', 'max:30'],
                'num_int' => ['nullable', 'string', 'max:30'],
                'colonia' => ['nullable', 'string', 'max:255'],
                'postal' => [$requerido, 'string', 'max:10'],
                'ciudad' => [$requerido, 'string', 'max:255'],
                'estado' => [$requerido, 'string', 'max:255'],
                'anotaciones' => ['nullable', 'string', 'max:2000'],
            ]
            : [
                'rcf' => [$parcial ? 'sometimes' : 'required_without:rfc', 'string', 'min:12', 'max:13'],
                'rfc' => ['sometimes', 'string', 'min:12', 'max:13'],
                'razon_social' => [$requerido, 'string', 'max:255'],
                'regimen_fiscal' => [$requerido, 'string', 'max:10'],
                'cfdi' => [$requerido, 'string', 'max:10'],
                'calle' => ['nullable', 'string', 'max:255'],
                'num_ext' => ['nullable', 'string', 'max:30'],
                'num_int' => ['nullable', 'string', 'max:30'],
                'colonia' => ['nullable', 'string', 'max:255'],
                'postal' => [$requerido, 'string', 'max:10'],
                'ciudad' => ['nullable', 'string', 'max:255'],
                'estado' => ['nullable', 'string', 'max:255'],
            ];

        $validados = $request->validate([...$reglas, 'predeterminada' => ['nullable', 'boolean']]);
        $datos = [];

        foreach (self::TIPOS[$tipo]['entrada'] as $legado => $columna) {
            if (array_key_exists($legado, $validados)) {
                $datos[$columna] = $validados[$legado];
            }
        }

        if (isset($datos['rfc']) && is_string($datos['rfc'])) {
            $datos['rfc'] = strtoupper($datos['rfc']);
        }

        if (array_key_exists('predeterminada', $validados)) {
            $datos['predeterminada'] = (bool) $validados['predeterminada'];
        }

        return $datos;
    }

    /**
     * @return Builder<DireccionEnvio>|Builder<DatosFacturacion>
     */
    private function query(?Request $request, string $tipo, ?User $usuario = null): Builder
    {
        $usuario ??= $this->usuario($request);

        return self::TIPOS[$tipo]['modelo']::query()
            ->where('user_id', $usuario->id)
            ->with($tipo === 'envio' ? ['user.sucursal'] : []);
    }

    /**
     * La ruta dice si es envío o facturación (ver routes/api.php).
     */
    private function tipo(Request $request): string
    {
        $tipo = $request->route('tipo');
        abort_unless(is_string($tipo) && isset(self::TIPOS[$tipo]), 404);

        return $tipo;
    }

    private function usuario(?Request $request): User
    {
        $usuario = $request?->user();
        abort_unless($usuario instanceof User, 401);

        return $usuario;
    }
}
