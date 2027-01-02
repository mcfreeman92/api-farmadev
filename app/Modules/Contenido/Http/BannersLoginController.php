<?php

namespace App\Modules\Contenido\Http;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Contenido\BannerLogin;
use App\Support\Archivos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

/**
 * Banners de la pantalla de acceso de la tienda, como en Luin: programados,
 * ordenados por prioridad y con uno predeterminado siempre activo.
 */
final class BannersLoginController extends Controller
{
    private const CARPETA = 'banners-login';

    private const BITACORA = 'banners_login';

    public function index(Request $request): Response
    {
        Gate::authorize('contenido.ver');
        $usuario = $this->usuario($request);

        return Inertia::render('banners-login/index', [
            'banners' => BannerLogin::query()->orderByDesc('predeterminado')->enOrden()->get()->map(fn (BannerLogin $b) => [
                'id' => $b->id,
                'nombre' => $b->nombre_interno,
                'titulo' => $b->titulo,
                'imagen' => Archivos::url($b->imagen_escritorio),
                'estado' => $b->estado(),
                'activo' => $b->activo,
                'prioridad' => $b->prioridad,
                'inicia_en' => $b->inicia_en?->toIso8601String(),
                'termina_en' => $b->termina_en?->toIso8601String(),
            ])->values(),
            'historial' => Activity::query()->where('log_name', self::BITACORA)->with('causer')->latest('id')->limit(20)->get()->map(fn (Activity $a) => [
                'id' => $a->id,
                'accion' => $a->description,
                'banner' => $a->properties->get('banner'),
                'quien' => $a->causer instanceof User ? $a->causer->name : null,
                'fecha' => $a->created_at?->toIso8601String(),
            ])->values(),
            'puede' => [
                'crear' => $usuario->can('contenido.crear'),
                'editar' => $usuario->can('contenido.editar'),
                'eliminar' => $usuario->can('contenido.eliminar'),
            ],
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('contenido.crear');

        return $this->formulario(new BannerLogin([
            'prioridad' => 10, 'activo' => true, 'posicion_texto' => 'bottom-left', 'punto_focal' => '50% 50%', 'opacidad' => 0.55,
            'inicia_en' => now()->startOfMinute(), 'termina_en' => now()->addDays(30)->startOfMinute(),
        ]), true);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('contenido.crear');
        $banner = new BannerLogin(['orden' => $this->siguienteOrden()]);
        $this->guardar($request, $banner);
        $this->anotar($request, 'Creado', $banner);
        $this->aviso('Banner creado.');

        return to_route('banners-login.index');
    }

    public function edit(Request $request, BannerLogin $banner): Response
    {
        Gate::authorize('contenido.ver');

        return $this->formulario($banner, $this->usuario($request)->can('contenido.editar'));
    }

    public function update(Request $request, BannerLogin $banner): RedirectResponse
    {
        Gate::authorize('contenido.editar');
        $this->guardar($request, $banner);
        $this->anotar($request, 'Editado', $banner);
        $this->aviso('Cambios guardados.');

        return to_route('banners-login.index');
    }

    public function destroy(Request $request, BannerLogin $banner): RedirectResponse
    {
        Gate::authorize('contenido.eliminar');

        if ($banner->predeterminado) {
            $this->aviso('El banner predeterminado no se puede eliminar.', 'error');

            return back();
        }

        $imagenes = [$banner->imagen_escritorio, $banner->imagen_movil];
        $banner->delete();
        $this->borrarSinUso($imagenes);
        $this->anotar($request, 'Eliminado', $banner);
        $this->aviso('Banner eliminado.');

        return back();
    }

    public function alternar(Request $request, BannerLogin $banner): RedirectResponse
    {
        Gate::authorize('contenido.editar');

        if ($banner->predeterminado) {
            $this->aviso('El banner predeterminado siempre está activo.', 'error');

            return back();
        }

        $banner->update(['activo' => ! $banner->activo]);
        $this->anotar($request, $banner->activo ? 'Activado' : 'Desactivado', $banner);
        $this->aviso($banner->activo ? 'Banner activado.' : 'Banner desactivado.');

        return back();
    }

    /**
     * El anterior predeterminado queda como uno más, desactivado.
     */
    public function predeterminar(Request $request, BannerLogin $banner): RedirectResponse
    {
        Gate::authorize('contenido.editar');

        DB::transaction(function () use ($banner) {
            BannerLogin::query()->where('predeterminado', true)->whereKeyNot($banner->id)->update(['predeterminado' => false, 'activo' => false]);
            $banner->update(['predeterminado' => true, 'activo' => true]);
        });

        $this->anotar($request, 'Marcado como predeterminado', $banner);
        $this->aviso('Este banner se muestra cuando no hay otro vigente.');

        return back();
    }

    /**
     * Sube o baja un lugar: intercambia prioridad y orden con el vecino.
     */
    public function mover(Request $request, BannerLogin $banner): RedirectResponse
    {
        Gate::authorize('contenido.editar');
        $datos = $request->validate(['hacia' => ['required', Rule::in(['arriba', 'abajo'])]]);

        $movido = DB::transaction(function () use ($banner, $datos) {
            $lista = BannerLogin::query()->where('predeterminado', false)->enOrden()->lockForUpdate()->get()->values();
            $lugar = $lista->search(fn (BannerLogin $b) => $b->id === $banner->id);
            $vecino = $lugar === false ? null : $lista->get($lugar + ($datos['hacia'] === 'arriba' ? -1 : 1));

            if (! $vecino instanceof BannerLogin) {
                return false;
            }

            // Primero se separan los órdenes repetidos, para que el cambio siempre se note.
            $lista->each(fn (BannerLogin $b, int $i) => $b->orden = $i + 1);
            [$banner, $orden, $prioridad] = [$lista[$lugar], $vecino->orden, $vecino->prioridad];
            [$vecino->orden, $vecino->prioridad] = [$banner->orden, $banner->prioridad];
            [$banner->orden, $banner->prioridad] = [$orden, $prioridad];
            $lista->each(fn (BannerLogin $b) => $b->save());

            return true;
        });

        if ($movido) {
            $this->anotar($request, 'Reordenado', $banner);
        }

        return back();
    }

    public function duplicar(Request $request, BannerLogin $banner): RedirectResponse
    {
        Gate::authorize('contenido.crear');

        if ($banner->predeterminado) {
            $this->aviso('El banner predeterminado no se duplica.', 'error');

            return back();
        }

        $copia = $banner->replicate();
        $copia->fill(['nombre_interno' => mb_substr($banner->nombre_interno, 0, 240).' (copia)', 'activo' => false, 'orden' => $this->siguienteOrden()])->save();
        $this->anotar($request, 'Duplicado', $banner);
        $this->aviso('Banner duplicado; la copia está desactivada.');

        return back();
    }

    private function formulario(BannerLogin $banner, bool $editable): Response
    {
        return Inertia::render('banners-login/form', [
            'banner' => [
                'id' => $banner->exists ? $banner->id : null,
                'predeterminado' => $banner->predeterminado ?? false,
                'nombre_interno' => $banner->nombre_interno ?? '',
                'titulo' => $banner->titulo ?? '',
                'descripcion' => $banner->descripcion ?? '',
                'etiqueta' => $banner->etiqueta ?? '',
                'boton_texto' => $banner->boton_texto ?? '',
                'boton_enlace' => $banner->boton_enlace ?? '',
                'posicion_texto' => $banner->posicion_texto,
                'punto_focal' => $banner->punto_focal,
                'oscurecer' => (int) round((float) $banner->opacidad * 100),
                'prioridad' => $banner->prioridad,
                'activo' => $banner->activo,
                'inicia_en' => $banner->inicia_en?->format('Y-m-d\TH:i') ?? '',
                'termina_en' => $banner->termina_en?->format('Y-m-d\TH:i') ?? '',
                'imagen_escritorio' => Archivos::url($banner->imagen_escritorio ?? null),
                'imagen_movil' => Archivos::url($banner->imagen_movil ?? null),
            ],
            'posiciones' => array_map(fn (string $valor, string $nombre) => ['valor' => $valor, 'nombre' => $nombre], array_keys(BannerLogin::POSICIONES), BannerLogin::POSICIONES),
            'editable' => $editable,
        ]);
    }

    private function guardar(Request $request, BannerLogin $banner): void
    {
        $imagen = ['file', 'mimes:jpg,jpeg,png,webp,avif', 'max:2048'];
        $fechas = $banner->exists && $banner->predeterminado ? [] : [
            'inicia_en' => ['required', 'date'],
            'termina_en' => ['required', 'date', 'after:inicia_en'],
            'activo' => ['boolean'],
        ];
        $datos = $request->validate([
            'nombre_interno' => ['required', 'string', 'max:255'],
            'titulo' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'etiqueta' => ['nullable', 'string', 'max:60'],
            'boton_texto' => ['nullable', 'string', 'max:60'],
            'boton_enlace' => ['nullable', 'required_with:boton_texto', 'string', 'max:500', 'regex:/^(https:\/\/|\/(?!\/))/'],
            'prioridad' => ['required', 'integer', 'min:0', 'max:1000'],
            'posicion_texto' => ['required', Rule::in(array_keys(BannerLogin::POSICIONES))],
            'punto_focal' => ['required', 'string', 'max:30', 'regex:/^\d{1,3}% \d{1,3}%$/'],
            'oscurecer' => ['required', 'integer', 'min:0', 'max:100'],
            'imagen_escritorio' => [$banner->exists ? 'nullable' : 'required', ...$imagen, 'dimensions:min_width=1200,min_height=800'],
            'imagen_movil' => ['nullable', ...$imagen, 'dimensions:min_width=600,min_height=600'],
            'quitar_movil' => ['boolean'],
            ...$fechas,
        ], [
            'imagen_escritorio.required' => 'Carga una imagen de escritorio.',
            'imagen_escritorio.dimensions' => 'La imagen de escritorio debe medir al menos 1200×800 px.',
            'imagen_movil.dimensions' => 'La imagen de celular debe medir al menos 600×600 px.',
            '*.max.file' => 'La imagen supera 2 MB.',
            '*.mimes' => 'Formato no permitido. Usa JPG, PNG, WebP o AVIF.',
            'termina_en.after' => 'La fecha de fin debe ser posterior al inicio.',
            'boton_enlace.required_with' => 'Agrega el enlace del botón.',
            'boton_enlace.regex' => 'Usa una dirección https:// o una ruta de la tienda que empiece con /.',
            'punto_focal.regex' => 'El enfoque debe tener la forma "50% 50%".',
        ]);

        $viejas = [];
        $banner->fill([
            ...array_intersect_key($datos, array_flip(['nombre_interno', 'titulo', 'descripcion', 'etiqueta', 'boton_texto', 'boton_enlace', 'prioridad', 'posicion_texto', 'punto_focal', 'inicia_en', 'termina_en'])),
            'opacidad' => round((int) $datos['oscurecer'] / 100, 2),
            ...($fechas === [] ? [] : ['activo' => (bool) ($datos['activo'] ?? false)]),
        ]);

        if ((bool) ($datos['quitar_movil'] ?? false)) {
            $viejas[] = $banner->imagen_movil;
            $banner->imagen_movil = null;
        }

        foreach (['imagen_escritorio', 'imagen_movil'] as $campo) {
            $archivo = $datos[$campo] ?? null;

            if ($archivo instanceof UploadedFile) {
                $viejas[] = $banner->getAttribute($campo);
                $banner->setAttribute($campo, Storage::disk('public')->putFile(self::CARPETA, $archivo));
            }
        }

        $banner->save();
        $this->borrarSinUso($viejas);
    }

    /**
     * Una copia comparte las imágenes del original: solo se borran las que
     * ya no usa ningún banner.
     *
     * @param  array<int, mixed>  $rutas
     */
    private function borrarSinUso(array $rutas): void
    {
        foreach ($rutas as $ruta) {
            if (is_string($ruta) && $ruta !== '' && ! str_contains($ruta, '://')
                && ! BannerLogin::query()->where('imagen_escritorio', $ruta)->orWhere('imagen_movil', $ruta)->exists()) {
                Storage::disk('public')->delete($ruta);
            }
        }
    }

    private function siguienteOrden(): int
    {
        return (int) BannerLogin::query()->max('orden') + 1;
    }

    private function anotar(Request $request, string $accion, BannerLogin $banner): void
    {
        activity(self::BITACORA)
            ->causedBy($this->usuario($request))
            ->withProperties(['banner' => $banner->nombre_interno])
            ->log($accion);
    }
}
