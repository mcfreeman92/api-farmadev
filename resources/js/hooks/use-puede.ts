import { usePage } from '@inertiajs/react';

/**
 * Indica si el usuario tiene un permiso ("modulo.accion"). Sirve solo para
 * mostrar u ocultar opciones: la autorización real vive en el servidor.
 */
export function usePuede(): (permiso: string) => boolean {
    const { auth } = usePage().props;

    return (permiso: string) => auth.permisos.includes(permiso);
}
