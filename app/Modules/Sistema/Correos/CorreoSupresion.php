<?php

namespace App\Modules\Sistema\Correos;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Dirección que falla seguido y se suspende para no insistir.
 *
 * @property int $id
 * @property string $correo
 * @property int $fallos_seguidos
 * @property Carbon|null $suspendido_en
 * @property string|null $motivo
 * @property string|null $ultimo_error
 * @property Carbon|null $ultimo_fallo_en
 * @property Carbon|null $reactivado_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('correo_supresiones')]
#[Fillable(['correo', 'fallos_seguidos', 'suspendido_en', 'motivo', 'ultimo_error', 'ultimo_fallo_en', 'reactivado_en'])]
class CorreoSupresion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fallos_seguidos' => 'integer',
            'suspendido_en' => 'datetime',
            'ultimo_fallo_en' => 'datetime',
            'reactivado_en' => 'datetime',
        ];
    }
}
