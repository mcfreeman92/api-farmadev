<?php

namespace App\Modules\Integraciones\Http;

use App\Http\Controllers\Controller;
use App\Modules\Catalogo\Categoria;
use App\Modules\Integraciones\EstadoImportacion;
use App\Modules\Integraciones\Importacion;
use App\Modules\Integraciones\Sap\CampoDestino;
use App\Modules\Integraciones\Sap\ClienteSap;
use App\Modules\Integraciones\Sap\ConfiguracionSap;
use App\Modules\Integraciones\Sap\ErrorDeSap;
use App\Modules\Integraciones\Sap\EstructuraSap;
use App\Modules\Integraciones\Sap\Mapeo;
use App\Modules\Integraciones\Sap\SincronizarCatalogo;
use App\Modules\Integraciones\Sap\SincronizarConSap;
use App\Modules\Sucursales\Sucursal;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Integraciones > SAP: conexión, equivalencias, vista previa, importar e
 * historial. Toca el catálogo de todas las sucursales, así que pide un rol
 * de alcance global.
 */
final class SapController extends Controller
{
    /** Cada cuánto puede correr sola, en minutos. */
    private const FRECUENCIAS = [0, 15, 30, 60, 120, 360, 720, 1440];

    public function __construct(
        private readonly ConfiguracionSap $configuracion,
        private readonly EstructuraSap $estructura,
    ) {}

    public function index(Request $request): Response
    {
        $this->autorizar($request, 'integraciones.ver');
        $conexion = $this->configuracion->conexion();

        return Inertia::render('integraciones/sap', [
            'conexion' => [
                'url' => $conexion['url'] ?? '',
                'base_datos' => $conexion['base_datos'] ?? '',
                'usuario' => $conexion['usuario'] ?? '',
                'contrasena_guardada' => isset($conexion['contrasena']),
                'ca_guardada' => isset($conexion['ca']),
                'ilegible' => $this->configuracion->ilegible(),
                'lista' => ClienteSap::configurado(),
            ],
            'estructura' => $this->estructura->guardada(),
            'mapeo' => $this->configuracion->mapeo()->aArreglo(),
            'cadaMinutos' => $this->configuracion->cadaMinutos(),
            'frecuencias' => self::FRECUENCIAS,
            'destinos' => array_map(fn (CampoDestino $c) => ['valor' => $c->value, 'nombre' => $c->etiqueta()], CampoDestino::cases()),
            'sucursales' => Sucursal::query()->orderBy('nombre')->get(['id', 'nombre', 'codigo_almacen']),
            'categorias' => Categoria::query()->orderBy('nombre')->get(['id', 'nombre', 'codigo_externo']),
            'importaciones' => fn () => Importacion::query()->with('usuario:id,name')->latest('id')->limit(15)->get()
                ->map($this->importacion(...)),
            'puedeEditar' => Gate::allows('integraciones.editar'),
        ]);
    }

    public function guardarConexion(Request $request): RedirectResponse
    {
        $this->autorizar($request, 'integraciones.editar');
        $datos = $request->validate([
            'url' => ['required', 'string', 'max:255', 'url:https', $this->direccionValida(...)],
            'base_datos' => ['required', 'string', 'max:100'],
            'usuario' => ['required', 'string', 'max:100'],
            'contrasena' => ['nullable', 'string', 'max:200'],
            'ca' => ['nullable', 'string', 'max:20000', $this->certificadoValido(...)],
            'quitar_ca' => ['boolean'],
        ], [], ['url' => 'dirección', 'base_datos' => 'base de datos', 'contrasena' => 'contraseña', 'ca' => 'certificado']);

        $antes = $this->configuracion->conexion();
        $url = rtrim($datos['url'], '/');
        $contrasena = (string) ($datos['contrasena'] ?? '');

        // La contraseña guardada nunca se manda a un servidor distinto al que era.
        if ($contrasena === '' && (! isset($antes['contrasena']) || ($antes['url'] ?? '') !== $url)) {
            throw ValidationException::withMessages(['contrasena' => 'Escribe la contraseña de este servidor.']);
        }

        $nueva = array_filter([
            'url' => $url,
            'base_datos' => $datos['base_datos'],
            'usuario' => $datos['usuario'],
            'contrasena' => $contrasena !== '' ? $contrasena : $antes['contrasena'],
            'ca' => $request->boolean('quitar_ca') ? '' : (trim((string) ($datos['ca'] ?? '')) ?: ($antes['ca'] ?? '')),
        ]);

        $this->configuracion->guardarConexion($nueva);

        if (($antes['url'] ?? null) !== $url || ($antes['base_datos'] ?? null) !== $datos['base_datos']) {
            $this->estructura->olvidar();
        }

        activity('integraciones')->causedBy($this->usuario($request))
            // Solo qué cambió, nunca los valores.
            ->withProperties(['campos_cambiados' => array_keys(array_diff_assoc($nueva, $antes) + array_diff_key($antes, $nueva))])
            ->log('Conexión con SAP actualizada');
        $this->aviso('Conexión guardada. Ahora lee los datos de SAP.');

        return back();
    }

    public function borrarConexion(Request $request): RedirectResponse
    {
        $this->autorizar($request, 'integraciones.editar');
        $this->configuracion->guardarConexion([]);
        $this->estructura->olvidar();
        activity('integraciones')->causedBy($this->usuario($request))->log('Conexión con SAP borrada');
        $this->aviso('Conexión con SAP borrada. El catálogo se queda como está.');

        return back();
    }

    /**
     * Prueba la conexión y lee lo necesario para armar las equivalencias.
     */
    public function leer(Request $request): RedirectResponse
    {
        $this->autorizar($request, 'integraciones.editar');

        try {
            $estructura = $this->estructura->leer();
            $this->aviso(sprintf('SAP respondió: %d campos, %d almacenes y %d grupos.', count($estructura['campos']), count($estructura['almacenes']), count($estructura['grupos'])));
        } catch (ErrorDeSap $error) {
            $this->aviso($error->getMessage(), 'error');
        }

        return back();
    }

    public function guardarMapeo(Request $request): RedirectResponse
    {
        $this->autorizar($request, 'integraciones.editar');

        $destinos = array_column(CampoDestino::cases(), 'value');
        $datos = $request->validate([
            'campos' => ['present', 'array:'.implode(',', $destinos)],
            'campos.*.campo' => ['nullable', 'string', 'regex:'.Mapeo::CAMPO_SAP],
            'campos.*.solo_vacio' => ['boolean'],
            'lista' => ['required', 'integer', 'min:1', 'max:10000'],
            'cada_minutos' => ['required', 'integer', Rule::in(self::FRECUENCIAS)],
            'almacenes' => ['present', 'list', 'max:500'],
            'almacenes.*.codigo' => ['required', 'string', 'max:50', 'distinct'],
            'almacenes.*.destino' => ['nullable', $this->destinoDe('sucursales')],
            'almacenes.*.lista' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'grupos' => ['present', 'list', 'max:2000'],
            'grupos.*.codigo' => ['required', 'string', 'max:60', 'distinct'],
            'grupos.*.destino' => ['nullable', $this->destinoDe('categorias')],
            ...array_fill_keys(
                ['precios', 'existencias', 'restar_comprometido', 'crear_productos', 'solo_grupos_ligados', 'apagar_ausentes', 'fabricantes', 'promociones'],
                ['required', 'boolean'],
            ),
        ], [
            'almacenes.*.codigo.distinct' => 'El almacén está repetido.',
            'campos.*.campo.regex' => 'Ese no es un campo de SAP válido.',
        ]);

        if (! filled(data_get($datos, 'campos.nombre.campo'))) {
            throw ValidationException::withMessages(['campos.nombre.campo' => 'Elige de dónde sale el nombre.']);
        }

        foreach (['almacenes' => 'La sucursal', 'grupos' => 'La categoría'] as $clave => $que) {
            $this->sinRepetir($datos[$clave], $clave, $que);
        }

        DB::transaction(function () use ($datos) {
            $this->ligarAlmacenes($datos['almacenes']);
            $this->ligarGrupos($datos['grupos']);
            $listas = array_column(array_filter($datos['almacenes'], fn (array $a) => filled($a['destino'] ?? null)), 'lista', 'codigo');
            $this->configuracion->guardarMapeo(Mapeo::desde([...$datos, 'listas' => $listas]), (int) $datos['cada_minutos']);
        });

        activity('integraciones')->causedBy($this->usuario($request))
            ->withProperties($this->configuracion->mapeo()->aArreglo())
            ->log('Equivalencias de SAP actualizadas');
        $this->aviso('Equivalencias guardadas.');

        return back();
    }

    /**
     * Cómo quedarían los primeros artículos con lo guardado. No cambia nada.
     */
    public function vistaPrevia(Request $request, ClienteSap $sap, SincronizarCatalogo $catalogo): RedirectResponse
    {
        $this->autorizar($request, 'integraciones.editar');
        $mapeo = $this->configuracion->mapeo();
        $filas = [];

        try {
            $traductor = $catalogo->traductor($mapeo);

            foreach ($sap->primeros('Items', 10, $catalogo->consulta($mapeo)) as $articulo) {
                if (($datos = $traductor->traducir($articulo)) !== null) {
                    $filas[] = $datos;
                }
            }
        } catch (ErrorDeSap $error) {
            $this->aviso($error->getMessage(), 'error');

            return back();
        } finally {
            $sap->cerrar();
        }

        $nombres = Sucursal::query()->pluck('nombre', 'id');
        $grupos = Categoria::query()->whereNotNull('codigo_externo')->pluck('nombre', 'codigo_externo');
        Inertia::flash('vistaPrevia', array_map(fn (array $fila) => [
            ...$fila,
            'categoria' => $grupos[$fila['grupo'] ?? ''] ?? null,
            'sucursales' => array_map(
                fn (int $id, array $valores) => ['nombre' => $nombres[$id] ?? '', ...$valores],
                array_keys($fila['sucursales']),
                $fila['sucursales'],
            ),
        ], $filas));

        return back();
    }

    public function importar(Request $request): RedirectResponse
    {
        $this->autorizar($request, 'integraciones.editar');

        if (! ClienteSap::configurado()) {
            $this->aviso('Primero guarda la conexión con SAP.', 'error');

            return back();
        }

        SincronizarConSap::dispatch((int) $this->usuario($request)->getKey());
        $this->aviso('Importación en camino. El avance aparece en el historial.');

        return back();
    }

    private function autorizar(Request $request, string $permiso): void
    {
        Gate::authorize($permiso);
        abort_unless($this->usuario($request)->tieneAlcanceGlobal(), 403);
    }

    /**
     * El panel manda la contraseña a esta dirección: solo https, sin datos de
     * acceso en ella y nunca al propio servidor.
     */
    private function direccionValida(string $atributo, mixed $valor, Closure $falla): void
    {
        $partes = parse_url((string) $valor);
        $servidor = strtolower(trim((string) ($partes['host'] ?? ''), '[]'));

        if (preg_match('#^/b1s/v\d+/?$#', $partes['path'] ?? '') !== 1 || isset($partes['query']) || isset($partes['fragment']) || isset($partes['user'])) {
            $falla('La dirección debe ser como https://servidor:50000/b1s/v1');
        } elseif ($servidor === 'localhost' || str_ends_with($servidor, '.localhost') || $servidor === '::1' || str_starts_with($servidor, 'fe80:')
            || str_starts_with($servidor, '::ffff:') || preg_match('/^(127|0|169\.254)\./', $servidor) === 1) {
            $falla('Esa dirección es del propio servidor de la tienda, no de SAP.');
        }
    }

    private function certificadoValido(string $atributo, mixed $valor, Closure $falla): void
    {
        if (is_string($valor) && trim($valor) !== '' && @openssl_x509_read($valor) === false) {
            $falla('Pega el certificado en formato PEM, desde BEGIN CERTIFICATE hasta END CERTIFICATE.');
        }
    }

    /**
     * Vacío no se importa, "crear" da de alta uno nuevo y un número lo liga
     * con el que ya existe.
     */
    private function destinoDe(string $tabla): Closure
    {
        $ids = DB::table($tabla)->when($tabla === 'categorias', fn ($q) => $q->whereNull('deleted_at'))->pluck('id')->map(strval(...))->all();

        return function (string $atributo, mixed $valor, Closure $falla) use ($ids) {
            if ($valor !== 'crear' && ! in_array((string) $valor, $ids, true)) {
                $falla('La opción elegida ya no existe.');
            }
        };
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $filas
     */
    private function sinRepetir(array $filas, string $clave, string $que): void
    {
        $vistos = [];

        foreach ($filas as $i => $fila) {
            $destino = (string) ($fila['destino'] ?? '');

            if (ctype_digit($destino) && isset($vistos[$destino])) {
                throw ValidationException::withMessages(["{$clave}.{$i}.destino" => "{$que} ya está ligada con otro código."]);
            }

            $vistos[$destino] = true;
        }
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $filas
     */
    private function ligarAlmacenes(array $filas): void
    {
        $datos = collect($this->estructura->guardada()['almacenes'] ?? [])->keyBy('codigo');
        // Primero se sueltan, para poder intercambiar códigos entre sucursales.
        Sucursal::query()->whereIn('codigo_almacen', array_column($filas, 'codigo'))->update(['codigo_almacen' => null]);

        foreach ($filas as $fila) {
            $destino = (string) ($fila['destino'] ?? '');

            if ($destino === '') {
                continue;
            }

            $sucursal = $destino === 'crear' ? new Sucursal([
                'nombre' => Str::limit((string) ($datos[$fila['codigo']]['nombre'] ?? '') ?: 'Almacén '.$fila['codigo'], 150, ''),
                'direccion' => Str::limit((string) ($datos[$fila['codigo']]['direccion'] ?? ''), 500, '') ?: null,
                'activa' => true,
            ]) : Sucursal::query()->findOrFail((int) $destino);

            $sucursal->fill(['codigo_almacen' => $fila['codigo']])->save();
        }
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $filas
     */
    private function ligarGrupos(array $filas): void
    {
        $datos = collect($this->estructura->guardada()['grupos'] ?? [])->keyBy('codigo');
        Categoria::withTrashed()->whereIn('codigo_externo', array_column($filas, 'codigo'))->update(['codigo_externo' => null]);

        foreach ($filas as $fila) {
            $destino = (string) ($fila['destino'] ?? '');

            if ($destino === '') {
                continue;
            }

            $categoria = $destino === 'crear' ? new Categoria([
                'nombre' => Str::limit((string) ($datos[$fila['codigo']]['nombre'] ?? '') ?: 'Grupo '.$fila['codigo'], 120, ''),
                'activa' => true,
            ]) : Categoria::query()->findOrFail((int) $destino);

            $categoria->fill(['codigo_externo' => $fila['codigo']])->save();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function importacion(Importacion $importacion): array
    {
        return [
            'id' => $importacion->id,
            'estado' => $importacion->estado->value,
            'estado_nombre' => $importacion->estado->etiqueta(),
            'corriendo' => $importacion->estado === EstadoImportacion::Corriendo,
            'quien' => $importacion->usuario->name ?? 'Automática',
            'cuenta' => $importacion->cuenta,
            'errores' => $importacion->errores ?? [],
            'mensaje' => $importacion->mensaje,
            'inicio' => $importacion->created_at?->toIso8601String(),
            'fin' => $importacion->termino_en?->toIso8601String(),
        ];
    }
}
