import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { CambiarEstadoCanje } from '@/components/cambiar-estado-canje';
import { Estado } from '@/components/estado';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { entero, fechaHora } from '@/lib/formato';
import { show as verCliente } from '@/routes/clientes';
import { canjes } from '@/routes/lealtad';

type Canje = {
    id: number;
    folio: string;
    fecha: string | null;
    cliente: string | null;
    cliente_id: number;
    farmacia: string | null;
    correo: string | null;
    sucursal: string | null;
    premio: string;
    entrega: string | null;
    bolsa: string;
    puntos: number;
    notas: string | null;
    estado: string;
    estado_nombre: string;
    siguientes: { clave: string; nombre: string }[];
    historial: {
        id: number;
        estado: string;
        estado_nombre: string;
        quien: string | null;
        notas: string | null;
        fecha: string | null;
    }[];
};

export default function VerCanje({
    canje,
    puedeEditar,
    puedeVerCliente,
}: {
    canje: Canje;
    puedeEditar: boolean;
    puedeVerCliente: boolean;
}) {
    const datos: [string, string | null][] = [
        ['Premio', canje.premio],
        ['Puntos', `${entero(canje.puntos)} de ${canje.bolsa}`],
        ['Farmacia', canje.farmacia],
        ['Correo', canje.correo],
        ['Sucursal', canje.sucursal],
        ['Cómo se entrega', canje.entrega],
        ['Notas', canje.notas],
    ];

    return (
        <>
            <Head title={`Canje ${canje.folio}`} />
            <div className="max-w-4xl space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Link
                            href={canjes()}
                            className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                        >
                            <ArrowLeft className="size-4" /> Canjes de puntos
                        </Link>
                        <h1 className="text-xl font-semibold">
                            Canje {canje.folio}
                        </h1>
                        <p className="mb-2 text-sm text-muted-foreground">
                            Solicitado el {fechaHora(canje.fecha)}
                        </p>
                        <Estado
                            clave={canje.estado}
                            nombre={canje.estado_nombre}
                        />
                    </div>
                    {puedeEditar && <CambiarEstadoCanje canje={canje} />}
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Datos</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <dl className="space-y-2 text-sm">
                                <div>
                                    <dt className="text-muted-foreground">
                                        Cliente
                                    </dt>
                                    <dd>
                                        {puedeVerCliente ? (
                                            <Link
                                                href={verCliente(
                                                    canje.cliente_id,
                                                )}
                                                className="hover:underline"
                                            >
                                                {canje.cliente}
                                            </Link>
                                        ) : (
                                            canje.cliente
                                        )}
                                    </dd>
                                </div>
                                {datos
                                    .filter(([, valor]) => valor)
                                    .map(([nombre, valor]) => (
                                        <div key={nombre}>
                                            <dt className="text-muted-foreground">
                                                {nombre}
                                            </dt>
                                            <dd>{valor}</dd>
                                        </div>
                                    ))}
                            </dl>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Historial
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <ol className="space-y-3 text-sm">
                                {canje.historial.map((h) => (
                                    <li key={h.id}>
                                        <Estado
                                            clave={h.estado}
                                            nombre={h.estado_nombre}
                                        />
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {[fechaHora(h.fecha), h.quien]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                        {h.notas && <p>{h.notas}</p>}
                                    </li>
                                ))}
                            </ol>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

VerCanje.layout = {
    breadcrumbs: [{ title: 'Canjes de puntos', href: canjes() }],
};
