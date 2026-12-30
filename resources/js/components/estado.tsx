import { cn } from '@/lib/utils';

const TONOS: Record<string, string> = {
    pagado: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    entregado:
        'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    aprobado:
        'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    activo: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    terminada:
        'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
    con_errores:
        'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    corriendo: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300',
    fallida: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
    pendiente:
        'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    pendiente_3ds:
        'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    solicitado:
        'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
    en_preparacion: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300',
    listo_para_recoger:
        'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300',
    enviado: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-300',
    rechazado: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
    cancelado: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
    inactivo: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
    reembolsado:
        'bg-zinc-200 text-zinc-800 dark:bg-zinc-800 dark:text-zinc-200',
};

/**
 * Etiqueta de color para un estado (pago, envío, cliente, canje…).
 */
export function Estado({
    clave,
    nombre,
    className,
}: {
    clave: string | null;
    nombre: string | null;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                TONOS[clave ?? ''] ?? 'bg-muted text-muted-foreground',
                className,
            )}
        >
            <span className="size-1.5 rounded-full bg-current opacity-70" />
            {nombre ?? '—'}
        </span>
    );
}
