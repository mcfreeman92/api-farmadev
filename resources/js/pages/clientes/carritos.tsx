import { Head, Link, router } from '@inertiajs/react';
import { Mail, MessageCircle } from 'lucide-react';
import Heading from '@/components/heading';
import Paginacion from '@/components/paginacion';
import { Button } from '@/components/ui/button';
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
import { carritos as rutaCarritos } from '@/routes/seguimiento';
import { aviso } from '@/routes/seguimiento/carritos';
import type { Paginado } from '@/types';

type Carrito = {
    id: number;
    nombre: string;
    correo: string;
    farmacia: string | null;
    celular: string | null;
    sucursal: string | null;
    ultimo_cambio: string;
    piezas: number;
    importe: number;
    ultimo_aviso: string | null;
};

function enlaceWhatsApp(c: Carrito): string | null {
    const numero = (c.celular ?? '').replace(/\D/g, '');

    if (numero.length < 10) {
        return null;
    }

    const texto = `Hola ${c.nombre}, vimos que dejaste ${c.piezas} piezas en tu carrito. ¿Te ayudamos a terminar tu pedido?`;

    return `https://wa.me/${numero.length === 10 ? `52${numero}` : numero}?text=${encodeURIComponent(texto)}`;
}

export default function Carritos({
    carritos,
    horas,
    puedeAvisar,
}: {
    carritos: Paginado<Carrito>;
    horas: number;
    puedeAvisar: boolean;
}) {
    const avisar = (c: Carrito, canal: 'correo' | 'whatsapp') =>
        router.post(aviso(c.id).url, { canal }, { preserveScroll: true });

    return (
        <>
            <Head title="Carritos abandonados" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Carritos abandonados"
                    description={`Clientes con productos en el carrito que no lo tocan desde hace ${horas} horas o más. El correo lo manda el sistema; WhatsApp abre el chat en tu dispositivo con un mensaje listo para que tú lo envíes.`}
                />
                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Cliente</TableHead>
                                <TableHead className="text-right">
                                    Piezas
                                </TableHead>
                                <TableHead className="text-right">
                                    Importe aprox.
                                </TableHead>
                                <TableHead>Último cambio</TableHead>
                                <TableHead>Último aviso</TableHead>
                                <TableHead className="text-right">
                                    Avisar
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {carritos.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        No hay carritos abandonados.
                                    </TableCell>
                                </TableRow>
                            )}
                            {carritos.data.map((c) => {
                                const whatsapp = enlaceWhatsApp(c);

                                return (
                                    <TableRow key={c.id}>
                                        <TableCell>
                                            <Link
                                                href={verCliente(c.id)}
                                                className="font-medium hover:underline"
                                            >
                                                {c.nombre}
                                            </Link>
                                            <span className="block text-xs text-muted-foreground">
                                                {c.farmacia ?? c.correo}
                                                {c.sucursal &&
                                                    ` · ${c.sucursal}`}
                                            </span>
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {entero(c.piezas)}
                                        </TableCell>
                                        <TableCell className="text-right tabular-nums">
                                            {pesos(c.importe)}
                                        </TableCell>
                                        <TableCell className="text-sm whitespace-nowrap">
                                            {fechaHora(c.ultimo_cambio)}
                                        </TableCell>
                                        <TableCell className="text-sm whitespace-nowrap">
                                            {c.ultimo_aviso
                                                ? fechaHora(c.ultimo_aviso)
                                                : '—'}
                                        </TableCell>
                                        <TableCell className="text-right">
                                            {puedeAvisar && (
                                                <div className="flex justify-end gap-1">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            avisar(c, 'correo')
                                                        }
                                                    >
                                                        <Mail className="size-4" />{' '}
                                                        Correo
                                                    </Button>
                                                    {whatsapp && (
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            asChild
                                                        >
                                                            <a
                                                                href={whatsapp}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                                onClick={() =>
                                                                    avisar(
                                                                        c,
                                                                        'whatsapp',
                                                                    )
                                                                }
                                                            >
                                                                <MessageCircle className="size-4" />{' '}
                                                                WhatsApp
                                                            </a>
                                                        </Button>
                                                    )}
                                                </div>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                );
                            })}
                        </TableBody>
                    </Table>
                </div>
                <Paginacion pagina={carritos} />
            </div>
        </>
    );
}

Carritos.layout = {
    breadcrumbs: [{ title: 'Carritos abandonados', href: rutaCarritos() }],
};
