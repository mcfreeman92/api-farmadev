<?php

namespace App\Modules;

/**
 * Módulos del sistema. Cada uno declara sus permisos con la forma
 * "<modulo>.<accion>" (por ejemplo pedidos.ver) y el panel muestra en el
 * menú solo lo que el usuario puede ver.
 *
 * El código de cada módulo de negocio vive en app/Modules/<Nombre>.
 */
enum Modulo: string
{
    // Negocio: se encienden o apagan por instalación.
    case Catalogo = 'catalogo';
    case Precios = 'precios';
    case Carrito = 'carrito';
    case Pedidos = 'pedidos';
    case Pagos = 'pagos';
    case Clientes = 'clientes';
    case Contenido = 'contenido';
    case Lealtad = 'lealtad';
    case Integraciones = 'integraciones';
    case Reportes = 'reportes';
    case Inventario = 'inventario';
    case Facturacion = 'facturacion';
    case Asistente = 'asistente';

    // Cuentas de roles fijos y sistema: siempre encendidos.
    case Consultores = 'consultores';
    case AsistentesCompra = 'asistentes_compra';
    case Usuarios = 'usuarios';
    case Roles = 'roles';
    case Sucursales = 'sucursales';
    case Configuraciones = 'configuraciones';
    case Auditoria = 'auditoria';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Catalogo => 'Catálogo',
            self::Precios => 'Precios y promociones',
            self::Carrito => 'Carritos',
            self::Pedidos => 'Pedidos',
            self::Pagos => 'Pagos',
            self::Clientes => 'Clientes',
            self::Contenido => 'Contenido',
            self::Lealtad => 'Lealtad',
            self::Integraciones => 'Integraciones',
            self::Reportes => 'Reportes',
            self::Inventario => 'Inventario y alertas',
            self::Facturacion => 'Facturación',
            self::Asistente => 'Asistente de IA',
            self::Consultores => 'Consultores',
            self::AsistentesCompra => 'Asistentes de compra',
            self::Usuarios => 'Usuarios internos',
            self::Roles => 'Roles y permisos',
            self::Sucursales => 'Sucursales',
            self::Configuraciones => 'Configuraciones',
            self::Auditoria => 'Auditoría',
        };
    }

    public function esDeSistema(): bool
    {
        return in_array($this, [
            self::Consultores, self::AsistentesCompra, self::Usuarios, self::Roles, self::Sucursales, self::Configuraciones, self::Auditoria,
        ], true);
    }

    /**
     * @return list<Accion>
     */
    public function acciones(): array
    {
        return match ($this) {
            self::Auditoria => [Accion::Ver, Accion::Exportar],
            self::Configuraciones, self::Asistente => [Accion::Ver, Accion::Editar],
            self::Consultores, self::AsistentesCompra => [Accion::Ver, Accion::Crear, Accion::Editar, Accion::Eliminar],
            self::Facturacion => [Accion::Ver, Accion::Editar, Accion::Exportar],
            default => Accion::cases(),
        };
    }

    public function permiso(Accion $accion): string
    {
        return $this->value.'.'.$accion->value;
    }

    /**
     * @return list<string>
     */
    public function permisos(): array
    {
        return array_map(fn (Accion $accion) => $this->permiso($accion), $this->acciones());
    }

    public function activo(): bool
    {
        if ($this->esDeSistema()) {
            return true;
        }

        /** @var list<string>|null $activos */
        $activos = config('farmadev.modulos');

        return $activos === null || in_array($this->value, $activos, true);
    }

    /**
     * @return list<self>
     */
    public static function activos(): array
    {
        return array_values(array_filter(self::cases(), fn (self $modulo) => $modulo->activo()));
    }

    /**
     * @return list<self>
     */
    public static function deNegocio(): array
    {
        return array_values(array_filter(self::cases(), fn (self $modulo) => ! $modulo->esDeSistema()));
    }
}
