<?php

namespace App\Modules\Sistema\Configuracion;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property string $clave
 * @property mixed $valor
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('ajustes', key: 'clave', keyType: 'string', incrementing: false)]
#[Fillable(['clave', 'valor'])]
class Ajuste extends Model
{
    use LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'valor' => 'json',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('configuraciones')
            ->logOnly(['valor'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
