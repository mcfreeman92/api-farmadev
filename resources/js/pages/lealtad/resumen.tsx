import { Head, Link, router } from '@inertiajs/react';
import { Estado } from '@/components/estado';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { entero, fecha, pesos } from '@/lib/formato';
import { resumen } from '@/routes/lealtad';
import { decidir } from '@/routes/lealtad/pedidos';
import { show as verPedido } from '@/routes/pedidos';

type Bolsa = {
    id: number;
    bolsa: string;
    activa: boolean;
    ventas: number;
    otorgados: number;
    canjeados: number;
    pendientes: number;
    vencidos: number;
    porcentaje_canje: number;
    canjes_abiertos: number;
    campanas: number;
};

type PorRevisar = {
    id: number;
    folio: string;
    cliente: string | null;
    sucursal: string | null;
    fecha: string | null;
    total: number;
    puntos: number;
};

const COLUMNAS = [
    'Ventas participantes',
    'Otorgados',
    'Canjeados',
    'Pendientes',
    'Vencidos',
    '% canje',
    'Canjes abiertos',
    'Campañas',
];

export default function ResumenDeLealtad({
    bolsas,
    porRevisar,
    puedeEditar,
}: {
    bolsas: Bolsa[];
    porRevisar: PorRevisar[];
    puedeEditar: boolean;
}) {
    const resolver = (pedido: PorRevisar, decision: 'aprobar' | 'rechazar') =>
        router.post(
            decidir(pedido.id).url,
            { decision },
            { preserveScroll: true },
        );

    return (
        <>
            <Head title="Resumen de lealtad" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Resumen de lealtad"
                    description="Puntos y ventas de cada bolsa. Pendientes son los de pedidos sin pagar."
                />
                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Bolsa</TableHead>
                                {COLUMNAS.map((c) => (
                                    <TableHead key={c} className="text-right">
                                        {c}
                                    </TableHead>
                                ))}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {bolsas.map((b) => (
                                <TableRow key={b.id}>
                                    <TableCell className="font-medium">
                                        {b.bolsa}{' '}
                                        {!b.activa && (
                                            <Estado
                                                clave="inactivo"
                                                nombre="Inactiva"
                                            />
                                        )}
                                    </TableCell>
                                    {[
                                        pesos(b.ventas),
                                        entero(b.otorgados),
                                        entero(b.canjeados),
                                        entero(b.pendientes),
                                        entero(b.vencidos),
                                        `${b.porcentaje_canje}%`,
                                        entero(b.canjes_abiertos),
                                        entero(b.campanas),
                                    ].map((valor, i) => (
                                        <TableCell
                                            key={COLUMNAS[i]}
                                            className="text-right tabular-nums"
                                        >
                                            {valor}
                                        </TableCell>
                                    ))}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                {porRevisar.length > 0 && (
                    <section className="space-y-3">
                        <Heading
                            title="Pedidos por revisar"
                            description="Aparecen como pagados, pero sin un cobro verificado. Decide si sus puntos se acreditan."
                        />
                        <ul className="divide-y rounded-lg border">
                            {porRevisar.map((p) => (
                                <li
                                    key={p.id}
                                    className="flex flex-wrap items-center justify-between gap-3 p-4 text-sm"
                                >
                                    <div>
                                        <Link
                                            href={verPedido(p.id)}
                                            className="font-medium hover:underline"
                                        >
                                            {p.folio}
                                        </Link>{' '}
                                        · {pesos(p.total)} · {entero(p.puntos)}{' '}
                                        pts
                                        <span className="block text-xs text-muted-foreground">
                                            {[
                                                p.cliente,
                                                p.sucursal,
                                                fecha(p.fecha),
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
                                    </div>
                                    {puedeEditar && (
                                        <div className="flex gap-2">
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    resolver(p, 'aprobar')
                                                }
                                            >
                                                Acreditar
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() =>
                                                    resolver(p, 'rechazar')
                                                }
                                            >
                                                Cancelar puntos
                                            </Button>
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

ResumenDeLealtad.layout = {
    breadcrumbs: [{ title: 'Resumen de lealtad', href: resumen() }],
};
