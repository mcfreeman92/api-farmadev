<?php

namespace App\Modules\Sistema\Acceso;

use App\Modules\Accion;
use App\Modules\Modulo;

/**
 * Lo que el editor de roles ofrece: los permisos de acceso y los de los
 * módulos encendidos en esta instalación.
 */
final class CatalogoDePermisos
{
    /**
     * @return list<string>
     */
    public static function asignables(): array
    {
        $permisos = Acceso::todos();

        foreach (Modulo::activos() as $modulo) {
            array_push($permisos, ...$modulo->permisos());
        }

        return $permisos;
    }

    /**
     * @return array{acceso: list<array{permiso: string, etiqueta: string}>, modulos: list<array{clave: string, etiqueta: string, sistema: bool, acciones: list<array{permiso: string, etiqueta: string}>}>}
     */
    public static function paraFormulario(): array
    {
        return [
            'acceso' => [
                ['permiso' => Acceso::PANEL, 'etiqueta' => 'Entrar al panel'],
                ['permiso' => Acceso::ECOMMERCE, 'etiqueta' => 'Entrar al ecommerce'],
                ['permiso' => Acceso::OPERAR_COMO_CLIENTE, 'etiqueta' => 'Comprar a nombre de clientes de su sucursal (suyos o sin asistente)'],
            ],
            'modulos' => array_map(fn (Modulo $modulo) => [
                'clave' => $modulo->value,
                'etiqueta' => $modulo->etiqueta(),
                'sistema' => $modulo->esDeSistema(),
                'acciones' => array_map(fn (Accion $accion) => [
                    'permiso' => $modulo->permiso($accion),
                    'etiqueta' => $accion->etiqueta(),
                ], $modulo->acciones()),
            ], Modulo::activos()),
        ];
    }
}
