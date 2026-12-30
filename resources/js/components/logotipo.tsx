import { usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';

/**
 * Logotipo de la farmacia o, si no hay, el símbolo del panel. El logotipo va
 * sobre blanco para que se vea con cualquier paleta.
 */
export function Logotipo({
    className,
    src,
}: {
    className?: string;
    /** Para la vista previa; por omisión, el logotipo guardado. */
    src?: string | null;
}) {
    const { logo, name } = usePage().props;
    const imagen = src === undefined ? logo : src;

    return imagen ? (
        <span
            className={cn(
                'flex shrink-0 items-center justify-center overflow-hidden rounded-lg bg-white p-1',
                className,
            )}
        >
            <img
                src={imagen}
                alt={name}
                className="max-h-full max-w-full object-contain"
            />
        </span>
    ) : (
        <span
            className={cn(
                'flex shrink-0 items-center justify-center rounded-lg bg-sidebar-primary p-1.5 text-sidebar-primary-foreground',
                className,
            )}
        >
            <AppLogoIcon className="size-full fill-current" />
        </span>
    );
}
