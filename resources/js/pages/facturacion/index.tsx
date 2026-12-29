import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { CampoAreaTexto, CampoTexto } from '@/components/campos';
import Heading from '@/components/heading';
import Paginacion from '@/components/paginacion';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { fechaHora, pesos } from '@/lib/formato';
import { archivo, atender, index } from '@/routes/facturacion';
import { show as verPedido } from '@/routes/pedidos';
import type { Paginado } from '@/types';

type Solicitud = {
    id: number;
    pedido_id: number;
    folio: string;
    total: number;
    fecha: string | null;
    cliente: string;
    correo: string;
    sucursal: string | null;
    datos: Record<string, string | null> | null;
    notas: string | null;
    estado: string;
    respuesta: string | null;
    folio_fiscal: string | null;
    tiene_pdf: boolean;
    tiene_xml: boolean;
};

function Atender({
    solicitud,
    alCerrar,
}: {
    solicitud: Solicitud;
    alCerrar: () => void;
}) {
    const form = useForm<{
        estado: string;
        respuesta: string;
        folio_fiscal: string;
        pdf: File | null;
        xml: File | null;
    }>({
        estado: 'emitida',
        respuesta: '',
        folio_fiscal: '',
        pdf: null,
        xml: null,
    });
    const datos = solicitud.datos ?? {};

    return (
        <Dialog open onOpenChange={(a) => !a && alCerrar()}>
            <DialogContent>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(atender(solicitud.id).url, {
                            forceFormData: true,
                            preserveScroll: true,
                            onSuccess: alCerrar,
                        });
                    }}
                    className="space-y-4"
                >
                    <DialogHeader>
                        <DialogTitle>
                            Factura del pedido {solicitud.folio}
                        </DialogTitle>
                        <DialogDescription>
                            {solicitud.cliente} · {pesos(solicitud.total)}
                        </DialogDescription>
                    </DialogHeader>
                    <dl className="grid grid-cols-[8rem_1fr] gap-x-2 gap-y-1 rounded-md bg-muted/50 p-3 text-sm">
                        {Object.entries(datos)
                            .filter(([, v]) => v)
                            .map(([k, v]) => (
                                <div key={k} className="contents">
                                    <dt className="text-muted-foreground capitalize">
                                        {k.replaceAll('_', ' ')}
                                    </dt>
                                    <dd>{v}</dd>
                                </div>
                            ))}
                        {solicitud.notas && (
                            <>
                                <dt className="text-muted-foreground">Notas</dt>
                                <dd>{solicitud.notas}</dd>
                            </>
                        )}
                    </dl>
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={form.data.estado}
                        onValueChange={(v) => v && form.setData('estado', v)}
                    >
                        <ToggleGroupItem value="emitida" className="px-3">
                            Emitir
                        </ToggleGroupItem>
                        <ToggleGroupItem value="rechazada" className="px-3">
                            No se puede emitir
                        </ToggleGroupItem>
                    </ToggleGroup>
                    {form.data.estado === 'emitida' && (
                        <>
                            <CampoTexto
                                id="folio_fiscal"
                                etiqueta="Folio fiscal (UUID)"
                                valor={form.data.folio_fiscal}
                                onCambio={(v) =>
                                    form.setData('folio_fiscal', v)
                                }
                                error={form.errors.folio_fiscal}
                            />
                            <div className="space-y-2">
                                <Label htmlFor="pdf">PDF de la factura</Label>
                                <Input
                                    id="pdf"
                                    type="file"
                                    accept="application/pdf"
                                    onChange={(e) =>
                                        form.setData(
                                            'pdf',
                                            e.target.files?.[0] ?? null,
                                        )
                                    }
                                />
                                {form.errors.pdf && (
                                    <p className="text-sm text-red-600">
                                        {form.errors.pdf}
                                    </p>
                                )}
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="xml">XML (opcional)</Label>
                                <Input
                                    id="xml"
                                    type="file"
                                    accept=".xml,text/xml,application/xml"
                                    onChange={(e) =>
                                        form.setData(
                                            'xml',
                                            e.target.files?.[0] ?? null,
                                        )
                                    }
                                />
                                {form.errors.xml && (
                                    <p className="text-sm text-red-600">
                                        {form.errors.xml}
                                    </p>
                                )}
                            </div>
                        </>
                    )}
                    <CampoAreaTexto
                        id="respuesta"
                        etiqueta={
                            form.data.estado === 'rechazada'
                                ? 'Motivo para el cliente'
                                : 'Mensaje para el cliente (opcional)'
                        }
                        valor={form.data.respuesta}
                        onCambio={(v) => form.setData('respuesta', v)}
                        error={form.errors.respuesta}
                    />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={alCerrar}
                        >
                            Cancelar
                        </Button>
                        <Button disabled={form.processing}>
                            {form.data.estado === 'emitida'
                                ? 'Enviar factura'
                                : 'Avisar al cliente'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Facturacion({
    solicitudes,
    estado,
    q,
    estados,
    puedeEditar,
}: {
    solicitudes: Paginado<Solicitud>;
    estado: string;
    q: string;
    estados: { valor: string; nombre: string }[];
    puedeEditar: boolean;
}) {
    const [abierta, setAbierta] = useState<Solicitud | null>(null);
    const [busqueda, setBusqueda] = useState(q);
    const ir = (datos: Record<string, string>) =>
        router.get(index().url, datos, { preserveState: true });

    return (
        <>
            <Head title="Solicitudes de facturación" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Solicitudes de facturación"
                    description="Pedidos pagados que pidieron factura. Al emitirla, el cliente recibe un aviso y la descarga desde su historial."
                />
                <div className="flex flex-wrap items-center gap-3">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={estado}
                        onValueChange={(v) =>
                            v && ir({ estado: v, q: busqueda })
                        }
                    >
                        {estados.map((e) => (
                            <ToggleGroupItem
                                key={e.valor}
                                value={e.valor}
                                className="px-3"
                            >
                                {e.nombre}
                            </ToggleGroupItem>
                        ))}
                    </ToggleGroup>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            ir({ estado, q: busqueda });
                        }}
                    >
                        <Input
                            placeholder="Folio o cliente"
                            value={busqueda}
                            onChange={(e) => setBusqueda(e.target.value)}
                            className="w-56"
                            aria-label="Buscar"
                        />
                    </form>
                </div>
                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Pedido</TableHead>
                                <TableHead>Cliente</TableHead>
                                <TableHead>RFC</TableHead>
                                <TableHead className="text-right">
                                    Total
                                </TableHead>
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {solicitudes.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={5}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        No hay solicitudes.
                                    </TableCell>
                                </TableRow>
                            )}
                            {solicitudes.data.map((s) => (
                                <TableRow key={s.id}>
                                    <TableCell>
                                        <Link
                                            href={verPedido(s.pedido_id)}
                                            className="font-medium hover:underline"
                                        >
                                            {s.folio}
                                        </Link>
                                        <span className="block text-xs text-muted-foreground">
                                            {fechaHora(s.fecha)}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        {s.cliente}
                                        <span className="block text-xs text-muted-foreground">
                                            {s.correo}
                                            {s.sucursal && ` · ${s.sucursal}`}
                                        </span>
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {s.datos?.rfc ?? '—'}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {pesos(s.total)}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <div className="flex justify-end gap-1">
                                            {s.tiene_pdf && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    asChild
                                                >
                                                    <a
                                                        href={
                                                            archivo({
                                                                solicitud: s.id,
                                                                tipo: 'pdf',
                                                            }).url
                                                        }
                                                    >
                                                        PDF
                                                    </a>
                                                </Button>
                                            )}
                                            {s.tiene_xml && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    asChild
                                                >
                                                    <a
                                                        href={
                                                            archivo({
                                                                solicitud: s.id,
                                                                tipo: 'xml',
                                                            }).url
                                                        }
                                                    >
                                                        XML
                                                    </a>
                                                </Button>
                                            )}
                                            {puedeEditar && (
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    onClick={() =>
                                                        setAbierta(s)
                                                    }
                                                >
                                                    {s.estado === 'pendiente'
                                                        ? 'Atender'
                                                        : 'Corregir'}
                                                </Button>
                                            )}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
                <Paginacion pagina={solicitudes} />
            </div>
            {abierta && (
                <Atender
                    solicitud={abierta}
                    alCerrar={() => setAbierta(null)}
                />
            )}
        </>
    );
}

Facturacion.layout = {
    breadcrumbs: [{ title: 'Solicitudes de facturación', href: index() }],
};
