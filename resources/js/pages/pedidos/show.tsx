import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, FileText, Printer } from 'lucide-react';
import { useState } from 'react';
import { Estado } from '@/components/estado';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { fechaHora, pesos } from '@/lib/formato';
import { cancelar, envio, index, pago, pdf } from '@/routes/pedidos';

type Direccion = Record<string, string | null> | null;

type Pedido = {
    id: number;
    folio: string;
    canal: string;
    fecha: string | null;
    cliente: {
        id: number;
        nombre: string;
        correo: string | null;
        numero: string | null;
        farmacia: string | null;
        telefono: string | null;
    };
    sucursal: string | null;
    vendedor: string | null;
    capturado_por: string | null;
    forma_pago: string | null;
    entrega: string;
    comprobante: string;
    estado_pago: { clave: string | null; nombre: string | null };
    estado_envio: { id: number; clave: string | null; nombre: string | null };
    direccion_envio: Direccion;
    datos_facturacion: Direccion;
    notas: string | null;
    totales: {
        subtotal: number;
        descuento: number;
        iva: number;
        total: number;
    };
    lineas: {
        id: number;
        sku: string;
        nombre: string;
        laboratorio: string | null;
        cantidad: number;
        precio_con_iva: number;
        promocion: string | null;
        descuento: number;
        total: number;
    }[];
    pagos: {
        id: number;
        pasarela: string;
        referencia: string | null;
        estado: string;
        monto: number;
        fecha: string | null;
    }[];
};

const ESTADOS_PAGO_LINEA: Record<string, string> = {
    pendiente: 'Pendiente',
    aprobado: 'Aprobado',
    rechazado: 'Rechazado',
    reembolsado: 'Reembolsado',
};

function direccion(d: Direccion): string {
    if (!d) {
        return '';
    }

    return [
        d.calle,
        d.numero_exterior,
        d.numero_interior ? `Int. ${d.numero_interior}` : null,
        d.colonia,
        d.codigo_postal,
        d.ciudad,
        d.estado,
    ]
        .filter(Boolean)
        .join(', ');
}

function Dato({ titulo, valor }: { titulo: string; valor: React.ReactNode }) {
    return (
        <div>
            <dt className="text-xs text-muted-foreground">{titulo}</dt>
            <dd className="text-sm">{valor || '—'}</dd>
        </div>
    );
}

export default function MostrarPedido({
    pedido,
    estadosEnvio,
    puede,
}: {
    pedido: Pedido;
    estadosEnvio: { id: number; clave: string; nombre: string }[];
    puede: { editar: boolean; pagos: boolean };
}) {
    const formEnvio = useForm({ estado_envio_id: pedido.estado_envio.id });
    const formPago = useForm({ referencia: '' });
    const formCancelar = useForm({ motivo: '' });
    const [dialogo, setDialogo] = useState<'pago' | 'cancelar' | null>(null);
    const cerrado = ['pagado', 'cancelado', 'reembolsado'].includes(
        pedido.estado_pago.clave ?? '',
    );

    return (
        <>
            <Head title={`Pedido ${pedido.folio}`} />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Link
                            href={index()}
                            className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                        >
                            <ArrowLeft className="size-4" /> Pedidos
                        </Link>
                        <h1 className="text-xl font-semibold">
                            Pedido {pedido.folio}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {fechaHora(pedido.fecha)} · {pedido.sucursal}
                        </p>
                        <div className="mt-2 flex gap-2">
                            <Estado {...pedido.estado_pago} />
                            <Estado {...pedido.estado_envio} />
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" asChild>
                            <a
                                href={pdf(pedido.id).url}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <FileText /> PDF
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <a
                                href={
                                    pdf(pedido.id, {
                                        query: { formato: 'ticket' },
                                    }).url
                                }
                                target="_blank"
                                rel="noreferrer"
                            >
                                <Printer /> Ticket
                            </a>
                        </Button>
                        {puede.pagos && !cerrado && (
                            <Dialog
                                open={dialogo === 'pago'}
                                onOpenChange={(a) =>
                                    setDialogo(a ? 'pago' : null)
                                }
                            >
                                <DialogTrigger asChild>
                                    <Button>Confirmar pago</Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <DialogHeader>
                                        <DialogTitle>
                                            Confirmar pago
                                        </DialogTitle>
                                        <DialogDescription>
                                            Úsalo cuando el dinero ya está en la
                                            cuenta (transferencia o depósito).
                                            El pedido queda pagado por{' '}
                                            {pesos(pedido.totales.total)}.
                                        </DialogDescription>
                                    </DialogHeader>
                                    <form
                                        id="form-pago"
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            formPago.post(pago(pedido.id).url, {
                                                preserveScroll: true,
                                                onSuccess: () =>
                                                    setDialogo(null),
                                            });
                                        }}
                                        className="space-y-2"
                                    >
                                        <Label htmlFor="referencia">
                                            Referencia o folio del banco
                                        </Label>
                                        <Input
                                            id="referencia"
                                            value={formPago.data.referencia}
                                            onChange={(e) =>
                                                formPago.setData(
                                                    'referencia',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={formPago.errors.referencia}
                                        />
                                    </form>
                                    <DialogFooter>
                                        <Button
                                            type="submit"
                                            form="form-pago"
                                            disabled={formPago.processing}
                                        >
                                            Confirmar
                                        </Button>
                                    </DialogFooter>
                                </DialogContent>
                            </Dialog>
                        )}
                        {puede.editar && !cerrado && (
                            <Dialog
                                open={dialogo === 'cancelar'}
                                onOpenChange={(a) =>
                                    setDialogo(a ? 'cancelar' : null)
                                }
                            >
                                <DialogTrigger asChild>
                                    <Button variant="destructive">
                                        Cancelar pedido
                                    </Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <DialogHeader>
                                        <DialogTitle>
                                            Cancelar pedido {pedido.folio}
                                        </DialogTitle>
                                        <DialogDescription>
                                            El pedido queda cancelado y se
                                            quitan sus puntos pendientes. No se
                                            puede deshacer.
                                        </DialogDescription>
                                    </DialogHeader>
                                    <form
                                        id="form-cancelar"
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            formCancelar.post(
                                                cancelar(pedido.id).url,
                                                {
                                                    preserveScroll: true,
                                                    onSuccess: () =>
                                                        setDialogo(null),
                                                },
                                            );
                                        }}
                                        className="space-y-2"
                                    >
                                        <Label htmlFor="motivo">Motivo</Label>
                                        <Input
                                            id="motivo"
                                            value={formCancelar.data.motivo}
                                            onChange={(e) =>
                                                formCancelar.setData(
                                                    'motivo',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                        />
                                        <InputError
                                            message={formCancelar.errors.motivo}
                                        />
                                    </form>
                                    <DialogFooter>
                                        <Button
                                            type="submit"
                                            form="form-cancelar"
                                            variant="destructive"
                                            disabled={formCancelar.processing}
                                        >
                                            Cancelar pedido
                                        </Button>
                                    </DialogFooter>
                                </DialogContent>
                            </Dialog>
                        )}
                    </div>
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="text-base">
                                Productos
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Producto</TableHead>
                                        <TableHead className="text-right">
                                            Cant.
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Precio
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Importe
                                        </TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {pedido.lineas.map((linea) => (
                                        <TableRow key={linea.id}>
                                            <TableCell>
                                                {linea.nombre}
                                                <div className="text-xs text-muted-foreground">
                                                    {linea.sku}
                                                    {linea.laboratorio &&
                                                        ` · ${linea.laboratorio}`}
                                                </div>
                                                {linea.promocion && (
                                                    <div className="text-xs font-medium text-red-600">
                                                        {linea.promocion}
                                                        {linea.descuento > 0 &&
                                                            ` (−${pesos(linea.descuento)})`}
                                                    </div>
                                                )}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {linea.cantidad}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {pesos(linea.precio_con_iva)}
                                            </TableCell>
                                            <TableCell className="text-right font-medium tabular-nums">
                                                {pesos(linea.total)}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                            <dl className="mt-4 ml-auto w-64 space-y-1 text-sm">
                                <div className="flex justify-between">
                                    <dt>Subtotal</dt>
                                    <dd>{pesos(pedido.totales.subtotal)}</dd>
                                </div>
                                <div className="flex justify-between">
                                    <dt>IVA</dt>
                                    <dd>{pesos(pedido.totales.iva)}</dd>
                                </div>
                                {pedido.totales.descuento > 0 && (
                                    <div className="flex justify-between text-muted-foreground">
                                        <dt>Ahorro</dt>
                                        <dd>
                                            {pesos(pedido.totales.descuento)}
                                        </dd>
                                    </div>
                                )}
                                <div className="flex justify-between text-base font-semibold">
                                    <dt>Total</dt>
                                    <dd>{pesos(pedido.totales.total)}</dd>
                                </div>
                            </dl>
                        </CardContent>
                    </Card>

                    <div className="space-y-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Cliente
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <dl className="grid gap-3">
                                    <Dato
                                        titulo="Nombre"
                                        valor={pedido.cliente.nombre}
                                    />
                                    <Dato
                                        titulo="Farmacia"
                                        valor={pedido.cliente.farmacia}
                                    />
                                    <Dato
                                        titulo="Número de cliente"
                                        valor={pedido.cliente.numero}
                                    />
                                    <Dato
                                        titulo="Correo"
                                        valor={pedido.cliente.correo}
                                    />
                                    <Dato
                                        titulo="Teléfono"
                                        valor={pedido.cliente.telefono}
                                    />
                                    {pedido.vendedor && (
                                        <Dato
                                            titulo="Asistente de compra"
                                            valor={pedido.vendedor}
                                        />
                                    )}
                                    {pedido.capturado_por && (
                                        <Dato
                                            titulo="Capturó"
                                            valor={pedido.capturado_por}
                                        />
                                    )}
                                </dl>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Entrega y pago
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                <dl className="grid gap-3">
                                    <Dato
                                        titulo="Entrega"
                                        valor={pedido.entrega}
                                    />
                                    {pedido.direccion_envio && (
                                        <Dato
                                            titulo="Dirección"
                                            valor={direccion(
                                                pedido.direccion_envio,
                                            )}
                                        />
                                    )}
                                    <Dato
                                        titulo="Comprobante"
                                        valor={pedido.comprobante}
                                    />
                                    {pedido.datos_facturacion && (
                                        <Dato
                                            titulo="Facturar a"
                                            valor={`${pedido.datos_facturacion.razon_social ?? ''} · ${pedido.datos_facturacion.rfc ?? ''}`}
                                        />
                                    )}
                                    <Dato
                                        titulo="Forma de pago"
                                        valor={pedido.forma_pago}
                                    />
                                    {pedido.notas && (
                                        <Dato
                                            titulo="Notas"
                                            valor={pedido.notas}
                                        />
                                    )}
                                </dl>
                                {puede.editar && (
                                    <form
                                        className="flex items-end gap-2 border-t pt-3"
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            formEnvio.patch(
                                                envio(pedido.id).url,
                                                {
                                                    preserveScroll: true,
                                                },
                                            );
                                        }}
                                    >
                                        <div className="flex-1 space-y-1">
                                            <Label>Estado de envío</Label>
                                            <Select
                                                value={String(
                                                    formEnvio.data
                                                        .estado_envio_id,
                                                )}
                                                onValueChange={(v) =>
                                                    formEnvio.setData(
                                                        'estado_envio_id',
                                                        Number(v),
                                                    )
                                                }
                                            >
                                                <SelectTrigger aria-label="Estado de envío">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {estadosEnvio.map((e) => (
                                                        <SelectItem
                                                            key={e.id}
                                                            value={String(e.id)}
                                                        >
                                                            {e.nombre}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                        <Button
                                            variant="outline"
                                            disabled={
                                                formEnvio.processing ||
                                                formEnvio.data
                                                    .estado_envio_id ===
                                                    pedido.estado_envio.id
                                            }
                                        >
                                            Guardar
                                        </Button>
                                    </form>
                                )}
                            </CardContent>
                        </Card>

                        {pedido.pagos.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Pagos
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <ul className="space-y-2 text-sm">
                                        {pedido.pagos.map((p) => (
                                            <li
                                                key={p.id}
                                                className="flex justify-between gap-2"
                                            >
                                                <span>
                                                    {p.pasarela}
                                                    <span className="block text-xs text-muted-foreground">
                                                        {fechaHora(p.fecha)}
                                                    </span>
                                                </span>
                                                <span className="text-right">
                                                    {pesos(p.monto)}
                                                    <span className="block text-xs text-muted-foreground">
                                                        {ESTADOS_PAGO_LINEA[
                                                            p.estado
                                                        ] ?? p.estado}
                                                    </span>
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </CardContent>
                            </Card>
                        )}
                    </div>
                </div>
            </div>
        </>
    );
}

MostrarPedido.layout = {
    breadcrumbs: [{ title: 'Pedidos', href: index() }],
};
