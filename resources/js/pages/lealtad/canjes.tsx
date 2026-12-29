import { Head, router } from '@inertiajs/react';
import { Estado } from '@/components/estado';
import { FiltroSelect } from '@/components/filtro-select';
import Heading from '@/components/heading';
import Paginacion from '@/components/paginacion';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { entero, fechaHora } from '@/lib/formato';
import { canjes as rutaCanjes } from '@/routes/lealtad';
import { estado as cambiarEstado } from '@/routes/lealtad/canjes';
import type { Paginado } from '@/types';

type Canje = {
    id: number;
    folio: string;
    fecha: string | null;
    cliente: string | null;
    correo: string | null;
    sucursal: string | null;
    premio: string | null;
    bolsa: string | null;
    puntos: number;
    estado: string;
    estado_nombre: string;
    siguientes: { clave: string; nombre: string }[];
};

export default function Canjes({
    canjes,
    estado,
    estados,
    puedeEditar,
}: {
    canjes: Paginado<Canje>;
    estado: string;
    estados: { valor: string; nombre: string }[];
    puedeEditar: boolean;
}) {
    const mover = (
        canje: Canje,
        siguiente: { clave: string; nombre: string },
    ) => {
        const notas = ['cancelado', 'rechazado'].includes(siguiente.clave)
            ? window.prompt(
                  `Motivo para ${siguiente.nombre.toLowerCase()} el canje (opcional):`,
              )
            : '';

        if (notas === null) {
            return;
        }

        router.patch(
            cambiarEstado(canje.id).url,
            { estado: siguiente.clave, notas },
            { preserveScroll: true },
        );
    };

    return (
        <>
            <Head title="Canjes de puntos" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Canjes de puntos"
                    description="Premios que pidieron los clientes. Al cancelar o rechazar, los puntos regresan al cliente."
                />
                <FiltroSelect
                    etiqueta="Estado"
                    todos="Todos los estados"
                    valor={estado}
                    onCambio={(v) =>
                        router.get(rutaCanjes().url, v ? { estado: v } : {}, {
                            preserveState: true,
                        })
                    }
                    opciones={estados}
                />
                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Folio</TableHead>
                                <TableHead>Cliente</TableHead>
                                <TableHead>Premio</TableHead>
                                <TableHead className="text-right">
                                    Puntos
                                </TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {canjes.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        No hay canjes.
                                    </TableCell>
                                </TableRow>
                            )}
                            {canjes.data.map((c) => (
                                <TableRow key={c.id}>
                                    <TableCell className="font-medium">
                                        {c.folio}
                                        <span className="block text-xs font-normal text-muted-foreground">
                                            {fechaHora(c.fecha)}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        {c.cliente}
                                        <span className="block text-xs text-muted-foreground">
                                            {c.correo}
                                            {c.sucursal && ` · ${c.sucursal}`}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        {c.premio}
                                        <span className="block text-xs text-muted-foreground">
                                            {c.bolsa}
                                        </span>
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {entero(c.puntos)}
                                    </TableCell>
                                    <TableCell>
                                        <Estado
                                            clave={c.estado}
                                            nombre={c.estado_nombre}
                                        />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {puedeEditar &&
                                            c.siguientes.length > 0 && (
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger
                                                        asChild
                                                    >
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                        >
                                                            Cambiar estado
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        {c.siguientes.map(
                                                            (s) => (
                                                                <DropdownMenuItem
                                                                    key={
                                                                        s.clave
                                                                    }
                                                                    onSelect={() =>
                                                                        mover(
                                                                            c,
                                                                            s,
                                                                        )
                                                                    }
                                                                >
                                                                    {s.nombre}
                                                                </DropdownMenuItem>
                                                            ),
                                                        )}
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
                <Paginacion pagina={canjes} />
            </div>
        </>
    );
}

Canjes.layout = {
    breadcrumbs: [{ title: 'Canjes de puntos', href: rutaCanjes() }],
};
