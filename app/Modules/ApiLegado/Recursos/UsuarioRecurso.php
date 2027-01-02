<?php

namespace App\Modules\ApiLegado\Recursos;

use App\Models\User;
use App\Modules\Clientes\Ruta;
use App\Modules\Sistema\Acceso\RolFijo;
use App\Modules\Sucursales\Sucursal;
use App\Support\Archivos;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Usuario como lo devolvía el backend anterior (UserRes). Trae "roles"
 * (lista de nombres) y "role" (el primero) para que sirva a todos los fronts,
 * y "permissions" para los fronts nuevos.
 *
 * @mixin User
 */
class UsuarioRecurso extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $usuario */
        $usuario = $this->resource;
        $usuario->loadMissing(['roles', 'cliente.ruta', 'sucursal']);
        $cliente = $usuario->cliente;
        // Los fronts de hoy conocen a este rol como "Vendedor".
        $roles = $usuario->roles->pluck('name')->map(fn (string $rol) => $rol === RolFijo::AsistenteDeCompra->value ? 'Vendedor' : $rol)->values();

        return [
            'id' => $usuario->id,
            'suc_id' => $usuario->sucursal_id,
            'name_apellido' => trim($usuario->name.' '.($cliente->apellidos ?? '')),
            'name' => $usuario->name,
            'sucursal' => $this->sucursal($usuario->sucursal),
            'email' => $usuario->email,
            'avatar' => Archivos::url($usuario->avatar),
            'num_ciente' => $cliente?->numero,
            'apellidos' => $cliente?->apellidos,
            'celular' => $cliente?->celular,
            'telefono' => $cliente?->telefono,
            'nombre_farmacia' => $cliente?->nombre_farmacia,
            'status' => $usuario->puedeEntrarAlEcommerce() || $usuario->puedeOperarComoClientes() ? 1 : 0,
            'ruta' => $cliente?->ruta instanceof Ruta ? RutaRecurso::make($cliente->ruta)->resolve($request) : null,
            'created_at' => $usuario->created_at,
            'updated_at' => $usuario->updated_at,
            'deleted_at' => null,
            'restriccion' => $cliente !== null && $cliente->restringido ? 1 : 0,
            'roles' => $roles,
            'role' => $roles->first(),
            // Nuevo: falso en cuentas de consulta, para que el front esconda carrito y compra.
            'puede_comprar' => $usuario->puedeComprar(),
            'permissions' => $usuario->getAllPermissions()->pluck('name')->values(),
        ];
    }

    /**
     * El front de Dimefa espera la sucursal completa; los demás, su nombre.
     *
     * @return array<string, mixed>|string|null
     */
    private function sucursal(?Sucursal $sucursal): array|string|null
    {
        if ($sucursal === null) {
            return null;
        }

        if (config('farmadev.api_legado.variante') === 'dimefa') {
            return SucursalRecurso::make($sucursal)->resolve();
        }

        return $sucursal->nombre;
    }
}
