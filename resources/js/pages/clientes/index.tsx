import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Estado } from '@/components/estado';
import { FiltroSelect } from '@/components/filtro-select';
import { BotonExportar } from '@/components/boton-exportar';
import Heading from '@/components/heading';
import Paginacion from '@/components/paginacion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { entero, fecha } from '@/lib/formato';
import { index, revisar, show } from '@/routes/clientes';
import type { Paginado } from '@/types';

type Cliente = {
    id: number;
    nombre: string;
    correo: string;
    farmacia: string | null;
    numero: string | null;
    sucursal: string | null;
    ruta: string | null;
    vendedor: string | null;
    estado: 'pendiente' | 'aprobado' | 'rechazado';
    activo: boolean;
    pedidos: number;
    ultimo_pedido: string | null;
    puntos: number | null;
    registrado: string | null;
};

const ESTADOS = [
    { valor: 'pendiente', nombre: 'Por aprobar' },
    { valor: 'aprobado', nombre: 'Aprobados' },
    { valor: 'rechazado', nombre: 'Rechazados' },
];

const NOMBRE_ESTADO: Record<string, string> = {
    pendiente: 'Por aprobar',
    aprobado: 'Aprobado',
    rechazado: 'Rechazado',
};

export default function Clientes({
    clientes,
    filtros,
    segmentos,
    rutas,
    puedeEditar,
    puedeExportar,
}: {
    clientes: Paginado<Cliente>;
    filtros: { q: string; estado: string; ruta: string; segmento: string };
    rutas: { id: number; nombre: string }[];
    segmentos: { valor: string; nombre: string }[];
    puedeEditar: boolean;
    puedeExportar: boolean;
}) {
    const [valores, setValores] = useState(filtros);

    const aplicar = (cambios: Partial<typeof filtros> = {}) => {
        const nuevos = { ...valores, ...cambios };
        setValores(nuevos);
        router.get(
            index().url,
            Object.fromEntries(
                Object.entries(nuevos).filter(([, v]) => v !== ''),
            ),
            { preserveState: true, preserveScroll: true },
        );
    };

    const decidir = (cliente: Cliente, decision: 'aprobar' | 'rechazar') => {
        const pregunta =
            decision === 'aprobar'
                ? `¿Aprobar a ${cliente.nombre}? Podrá comprar de inmediato.`
                : `¿Rechazar el registro de ${cliente.nombre}?`;

        if (window.confirm(pregunta)) {
            router.post(
                revisar(cliente.id).url,
                { decision },
                { preserveScroll: true },
            );
        }
    };

    return (
        <>
            <Head title="Clientes" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Clientes"
                        description="Cuentas de la tienda. Los registros nuevos esperan aprobación de su sucursal."
                    />
                    {puedeExportar && <BotonExportar />}
                </div>

                <form
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        aplicar();
                    }}
                    className="flex flex-wrap gap-2"
                >
                    <div className="relative min-w-64 flex-1">
                        <Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                        <Input
                            value={valores.q}
                            onChange={(e) =>
                                setValores({ ...valores, q: e.target.value })
                            }
                            placeholder="Buscar por nombre, correo, número, farmacia o RFC"
                            className="pl-8"
                            aria-label="Buscar"
                        />
                    </div>
                    <FiltroSelect
                        etiqueta="Estado"
                        todos="Todos los estados"
                        valor={valores.estado}
                        onCambio={(v) => aplicar({ estado: v })}
                        opciones={ESTADOS}
                    />
                    <FiltroSelect
                        etiqueta="Segmento"
                        todos="Todos los segmentos"
                        className="w-64"
                        valor={valores.segmento}
                        onCambio={(v) => aplicar({ segmento: v })}
                        opciones={segmentos}
                    />
                    {rutas.length > 0 && (
                        <FiltroSelect
                            etiqueta="Ruta"
                            todos="Todas las rutas"
                            valor={valores.ruta}
                            onCambio={(v) => aplicar({ ruta: v })}
                            opciones={rutas.map((r) => ({
                                valor: String(r.id),
                                nombre: r.nombre,
                            }))}
                        />
                    )}
                    <Button variant="outline">Buscar</Button>
                </form>

                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Cliente</TableHead>
                                <TableHead>Sucursal</TableHead>
                                <TableHead>Ruta y asistente</TableHead>
                                <TableHead className="text-right">
                                    Pedidos
                                </TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {clientes.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        No hay clientes con estos filtros.
                                    </TableCell>
                                </TableRow>
                            )}
                            {clientes.data.map((c) => (
                                <TableRow key={c.id}>
                                    <TableCell>
                                        <Link
                                            href={show(c.id)}
                                            className="font-medium hover:underline"
                                        >
                                            {c.nombre}
                                        </Link>
                                        <div className="text-xs text-muted-foreground">
                                            {[c.farmacia, c.numero, c.correo]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </div>
                                    </TableCell>
                                    <TableCell>{c.sucursal ?? '—'}</TableCell>
                                    <TableCell className="text-sm">
                                        {c.ruta ?? '—'}
                                        <div className="text-xs text-muted-foreground">
                                            {c.vendedor ?? 'Sin asistente'}
                                        </div>
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {c.pedidos}
                                        <div className="text-xs text-muted-foreground">
                                            {c.ultimo_pedido
                                                ? fecha(c.ultimo_pedido)
                                                : 'Sin compras'}
                                        </div>
                                        {c.puntos !== null && (
                                            <div className="text-xs text-muted-foreground">
                                                {entero(c.puntos)} pts
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex flex-col items-start gap-1">
                                            <Estado
                                                clave={c.estado}
                                                nombre={NOMBRE_ESTADO[c.estado]}
                                            />
                                            {!c.activo && (
                                                <Estado
                                                    clave="inactivo"
                                                    nombre="Suspendido"
                                                />
                                            )}
                                        </div>
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {puedeEditar &&
                                        c.estado === 'pendiente' ? (
                                            <div className="flex justify-end gap-1">
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        decidir(c, 'aprobar')
                                                    }
                                                >
                                                    Aprobar
                                                </Button>
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        decidir(c, 'rechazar')
                                                    }
                                                >
                                                    Rechazar
                                                </Button>
                                            </div>
                                        ) : (
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                asChild
                                            >
                                                <Link href={show(c.id)}>
                                                    Ver
                                                </Link>
                                            </Button>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                <Paginacion pagina={clientes} />
            </div>
        </>
    );
}

Clientes.layout = {
    breadcrumbs: [{ title: 'Clientes', href: index() }],
};
