<?php

namespace App\Modules\Sistema\Recursos;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Archivos;
use App\Support\ExportarExcel;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Listado y formulario de los catálogos simples (CatalogoDeRecursos).
 */
final class RecursosController extends Controller
{
    public function __construct(private readonly CatalogoDeRecursos $catalogo) {}

    public function index(Request $request, string $recurso): Response|StreamedResponse
    {
        $definicion = $this->recurso($recurso, 'ver');
        $usuario = $this->usuario($request);
        $q = trim($request->string('q')->value());
        $columnas = array_values(array_filter($definicion->campos, fn (Campo $c) => $c->enListado));

        $consulta = $this->consulta($definicion, $usuario)
            ->when($q !== '', fn (Builder $c) => $c->where(function (Builder $w) use ($definicion, $q) {
                foreach ($definicion->busqueda as $columna) {
                    $w->orWhere($columna, 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%');
                }
            }))
            ->orderBy($definicion->orden)
            ->orderBy('id');

        if ($request->boolean('exportar')) {
            Gate::authorize($definicion->permiso('exportar'));
            $todas = array_values(array_filter($definicion->campos, fn (Campo $c) => ! in_array($c->tipo, ['imagen', 'varios', 'buscador'], true)));

            return ExportarExcel::descargar($definicion->clave, ['Id', ...array_map(fn (Campo $c) => $c->etiqueta, $todas)], $consulta, fn (Model $fila) => [
                (int) $fila->getKey(), ...array_map(fn (Campo $c) => $this->mostrar($c, $fila), $todas),
            ]);
        }

        $pagina = $consulta
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Model $fila) => [
                'id' => $fila->getKey(),
                'valores' => array_combine(
                    array_map(fn (Campo $c) => $c->nombre, $columnas),
                    array_map(fn (Campo $c) => $this->mostrar($c, $fila), $columnas),
                ),
            ]);

        return Inertia::render('recursos/index', [
            'recurso' => $this->descripcion($definicion),
            'columnas' => array_map(fn (Campo $c) => ['nombre' => $c->nombre, 'etiqueta' => $c->etiqueta, 'tipo' => $c->tipo], $columnas),
            'filas' => $pagina,
            'filtros' => ['q' => $q],
            'puede' => [
                'crear' => $this->puedeCambiar($definicion, $usuario, 'crear'),
                'editar' => $this->puedeCambiar($definicion, $usuario, 'editar'),
                'eliminar' => $this->puedeCambiar($definicion, $usuario, 'eliminar'),
                'exportar' => $usuario->can($definicion->permiso('exportar')),
            ],
        ]);
    }

    public function create(string $recurso): Response
    {
        $definicion = $this->recurso($recurso, 'crear');

        return $this->formulario($definicion, null);
    }

    public function store(Request $request, string $recurso): RedirectResponse
    {
        $definicion = $this->recurso($recurso, 'crear');
        abort_if($definicion->porSucursal && $definicion->columnaSucursal === 'id' && ! $this->usuario($request)->tieneAlcanceGlobal(), 403);
        $modelo = new ($definicion->modelo)();
        $this->guardar($request, $definicion, $modelo);

        $this->aviso($definicion->singular.' guardado.');

        return redirect()->route('recursos.index', $recurso);
    }

    public function edit(Request $request, string $recurso, string $id): Response
    {
        $definicion = $this->recurso($recurso, 'ver');

        return $this->formulario($definicion, $this->buscarFila($definicion, $this->usuario($request), $id), $this->puedeCambiar($definicion, $this->usuario($request), 'editar'));
    }

    public function update(Request $request, string $recurso, string $id): RedirectResponse
    {
        $definicion = $this->recurso($recurso, 'editar');
        $fila = $this->buscarFila($definicion, $this->usuario($request), $id);
        $this->asegurarPropia($definicion, $this->usuario($request), $fila);
        $this->guardar($request, $definicion, $fila);

        $this->aviso('Cambios guardados.');

        return redirect()->route('recursos.index', $recurso);
    }

    public function destroy(Request $request, string $recurso, string $id): RedirectResponse
    {
        $definicion = $this->recurso($recurso, 'eliminar');
        $fila = $this->buscarFila($definicion, $this->usuario($request), $id);
        abort_if($definicion->porSucursal && $definicion->columnaSucursal === 'id' && ! $this->usuario($request)->tieneAlcanceGlobal(), 403);
        $this->asegurarPropia($definicion, $this->usuario($request), $fila);

        $alternativa = $definicion->enLugarDeEliminar === null ? null : ($definicion->enLugarDeEliminar)($fila);

        if ($alternativa !== null) {
            $this->aviso($alternativa, 'warning');

            return back();
        }

        try {
            $fila->delete();
        } catch (\Throwable $error) {
            if (! $error instanceof QueryException) {
                throw $error;
            }

            $this->aviso('No se puede eliminar porque está en uso. Desactívalo en su lugar.', 'error');

            return back();
        }

        foreach ($definicion->campos as $campo) {
            if ($campo->tipo === 'imagen') {
                $this->borrarArchivo($fila->getAttribute($campo->nombre));
            }
        }

        $this->aviso($definicion->singular.' eliminado.');

        return back();
    }

    private function recurso(string $clave, string $accion): Recurso
    {
        $definicion = $this->catalogo->buscar($clave);
        abort_if($definicion === null || ! $definicion->modulo->activo(), 404);
        Gate::authorize($definicion->permiso($accion));
        abort_if($accion !== 'ver' && $definicion->soloAlcanceGlobal && request()->user()?->tieneAlcanceGlobal() !== true, 403);

        return $definicion;
    }

    private function puedeCambiar(Recurso $definicion, User $usuario, string $accion): bool
    {
        return $usuario->can($definicion->permiso($accion)) && (! $definicion->soloAlcanceGlobal || $usuario->tieneAlcanceGlobal());
    }

    /**
     * @return Builder<Model>
     */
    private function consulta(Recurso $definicion, User $usuario): Builder
    {
        /** @var Builder<Model> $consulta */
        $consulta = $definicion->modelo::query();

        if ($definicion->porSucursal && ! $usuario->tieneAlcanceGlobal()) {
            $columna = $definicion->columnaSucursal;
            $consulta->where(fn (Builder $w) => $w->whereNull($columna)->orWhere($columna, $usuario->sucursal_id));
        }

        return $consulta;
    }

    /**
     * Una fila global (sin sucursal) solo la cambia quien tiene alcance
     * global; si no, al guardarla se volvería de una sola sucursal.
     */
    private function asegurarPropia(Recurso $definicion, User $usuario, Model $fila): void
    {
        abort_if($definicion->porSucursal && ! $usuario->tieneAlcanceGlobal() && $fila->getAttribute($definicion->columnaSucursal) === null, 403);
    }

    private function buscarFila(Recurso $definicion, User $usuario, string $id): Model
    {
        return $this->consulta($definicion, $usuario)->findOrFail((int) $id);
    }

    private function formulario(Recurso $definicion, ?Model $fila, bool $editable = true): Response
    {
        $valores = [];

        foreach ($definicion->campos as $campo) {
            $valores[$campo->nombre] = $fila === null ? $this->inicial($campo) : $this->valorDeFormulario($campo, $fila);
        }

        return Inertia::render('recursos/form', [
            'recurso' => $this->descripcion($definicion),
            'campos' => array_map(fn (Campo $c) => $c->paraFormulario(), $definicion->campos),
            'id' => $fila?->getKey(),
            'valores' => $valores,
            'editable' => $editable,
        ]);
    }

    private function guardar(Request $request, Recurso $definicion, Model $fila): void
    {
        $usuario = $this->usuario($request);
        $datos = $request->validate($this->reglas($definicion, $fila));
        $archivos = [];
        $viejos = [];
        $relaciones = [];

        foreach ($definicion->campos as $campo) {
            $valor = $datos[$campo->nombre] ?? null;

            match ($campo->tipo) {
                'imagen' => $valor instanceof UploadedFile ? $archivos[$campo->nombre] = $valor : null,
                'varios', 'buscador' => $relaciones[$campo->nombre] = array_values(array_map('intval', (array) $valor)),
                'casilla' => $fila->setAttribute($campo->nombre, (bool) $valor),
                default => $fila->setAttribute($campo->nombre, $valor === null || $valor === '' ? $campo->porDefecto : $valor),
            };
        }

        if ($definicion->porSucursal && $definicion->columnaSucursal !== 'id' && ! $usuario->tieneAlcanceGlobal()) {
            $fila->setAttribute($definicion->columnaSucursal, $usuario->sucursal_id);
        }

        if ($definicion->antesDeGuardar !== null) {
            $relaciones = ($definicion->antesDeGuardar)($fila, $relaciones);
        }

        foreach ($archivos as $nombre => $archivo) {
            $viejos[] = $fila->getAttribute($nombre);
            $fila->setAttribute($nombre, Storage::disk('public')->putFile($definicion->clave, $archivo));
        }

        DB::transaction(function () use ($fila, $relaciones) {
            $fila->save();

            foreach ($relaciones as $relacion => $ids) {
                $vinculo = $fila->{$relacion}();

                if ($vinculo instanceof BelongsToMany) {
                    $vinculo->sync($ids);
                }
            }
        });

        foreach ($viejos as $viejo) {
            $this->borrarArchivo($viejo);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function reglas(Recurso $definicion, Model $fila): array
    {
        $reglas = [];

        foreach ($definicion->campos as $campo) {
            $requerido = $campo->requerido && ! ($campo->tipo === 'imagen' && filled($fila->getAttribute($campo->nombre)));
            $propias = array_map(
                fn ($regla) => is_string($regla) ? str_replace('{id}', (string) ($fila->getKey() ?? 'NULL'), $regla) : $regla,
                $campo->reglas,
            );

            if ($campo->tipo === 'select') {
                $propias[] = 'in:'.implode(',', array_column($campo->listaDeOpciones(), 'valor'));
            }

            $reglas[$campo->nombre] = [$requerido ? 'required' : 'nullable', ...$propias];

            if ($campo->tipo === 'varios') {
                $reglas[$campo->nombre.'.*'] = ['integer', 'in:'.implode(',', array_column($campo->listaDeOpciones(), 'valor'))];
            }

            if ($campo->tipo === 'buscador') {
                $reglas[$campo->nombre][] = 'max:2000';
                $reglas[$campo->nombre.'.*'] = ['integer', 'exists:'.$campo->tabla.',id'];
            }
        }

        return $reglas;
    }

    private function inicial(Campo $campo): mixed
    {
        return match ($campo->tipo) {
            'casilla' => (bool) $campo->porDefecto,
            'varios', 'buscador' => [],
            'imagen' => null,
            default => $campo->porDefecto === null ? '' : (string) $campo->porDefecto,
        };
    }

    private function valorDeFormulario(Campo $campo, Model $fila): mixed
    {
        $valor = in_array($campo->tipo, ['varios', 'buscador'], true) ? null : $fila->getAttribute($campo->nombre);

        return match ($campo->tipo) {
            'casilla' => (bool) $valor,
            'imagen' => Archivos::url(is_string($valor) ? $valor : null),
            'varios' => $fila->{$campo->nombre}()->pluck($fila->{$campo->nombre}()->getRelated()->getTable().'.id')->map(fn ($id) => (string) $id)->values()->all(),
            'buscador' => $fila->{$campo->nombre}()->get()->map(fn (Model $m) => ['id' => $m->getKey(), 'nombre' => $m->getAttribute('nombre'), 'detalle' => $m->getAttribute('sku')])->values()->all(),
            'fecha' => $valor instanceof CarbonInterface ? $valor->toDateString() : (string) ($valor ?? ''),
            'fechahora' => $valor instanceof CarbonInterface ? $valor->format('Y-m-d\TH:i') : (string) ($valor ?? ''),
            default => $valor instanceof \BackedEnum ? (string) $valor->value : (string) ($valor ?? ''),
        };
    }

    private function mostrar(Campo $campo, Model $fila): string|bool|null
    {
        $valor = $fila->getAttribute($campo->nombre);

        return match ($campo->tipo) {
            'casilla' => (bool) $valor,
            'imagen' => Archivos::url(is_string($valor) ? $valor : null),
            'select' => $this->nombreDeOpcion($campo, $valor),
            'fecha' => $valor instanceof CarbonInterface ? $valor->toDateString() : null,
            'fechahora' => $valor instanceof CarbonInterface ? $valor->toIso8601String() : null,
            default => $valor === null ? null : (string) ($valor instanceof \BackedEnum ? $valor->value : $valor),
        };
    }

    private function nombreDeOpcion(Campo $campo, mixed $valor): ?string
    {
        if ($valor === null) {
            return $campo->ninguno;
        }

        $clave = (string) ($valor instanceof \BackedEnum ? $valor->value : $valor);

        foreach ($campo->listaDeOpciones() as $opcion) {
            if ($opcion['valor'] === $clave) {
                return $opcion['nombre'];
            }
        }

        return $clave;
    }

    /**
     * @return array<string, mixed>
     */
    private function descripcion(Recurso $definicion): array
    {
        return [
            'clave' => $definicion->clave,
            'acciones' => $definicion->acciones,
            'singular' => $definicion->singular,
            'plural' => $definicion->plural,
            'descripcion' => $definicion->descripcion,
        ];
    }

    private function borrarArchivo(mixed $ruta): void
    {
        if (is_string($ruta) && $ruta !== '' && ! str_contains($ruta, '://')) {
            Storage::disk('public')->delete($ruta);
        }
    }
}
