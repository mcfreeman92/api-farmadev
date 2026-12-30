<?php

namespace App\Modules\Integraciones\Api;

use App\Modules\Integraciones\Api\Recursos\Categorias;
use App\Modules\Integraciones\Api\Recursos\Laboratorios;
use App\Modules\Integraciones\Api\Recursos\Manejador;
use App\Modules\Integraciones\Api\Recursos\PrincipiosActivos;
use App\Modules\Integraciones\Api\Recursos\Productos;
use App\Modules\Integraciones\Api\Recursos\Promociones;
use App\Modules\Integraciones\Api\Recursos\Sucursales;
use App\Modules\Modulo;

/**
 * Lo que un sistema externo puede administrar. Los precios y existencias van
 * aparte (PreciosController): se escriben por SKU y sucursal, sin borrar.
 */
enum RecursoApi: string
{
    case Sucursales = 'sucursales';
    case Categorias = 'categorias';
    case Laboratorios = 'laboratorios';
    case PrincipiosActivos = 'principios-activos';
    case Productos = 'productos';
    case Promociones = 'promociones';
    case Precios = 'precios';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Sucursales => 'Sucursales',
            self::Categorias => 'Categorías',
            self::Laboratorios => 'Laboratorios',
            self::PrincipiosActivos => 'Principios activos',
            self::Productos => 'Productos',
            self::Promociones => 'Promociones',
            self::Precios => 'Precios y existencias',
        };
    }

    /**
     * Módulos del panel de los que depende.
     *
     * @return list<Modulo>
     */
    public function modulos(): array
    {
        return match ($this) {
            self::Sucursales => [Modulo::Sucursales],
            self::Promociones => [Modulo::Precios],
            self::Precios => [Modulo::Precios, Modulo::Inventario],
            default => [Modulo::Catalogo],
        };
    }

    /**
     * @return list<string>
     */
    public function acciones(): array
    {
        return $this === self::Precios ? ['leer', 'escribir'] : ['leer', 'escribir', 'eliminar'];
    }

    public function activo(): bool
    {
        return $this->modulos()[0]->activo();
    }

    /**
     * Permisos del panel que debe tener quien da este permiso a una llave.
     *
     * @return list<string>
     */
    public function permisosDelPanel(string $accion): array
    {
        $verbos = match ($accion) {
            'leer' => ['ver'],
            'escribir' => ['crear', 'editar'],
            default => ['eliminar'],
        };
        $permisos = [];

        foreach ($this->modulos() as $modulo) {
            foreach ($verbos as $verbo) {
                $permisos[] = $modulo->value.'.'.$verbo;
            }
        }

        return $permisos;
    }

    public function manejador(): Manejador
    {
        return match ($this) {
            self::Sucursales => new Sucursales,
            self::Categorias => new Categorias,
            self::Laboratorios => new Laboratorios,
            self::PrincipiosActivos => new PrincipiosActivos,
            self::Productos => new Productos,
            self::Promociones => new Promociones,
            self::Precios => abort(404),
        };
    }
}
