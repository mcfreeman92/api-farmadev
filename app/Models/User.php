<?php

namespace App\Models;

use App\Modules\Sistema\Acceso\Acceso;
use App\Modules\Sistema\Acceso\Alcance;
use App\Modules\Sistema\Acceso\Rol;
use App\Modules\Sistema\Acceso\RolFijo;
use App\Modules\Sistema\Usuarios\UsuarioPolicy;
use App\Modules\Sucursales\Sucursal;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property int|null $sucursal_id
 * @property bool $activo
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Sucursal|null $sucursal
 */
#[Fillable(['name', 'email', 'password', 'sucursal_id', 'activo'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
#[UsePolicy(UsuarioPolicy::class)]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, LogsActivity, Notifiable, TwoFactorAuthenticatable;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'activo' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Sucursal, $this>
     */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }

    public function esAdministrador(): bool
    {
        return $this->hasRole(RolFijo::Administrador->value);
    }

    public function puedeEntrarAlPanel(): bool
    {
        return $this->activo && ($this->esAdministrador() || $this->checkPermissionTo(Acceso::PANEL));
    }

    /**
     * Un usuario tiene alcance global si es Administrador o si alguno de sus
     * roles es global. Si no, solo alcanza su propia sucursal.
     */
    public function tieneAlcanceGlobal(): bool
    {
        if ($this->esAdministrador()) {
            return true;
        }

        return $this->roles->contains(
            fn ($rol) => $rol instanceof Rol && $rol->alcance === Alcance::Global && ! $rol->esFijo(),
        );
    }

    public function alcanzaSucursal(?int $sucursalId): bool
    {
        if ($this->tieneAlcanceGlobal()) {
            return true;
        }

        return $sucursalId !== null && $sucursalId === $this->sucursal_id;
    }

    /**
     * Limita una consulta a las sucursales que este usuario alcanza.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function limitarASucursales(Builder $query, string $columna = 'sucursal_id'): Builder
    {
        if ($this->tieneAlcanceGlobal()) {
            return $query;
        }

        return $query->where($columna, $this->sucursal_id);
    }

    /**
     * Usuarios internos: los que tienen algún rol distinto de Cliente.
     *
     * @param  Builder<User>  $query
     */
    public function scopeInternos(Builder $query): void
    {
        $query->whereHas('roles', fn (Builder $roles) => $roles->where('name', '!=', RolFijo::Cliente->value));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('usuarios')
            ->logOnly(['name', 'email', 'sucursal_id', 'activo'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
