<?php

namespace App\Modules\Sistema\Acceso;

use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Models\Role;

/**
 * @property int $id
 * @property string $name
 * @property string $guard_name
 * @property Alcance $alcance
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[UsePolicy(RolPolicy::class)]
class Rol extends Role
{
    use LogsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'alcance' => 'global',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'alcance' => Alcance::class,
        ];
    }

    public function esFijo(): bool
    {
        return RolFijo::esFijo($this->name);
    }

    public function esAdministrador(): bool
    {
        return $this->name === RolFijo::Administrador->value;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('roles')
            ->logOnly(['name', 'alcance'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
