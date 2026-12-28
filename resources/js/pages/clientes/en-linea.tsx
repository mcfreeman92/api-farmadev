import { Head, Link, router } from '@inertiajs/react';
import { useEffect } from 'react';
import Heading from '@/components/heading';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { entero, fechaHora, pesos } from '@/lib/formato';
import { show as verCliente } from '@/routes/clientes';
import { enLinea } from '@/routes/seguimiento';

type ClienteActivo = {
    id: number;
    nombre: string;
    correo: string;
    sucursal: string | null;
    plataforma: string;
    pantalla: string | null;
    visto_en: string;
    conectado: boolean;
    carrito: { piezas: number; importe: number } | null;
};

const PLATAFORMAS: Record<string, string> = {
    web: 'Web',
    android: 'Android',
    ios: 'iOS',
    otra: 'Otra',
};

export default function EnLinea({
    clientes,
    minutos,
}: {
    clientes: ClienteActivo[];
    minutos: number;
}) {
    useEffect(() => {
        const reloj = window.setInterval(
            () => router.reload({ only: ['clientes'] }),
            15000,
        );

        return () => window.clearInterval(reloj);
    }, []);

    const conectados = clientes.filter((c) => c.conectado);
    const recientes = clientes.filter((c) => !c.conectado);

    const tabla = (lista: ClienteActivo[], vacio: string) => (
        <div className="rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Cliente</TableHead>
                        <TableHead>Plataforma</TableHead>
                        <TableHead>Pantalla</TableHead>
                        <TableHead className="text-right">Carrito</TableHead>
                        <TableHead>Última señal</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {lista.length === 0 && (
                        <TableRow>
                            <TableCell
                                colSpan={5}
                                className="py-6 text-center text-muted-foreground"
                            >
                                {vacio}
                            </TableCell>
                        </TableRow>
                    )}
                    {lista.map((c) => (
                        <TableRow key={c.id}>
                            <TableCell>
                                <Link
                                    href={verCliente(c.id)}
                                    className="font-medium hover:underline"
                                >
                                    {c.nombre}
                                </Link>
                                <span className="block text-xs text-muted-foreground">
                                    {c.correo}
                                    {c.sucursal && ` · ${c.sucursal}`}
                                </span>
                            </TableCell>
                            <TableCell>
                                {PLATAFORMAS[c.plataforma] ?? c.plataforma}
                            </TableCell>
                            <TableCell className="text-sm">
                                {c.pantalla ?? '—'}
                            </TableCell>
                            <TableCell className="text-right tabular-nums">
                                {c.carrito
                                    ? `${entero(c.carrito.piezas)} pzas · ${pesos(c.carrito.importe)}`
                                    : '—'}
                            </TableCell>
                            <TableCell className="text-sm whitespace-nowrap">
                                {fechaHora(c.visto_en)}
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );

    return (
        <>
            <Head title="Clientes en tiempo real" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Clientes en tiempo real"
                    description={`Conectados son los que dieron señal en los últimos ${minutos} minutos. La lista se actualiza sola cada 15 segundos. Solo aparecen los clientes de fronts que avisan su actividad.`}
                />
                <section className="space-y-2">
                    <h2 className="flex items-center gap-2 font-medium">
                        <span className="size-2 rounded-full bg-emerald-500" />{' '}
                        Conectados ahora ({conectados.length})
                    </h2>
                    {tabla(conectados, 'Nadie conectado en este momento.')}
                </section>
                <section className="space-y-2">
                    <h2 className="font-medium">
                        Activos en las últimas 24 horas ({recientes.length})
                    </h2>
                    {tabla(recientes, 'Sin actividad reciente.')}
                </section>
            </div>
        </>
    );
}

EnLinea.layout = {
    breadcrumbs: [{ title: 'Clientes en tiempo real', href: enLinea() }],
};
