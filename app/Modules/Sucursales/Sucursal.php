<?php

namespace App\Modules\Sucursales;

use App\Models\User;
use App\Modules\Precios\Precio;
use Database\Factories\SucursalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $nombre
 * @property string|null $logo
 * @property string|null $descripcion
 * @property string|null $direccion
 * @property string|null $telefono
 * @property string|null $whatsapp
 * @property string|null $correo
 * @property string|null $codigo_almacen
 * @property bool $activa
 * @property int|null $lista_precio_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('sucursales')]
#[Fillable(['nombre', 'logo', 'descripcion', 'direccion', 'telefono', 'whatsapp', 'correo', 'codigo_almacen', 'activa', 'lista_precio_id'])]
#[UseFactory(SucursalFactory::class)]
class Sucursal extends Model
{
    /** @use HasFactory<SucursalFactory> */
    use HasFactory, LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activa' => 'boolean',
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<Precio, $this>
     */
    public function precios(): HasMany
    {
        return $this->hasMany(Precio::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('sucursales')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
