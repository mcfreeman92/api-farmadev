<?php

namespace App\Modules\Integraciones\Http;

use App\Http\Controllers\Controller;
use App\Modules\Integraciones\Api\LlaveIntegracion;
use App\Modules\Integraciones\Api\RecursoApi;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Llaves de la API de integración: crear, ver su uso y revocar.
 */
final class LlavesController extends Controller
{
    public function index(Request $request): Response
    {
        $this->autorizar($request, 'integraciones.ver');

        return Inertia::render('integraciones/llaves', [
            'llaves' => LlaveIntegracion::query()->with('creador:id,name')->latest('id')->get()->map(fn (LlaveIntegracion $l) => [
                'id' => $l->id,
                'nombre' => $l->nombre,
                'identificador' => "fdi_{$l->identificador}_…",
                'permisos' => $l->permisos,
                'ips' => $l->ips ?? [],
                'estado' => $l->revocada_en !== null ? 'revocada' : ($l->vigente() ? 'activa' : 'vencida'),
                'creador' => $l->creador?->name,
                'vence_en' => $l->vence_en?->toIso8601String(),
                'usada_en' => $l->usada_en?->toIso8601String(),
                'ultima_ip' => $l->ultima_ip,
            ]),
            'recursos' => array_map(fn (RecursoApi $r) => [
                'valor' => $r->value,
                'nombre' => $r->etiqueta(),
                'acciones' => array_values(array_filter($r->acciones(), fn (string $accion) => $this->puedeDar($request, $r, $accion))),
            ], array_values(array_filter(RecursoApi::cases(), fn (RecursoApi $r) => $r->activo()))),
            'direccion' => url('/api/integracion/v1'),
            'puedeCrear' => Gate::allows('integraciones.crear'),
            'puedeRevocar' => Gate::allows('integraciones.eliminar'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->autorizar($request, 'integraciones.crear');
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'permisos' => ['required', 'list', 'max:50'],
            'permisos.*' => ['string', 'distinct', $this->permisoValido($request)],
            'ips' => ['nullable', 'string', 'max:1000'],
            'vence_en' => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ], ['permisos.required' => 'Elige al menos un permiso.'], ['vence_en' => 'vencimiento']);

        [$llave, $texto] = LlaveIntegracion::emitir([
            'nombre' => $datos['nombre'],
            'permisos' => array_values($datos['permisos']),
            'ips' => $this->ips((string) ($datos['ips'] ?? '')),
            'user_id' => (int) $this->usuario($request)->getKey(),
            'vence_en' => isset($datos['vence_en']) ? now()->parse($datos['vence_en'])->endOfDay() : null,
        ]);

        activity('integraciones')->causedBy($this->usuario($request))
            ->withProperties(['llave' => $llave->nombre, 'identificador' => $llave->identificador, 'permisos' => $llave->permisos])
            ->log('Llave de integración creada');
        // Única vez que se ve completa.
        Inertia::flash('llaveNueva', $texto);

        return back();
    }

    public function destroy(Request $request, LlaveIntegracion $llave): RedirectResponse
    {
        $this->autorizar($request, 'integraciones.eliminar');

        if ($llave->revocada_en === null) {
            $llave->update(['revocada_en' => now()]);
            activity('integraciones')->causedBy($this->usuario($request))
                ->withProperties(['llave' => $llave->nombre, 'identificador' => $llave->identificador])
                ->log('Llave de integración revocada');
        }

        $this->aviso('Llave revocada. Ya no puede entrar.');

        return back();
    }

    private function autorizar(Request $request, string $permiso): void
    {
        Gate::authorize($permiso);
        abort_unless($this->usuario($request)->tieneAlcanceGlobal(), 403);
    }

    /**
     * Nadie da a una llave más de lo que puede hacer en el panel.
     */
    private function puedeDar(Request $request, RecursoApi $recurso, string $accion): bool
    {
        $usuario = $this->usuario($request);

        return $usuario->esAdministrador() || collect($recurso->permisosDelPanel($accion))->every(fn (string $permiso) => $usuario->can($permiso));
    }

    private function permisoValido(Request $request): Closure
    {
        return function (string $atributo, mixed $valor, Closure $falla) use ($request) {
            [$clave, $accion] = [...explode(':', (string) $valor, 2), ''];
            $recurso = RecursoApi::tryFrom($clave);

            if ($recurso === null || ! $recurso->activo() || ! in_array($accion, $recurso->acciones(), true) || ! $this->puedeDar($request, $recurso, $accion)) {
                $falla('No puedes dar ese permiso.');
            }
        };
    }

    /**
     * @return list<string>|null
     */
    private function ips(string $texto): ?array
    {
        $ips = array_values(array_unique(array_filter(preg_split('/[\s,]+/', $texto) ?: [])));

        foreach ($ips as $ip) {
            [$direccion, $mascara] = [...explode('/', $ip, 2), null];
            $esV4 = filter_var($direccion, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
            $valida = filter_var($direccion, FILTER_VALIDATE_IP) !== false
                && ($mascara === null || (ctype_digit($mascara) && (int) $mascara >= 1 && (int) $mascara <= ($esV4 ? 32 : 128)));

            if (! $valida) {
                throw ValidationException::withMessages(['ips' => "{$ip} no es una dirección IP válida."]);
            }
        }

        return $ips === [] ? null : $ips;
    }
}
