<?php

namespace App\Modules\Clientes;

use App\Models\User;
use Database\Factories\ClienteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Datos de negocio de un cliente del ecommerce. Su sucursal es la de su
 * cuenta (users.sucursal_id): un cliente compra solo en ella (regla 11).
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $numero
 * @property string|null $apellidos
 * @property string|null $nombre_farmacia
 * @property string|null $rfc
 * @property string|null $celular
 * @property string|null $telefono
 * @property int|null $ruta_id
 * @property int|null $lista_precio_id
 * @property int|null $vendedor_id
 * @property EstadoCliente $estado
 * @property int|null $aprobado_por
 * @property Carbon|null $aprobado_en
 * @property bool $restringido
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
#[Table('clientes')]
#[Fillable([
    'user_id', 'numero', 'apellidos', 'nombre_farmacia', 'rfc', 'celular', 'telefono',
    'ruta_id',
    'lista_precio_id', 'vendedor_id', 'estado', 'aprobado_por', 'aprobado_en', 'restringido',
])]
#[UseFactory(ClienteFactory::class)]
class Cliente extends Model
{
    /** @use HasFactory<ClienteFactory> */
    use HasFactory, LogsActivity;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'estado' => 'pendiente',
        'restringido' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoCliente::class,
            'aprobado_en' => 'datetime',
            'restringido' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Ruta, $this>
     */
    public function ruta(): BelongsTo
    {
        return $this->belongsTo(Ruta::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendedor_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function aprobador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'aprobado_por');
    }

    public function estaAprobado(): bool
    {
        return $this->estado === EstadoCliente::Aprobado;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('clientes')
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}
