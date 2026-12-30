import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    Copy,
    Pencil,
    Plus,
    Star,
    Trash2,
} from 'lucide-react';
import { Estado } from '@/components/estado';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { fechaHora } from '@/lib/formato';
import {
    alternar,
    create,
    destroy,
    duplicar,
    edit,
    index,
    mover,
    predeterminar,
} from '@/routes/banners-login';

type Banner = {
    id: number;
    nombre: string;
    titulo: string | null;
    imagen: string | null;
    estado:
        | 'predeterminado'
        | 'inactivo'
        | 'programado'
        | 'vencido'
        | 'vigente';
    activo: boolean;
    prioridad: number;
    inicia_en: string | null;
    termina_en: string | null;
};

const ESTADOS: Record<Banner['estado'], [string, string]> = {
    predeterminado: ['enviado', 'Predeterminado'],
    vigente: ['activo', 'Vigente'],
    programado: ['pendiente', 'Programado'],
    vencido: ['reembolsado', 'Vencido'],
    inactivo: ['inactivo', 'Inactivo'],
};

const sinMover = { preserveScroll: true };

export default function BannersDeAcceso({
    banners,
    historial,
    puede,
}: {
    banners: Banner[];
    historial: {
        id: number;
        accion: string;
        banner: string | null;
        quien: string | null;
        fecha: string | null;
    }[];
    puede: { crear: boolean; editar: boolean; eliminar: boolean };
}) {
    const programables = banners.filter((b) => b.estado !== 'predeterminado');

    return (
        <>
            <Head title="Banners de acceso" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Banners de acceso"
                        description="Lo que se ve en la pantalla de inicio de sesión de la tienda. Sale primero el de mayor prioridad; sin ninguno vigente, el predeterminado."
                    />
                    {puede.crear && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus /> Nuevo banner
                            </Link>
                        </Button>
                    )}
                </div>

                {banners.length === programables.length &&
                    programables.length > 0 && (
                        <p className="rounded-lg border p-3 text-sm text-muted-foreground">
                            No hay un banner predeterminado. Marca uno con la
                            estrella para que la pantalla nunca quede vacía.
                        </p>
                    )}

                <ul className="divide-y rounded-lg border">
                    {banners.length === 0 && (
                        <li className="p-8 text-center text-sm text-muted-foreground">
                            Todavía no hay banners.
                        </li>
                    )}
                    {banners.map((b) => {
                        const fijo = b.estado === 'predeterminado';
                        const lugar = programables.indexOf(b);

                        return (
                            <li
                                key={b.id}
                                className="flex flex-wrap items-center gap-4 p-4"
                            >
                                {b.imagen && (
                                    <img
                                        src={b.imagen}
                                        alt=""
                                        className="h-16 w-28 rounded object-cover"
                                    />
                                )}
                                <div className="min-w-56 flex-1 text-sm">
                                    <p className="font-medium">{b.nombre}</p>
                                    <p className="text-muted-foreground">
                                        {b.titulo}
                                    </p>
                                    <p className="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                        <Estado
                                            clave={ESTADOS[b.estado][0]}
                                            nombre={ESTADOS[b.estado][1]}
                                        />
                                        {!fijo &&
                                            `Prioridad ${b.prioridad} · ${fechaHora(b.inicia_en)} a ${fechaHora(b.termina_en)}`}
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-1">
                                    {puede.editar && !fijo && (
                                        <>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                title="Subir"
                                                aria-label={`Subir ${b.nombre}`}
                                                disabled={lugar === 0}
                                                onClick={() =>
                                                    router.post(
                                                        mover(b.id).url,
                                                        { hacia: 'arriba' },
                                                        sinMover,
                                                    )
                                                }
                                            >
                                                <ArrowUp />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                title="Bajar"
                                                aria-label={`Bajar ${b.nombre}`}
                                                disabled={
                                                    lugar ===
                                                    programables.length - 1
                                                }
                                                onClick={() =>
                                                    router.post(
                                                        mover(b.id).url,
                                                        { hacia: 'abajo' },
                                                        sinMover,
                                                    )
                                                }
                                            >
                                                <ArrowDown />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                title="Usar como predeterminado"
                                                aria-label={`Usar ${b.nombre} como predeterminado`}
                                                onClick={() =>
                                                    router.patch(
                                                        predeterminar(b.id).url,
                                                        {},
                                                        sinMover,
                                                    )
                                                }
                                            >
                                                <Star />
                                            </Button>
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    router.patch(
                                                        alternar(b.id).url,
                                                        {},
                                                        sinMover,
                                                    )
                                                }
                                            >
                                                {b.activo
                                                    ? 'Desactivar'
                                                    : 'Activar'}
                                            </Button>
                                        </>
                                    )}
                                    {puede.crear && !fijo && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            title="Duplicar"
                                            aria-label={`Duplicar ${b.nombre}`}
                                            onClick={() =>
                                                router.post(
                                                    duplicar(b.id).url,
                                                    {},
                                                    sinMover,
                                                )
                                            }
                                        >
                                            <Copy />
                                        </Button>
                                    )}
                                    <Button variant="ghost" size="icon" asChild>
                                        <Link
                                            href={edit(b.id)}
                                            title="Editar"
                                            aria-label={`Editar ${b.nombre}`}
                                        >
                                            <Pencil />
                                        </Link>
                                    </Button>
                                    {puede.eliminar && !fijo && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            title="Eliminar"
                                            aria-label={`Eliminar ${b.nombre}`}
                                            onClick={() =>
                                                window.confirm(
                                                    `¿Eliminar "${b.nombre}"?`,
                                                ) &&
                                                router.delete(
                                                    destroy(b.id).url,
                                                    sinMover,
                                                )
                                            }
                                        >
                                            <Trash2 />
                                        </Button>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>

                {historial.length > 0 && (
                    <details className="text-sm">
                        <summary className="cursor-pointer font-medium">
                            Últimos cambios
                        </summary>
                        <ul className="mt-2 space-y-1 text-muted-foreground">
                            {historial.map((h) => (
                                <li key={h.id}>
                                    {fechaHora(h.fecha)} · {h.accion}:{' '}
                                    {h.banner}
                                    {h.quien && ` · ${h.quien}`}
                                </li>
                            ))}
                        </ul>
                    </details>
                )}
            </div>
        </>
    );
}

BannersDeAcceso.layout = {
    breadcrumbs: [{ title: 'Banners de acceso', href: index() }],
};
