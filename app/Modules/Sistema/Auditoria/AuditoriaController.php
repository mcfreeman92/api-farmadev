<?php

namespace App\Modules\Sistema\Auditoria;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Accion;
use App\Modules\Modulo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

/**
 * Quién cambió qué en el panel. Solo lectura.
 */
class AuditoriaController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize(Modulo::Auditoria->permiso(Accion::Ver));

        $modulo = $request->string('modulo')->value();

        $registros = Activity::query()
            ->with('causer')
            ->when($modulo !== '', fn (Builder $query) => $query->where('log_name', $modulo))
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Activity $registro) => [
                'id' => $registro->id,
                'fecha' => $registro->created_at?->toIso8601String(),
                'usuario' => $registro->causer instanceof User ? $registro->causer->name : null,
                'modulo' => $registro->log_name,
                'evento' => $registro->event,
                'descripcion' => $registro->description,
                'sujeto' => $registro->subject_type === null ? null : class_basename($registro->subject_type).' #'.$registro->subject_id,
                'cambios' => [
                    'antes' => $registro->properties->get('old'),
                    'despues' => $registro->properties->get('attributes'),
                ],
            ]);

        return Inertia::render('sistema/auditoria', [
            'registros' => $registros,
            'filtros' => ['modulo' => $modulo],
            'modulos' => Activity::query()->whereNotNull('log_name')->distinct()->orderBy('log_name')->pluck('log_name'),
        ]);
    }
}
