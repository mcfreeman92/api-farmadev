<?php

namespace App\Modules\Sistema\Marca;

use App\Http\Controllers\Controller;
use App\Modules\Sistema\Configuracion\Ajustes;
use App\Support\Archivos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as RespuestaHttp;

/**
 * Logotipo y colores del panel.
 */
final class MarcaController extends Controller
{
    private const CARPETA = 'marca';

    public function edit(): Response
    {
        Gate::authorize('configuraciones.ver');

        return Inertia::render('sistema/marca', [
            'colores' => config('farmadev.marca.colores') ?? Tema::PALETAS['Salud'],
            'propuestas' => array_map(
                fn (string $nombre, array $colores) => ['nombre' => $nombre, 'colores' => $colores],
                array_keys(Tema::PALETAS),
                Tema::PALETAS,
            ),
            'maximo' => Tema::MAXIMO,
            'puedeEditar' => Gate::allows('configuraciones.editar'),
        ]);
    }

    /**
     * Cómo quedaría repartida una paleta, para la vista previa.
     */
    public function vista(Request $request): JsonResponse
    {
        Gate::authorize('configuraciones.ver');
        $tema = new Tema($this->colores($request->validate($this->reglasDeColores())));

        return response()->json(['claro' => $tema->claro(), 'oscuro' => $tema->oscuro()]);
    }

    public function update(Request $request, Ajustes $ajustes): RespuestaHttp
    {
        Gate::authorize('configuraciones.editar');
        $datos = $request->validate([
            ...$this->reglasDeColores(),
            // Sin SVG: puede llevar código que corre al abrirlo.
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
            'quitar_logo' => ['boolean'],
        ]);

        $anterior = config('farmadev.marca.logo');
        $cambios = ['marca_colores' => $this->colores($datos)];
        $archivo = $request->file('logo');

        if ($archivo !== null) {
            $cambios['marca_logo'] = $archivo->store(self::CARPETA, 'public');
        } elseif ($request->boolean('quitar_logo')) {
            $cambios['marca_logo'] = null;
        }

        $ajustes->guardar($cambios);

        // Solo se borra lo que subió esta pantalla, no una ruta puesta en el .env.
        if (array_key_exists('marca_logo', $cambios) && is_string($anterior) && str_starts_with($anterior, self::CARPETA.'/')) {
            Storage::disk('public')->delete($anterior);
        }

        $this->aviso('Marca guardada.');

        // Los colores van en la cabecera de la página: hay que cargarla completa.
        return Inertia::location(route('sistema.marca.edit'));
    }

    /**
     * @return array<string, mixed>
     */
    private function reglasDeColores(): array
    {
        return [
            'colores' => ['required', 'array', 'min:1', 'max:'.Tema::MAXIMO],
            'colores.*' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return list<string>
     */
    private function colores(array $datos): array
    {
        /** @var array<string> $colores */
        $colores = $datos['colores'];

        return array_values(array_map(mb_strtolower(...), $colores));
    }

    public static function logo(): ?string
    {
        $logo = config('farmadev.marca.logo');

        return Archivos::url(is_string($logo) ? $logo : null);
    }
}
