<?php

namespace App\Modules\Sistema\Archivos;

use App\Http\Controllers\Controller;
use App\Modules\Sistema\Recursos\CatalogoDeRecursos;
use App\Support\Archivos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Archivos públicos (imágenes y documentos de la tienda). Muestra si cada
 * uno está en uso y solo deja borrar los que nadie usa.
 */
final class ArchivosController extends Controller
{
    private const DISCO = 'public';

    /** Columnas fijas que guardan rutas del disco público, además de los catálogos. */
    private const COLUMNAS = [
        ['productos', 'imagen'],
        ['producto_imagenes', 'ruta'],
        ['users', 'avatar'],
    ];

    public function index(Request $request, CatalogoDeRecursos $catalogo): Response
    {
        Gate::authorize('configuraciones.ver');
        $q = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? ''));
        $enUso = $this->enUso($catalogo);

        $archivos = collect(Storage::disk(self::DISCO)->allFiles())
            ->reject(fn (string $ruta) => str_starts_with(basename($ruta), '.'))
            ->filter(fn (string $ruta) => $q === '' || str_contains(mb_strtolower($ruta), mb_strtolower($q)))
            ->sortDesc()
            ->values();

        $pagina = (int) max(1, (int) $request->query('page', '1'));
        $porPagina = 48;
        $filas = $archivos->forPage($pagina, $porPagina)->map(fn (string $ruta) => [
            'ruta' => $ruta,
            'url' => Archivos::url($ruta),
            'tamano' => Storage::disk(self::DISCO)->size($ruta),
            'fecha' => date('c', Storage::disk(self::DISCO)->lastModified($ruta)),
            'imagen' => (bool) preg_match('/\.(jpe?g|png|webp|gif|svg)$/i', $ruta),
            'en_uso' => isset($enUso[$ruta]),
        ])->values();

        return Inertia::render('archivos/index', [
            'archivos' => (new LengthAwarePaginator($filas, $archivos->count(), $porPagina, $pagina, ['path' => $request->url()]))->withQueryString(),
            'q' => $q,
            'puedeEditar' => $this->usuario($request)->can('configuraciones.editar'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('configuraciones.editar');
        $request->validate(['archivo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120']]);

        $ruta = $request->file('archivo')?->store('archivos', self::DISCO);
        activity('configuraciones')->withProperties(['ruta' => $ruta])->log('Archivo subido');
        $this->aviso('Archivo subido.');

        return back();
    }

    public function destroy(Request $request, CatalogoDeRecursos $catalogo): RedirectResponse
    {
        Gate::authorize('configuraciones.editar');
        $ruta = (string) $request->validate(['ruta' => ['required', 'string', 'max:500']])['ruta'];

        abort_if(str_contains($ruta, '..') || ! Storage::disk(self::DISCO)->exists($ruta), 404);

        if (isset($this->enUso($catalogo)[$ruta])) {
            $this->aviso('Ese archivo está en uso y no se puede borrar.', 'error');

            return back();
        }

        Storage::disk(self::DISCO)->delete($ruta);
        activity('configuraciones')->withProperties(['ruta' => $ruta])->log('Archivo borrado');
        $this->aviso('Archivo borrado.');

        return back();
    }

    /**
     * @return array<string, true>
     */
    private function enUso(CatalogoDeRecursos $catalogo): array
    {
        $columnas = self::COLUMNAS;

        foreach ($catalogo->todos() as $recurso) {
            foreach ($recurso->campos as $campo) {
                if ($campo->tipo === 'imagen') {
                    $columnas[] = [(new $recurso->modelo)->getTable(), $campo->nombre];
                }
            }
        }

        $logo = config('farmadev.marca.logo');
        $usadas = is_string($logo) ? [$logo => true] : [];

        foreach (array_unique($columnas, SORT_REGULAR) as [$tabla, $columna]) {
            if (! Schema::hasColumn($tabla, $columna)) {
                continue;
            }

            foreach (DB::table($tabla)->whereNotNull($columna)->pluck($columna) as $valor) {
                $usadas[(string) $valor] = true;
            }
        }

        return $usadas;
    }
}
