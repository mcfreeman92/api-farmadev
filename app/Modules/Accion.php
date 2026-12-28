<?php

namespace App\Modules;

enum Accion: string
{
    case Ver = 'ver';
    case Crear = 'crear';
    case Editar = 'editar';
    case Eliminar = 'eliminar';
    case Exportar = 'exportar';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Ver => 'Ver',
            self::Crear => 'Crear',
            self::Editar => 'Editar',
            self::Eliminar => 'Eliminar',
            self::Exportar => 'Exportar',
        };
    }
}
