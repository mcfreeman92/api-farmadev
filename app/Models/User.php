<?php

namespace App\Models;

use App\Modules\Carrito\CarritoItem;
use App\Modules\Carrito\Favorito;
use App\Modules\Clientes\Cliente;
use App\Modules\Clientes\DatosFacturacion;
use App\Modules\Clientes\DireccionEnvio;
use App\Modules\Pedidos\Pedido;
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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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
 * @property string|null $avatar
 * @property string|null $google_id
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
 * @property-read Cliente|null $cliente
 */
#[Fillable(['name', 'email', 'avatar', 'google_id', 'password', 'sucursal_id', 'activo'])]
#[Hidden(['password', 'google_id', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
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

    /**
     * Datos de negocio si la cuenta es de un cliente del ecommerce.
     *
     * @return HasOne<Cliente, $this>
     */
    public function cliente(): HasOne
    {
        return $this->hasOne(Cliente::class);
    }

    /**
     * @return HasMany<DireccionEnvio, $this>
     */
    public function direccionesEnvio(): HasMany
    {
        return $this->hasMany(DireccionEnvio::class);
    }

    /**
     * @return HasMany<DatosFacturacion, $this>
     */
    public function datosFacturacion(): HasMany
    {
        return $this->hasMany(DatosFacturacion::class);
    }

    /**
     * @return HasMany<CarritoItem, $this>
     */
    public function carrito(): HasMany
    {
        return $this->hasMany(CarritoItem::class);
    }

    /**
     * @return HasMany<Favorito, $this>
     */
    public function favoritos(): HasMany
    {
        return $this->hasMany(Favorito::class);
    }

    /**
     * @return HasMany<Pedido, $this>
     */
    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }

    public function esAdministrador(): bool
    {
        return $this->hasRole(RolFijo::Administrador->value);
    }

    public function puedeEntrarAlPanel(): bool
    {
        return $this->activo && ($this->esAdministrador() || (! $this->esConsultor() && $this->checkPermissionTo(Acceso::PANEL)));
    }

    public function esCliente(): bool
    {
        return $this->hasRole(RolFijo::Cliente->value);
    }

    /**
     * Consultor: solo entra a la tienda. El rol manda aunque la cuenta tenga
     * otros que sí permitan más.
     */
    public function esConsultor(): bool
    {
        return $this->hasRole(RolFijo::Consultor->value);
    }

    /**
     * Puede armar, crear o pagar pedidos y canjear puntos, para sí mismo o a
     * nombre de un cliente.
     */
    public function puedeComprar(): bool
    {
        return ! $this->esConsultor();
    }

    /**
     * Usuario interno: el que se gestiona en Usuarios y no en el módulo de
     * su rol (Clientes, Consultores, Asistentes de compra).
     */
    public function esInterno(): bool
    {
        return $this->roles->isEmpty() || $this->getRoleNames()->diff(RolFijo::conModuloPropio())->isNotEmpty();
    }

    /**
     * Puede entrar al ecommerce: activo, con acceso.ecommerce y, si es
     * cliente, con su registro aprobado (regla 12).
     */
    public function puedeEntrarAlEcommerce(): bool
    {
        if (! $this->activo || ! ($this->esAdministrador() || $this->checkPermissionTo(Acceso::ECOMMERCE))) {
            return false;
        }

        return ! $this->esCliente() || $this->cliente?->estaAprobado() === true;
    }

    /**
     * Asistentes de compra y quien tenga el permiso de comprar a nombre de clientes.
     */
    public function puedeOperarComoClientes(): bool
    {
        return $this->activo && $this->puedeComprar() && ($this->esAdministrador() || $this->checkPermissionTo(Acceso::OPERAR_COMO_CLIENTE));
    }

    /**
     * Regla 13: solo se atiende a clientes activos y aprobados de la propia
     * sucursal. Un asistente de compra, solo a los que tiene asignados; otro
     * rol con el permiso, también a los que nadie tiene.
     */
    public function puedeOperarComo(User $cliente): bool
    {
        if (! $this->puedeOperarComoClientes() || ! $cliente->esCliente() || ! $cliente->puedeComprar() || ! $cliente->puedeEntrarAlEcommerce()) {
            return false;
        }

        $asignado = $cliente->cliente?->vendedor_id;

        return $this->alcanzaSucursal($cliente->sucursal_id)
            && ($asignado === $this->id || ($asignado === null && ! $this->soloSuCartera()));
    }

    /**
     * Asistente de compra sin otro rol interno: en el panel y en la tienda
     * solo existe su cartera. Con otro rol encima, manda el más amplio.
     */
    public function soloSuCartera(): bool
    {
        return $this->hasRole(RolFijo::AsistenteDeCompra->value) && ! $this->esInterno();
    }

    /**
     * Limita una consulta de clientes (usuarios) a los que esta persona ve.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function limitarClientes(Builder $query): Builder
    {
        return $this->limitarASucursales($query)
            ->when($this->soloSuCartera(), fn (Builder $q) => $q->whereHas('cliente', fn (Builder $c) => $c->where('vendedor_id', $this->id)));
    }

    public function alcanzaCliente(User $cliente): bool
    {
        return $this->alcanzaSucursal($cliente->sucursal_id)
            && (! $this->soloSuCartera() || $cliente->cliente?->vendedor_id === $this->id);
    }

    /**
     * Limita una consulta de pedidos a los de los clientes que ve.
     *
     * @param  Builder<Pedido>  $query
     * @return Builder<Pedido>
     */
    public function limitarPedidos(Builder $query, string $columna = 'sucursal_id'): Builder
    {
        return $this->limitarASucursales($query, $columna)
            ->when($this->soloSuCartera(), fn (Builder $q) => $q->whereHas('user.cliente', fn (Builder $c) => $c->where('vendedor_id', $this->id)));
    }

    public function alcanzaPedido(Pedido $pedido): bool
    {
        return $this->alcanzaSucursal($pedido->sucursal_id)
            && (! $this->soloSuCartera() || $pedido->user?->cliente?->vendedor_id === $this->id);
    }

    /**
     * Quienes pueden atender clientes: asistentes de compra, roles con el
     * permiso y, si se pide, Administradores.
     *
     * @param  Builder<User>  $query
     */
    public function scopeAtiendenClientes(Builder $query, bool $conAdministradores = false): void
    {
        $query
            ->whereDoesntHave('roles', fn (Builder $r) => $r->where('name', RolFijo::Consultor->value))
            ->where(fn (Builder $q) => $q
                ->whereHas('roles', fn (Builder $r) => $r->whereIn('name', [RolFijo::AsistenteDeCompra->value, ...($conAdministradores ? [RolFijo::Administrador->value] : [])]))
                ->orWhereHas('roles.permissions', fn (Builder $p) => $p->where('name', Acceso::OPERAR_COMO_CLIENTE))
                ->orWhereHas('permissions', fn (Builder $p) => $p->where('name', Acceso::OPERAR_COMO_CLIENTE)))
            ->when(! $conAdministradores, fn (Builder $q) => $q->whereDoesntHave('roles', fn (Builder $r) => $r->where('name', RolFijo::Administrador->value)));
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
     * Usuarios internos: los que tienen algún rol sin módulo propio.
     *
     * @param  Builder<User>  $query
     */
    public function scopeInternos(Builder $query): void
    {
        $query->whereHas('roles', fn (Builder $roles) => $roles->whereNotIn('name', RolFijo::conModuloPropio()));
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
