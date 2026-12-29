import { Head, Link, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import Paginacion from '@/components/paginacion';
import { Button } from '@/components/ui/button';
import { index, leer, leerTodas } from '@/routes/notificaciones';
import type { Notificacion, Paginado } from '@/types';
import { fechaHora } from '@/lib/formato';

export default function Notificaciones({
    notificaciones,
}: {
    notificaciones: Paginado<Notificacion>;
}) {
    return (
        <>
            <Head title="Notificaciones" />
            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Notificaciones"
                        description="Avisos de pedidos, registros y pagos."
                    />
                    <Button
                        variant="outline"
                        onClick={() =>
                            router.post(
                                leerTodas().url,
                                {},
                                { preserveScroll: true },
                            )
                        }
                    >
                        Marcar todas como leídas
                    </Button>
                </div>

                <ul className="divide-y rounded-lg border">
                    {notificaciones.data.length === 0 && (
                        <li className="p-4 text-sm text-muted-foreground">
                            No tienes notificaciones.
                        </li>
                    )}
                    {notificaciones.data.map((n) => (
                        <li
                            key={n.id}
                            className="flex items-start justify-between gap-4 p-4"
                        >
                            <div>
                                <p
                                    className={
                                        n.leida ? 'text-sm' : 'font-semibold'
                                    }
                                >
                                    {n.titulo}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {n.mensaje}
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {fechaHora(n.fecha)}
                                </p>
                            </div>
                            <div className="flex shrink-0 gap-2">
                                {n.enlace && (
                                    <Button variant="outline" size="sm" asChild>
                                        <Link href={n.enlace}>Ver</Link>
                                    </Button>
                                )}
                                {!n.leida && (
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() =>
                                            router.patch(
                                                leer(n.id).url,
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        Marcar leída
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>

                <Paginacion pagina={notificaciones} />
            </div>
        </>
    );
}

Notificaciones.layout = {
    breadcrumbs: [{ title: 'Notificaciones', href: index() }],
};
