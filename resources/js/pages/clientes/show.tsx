import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { FormEvent } from 'react';
import { CampoCasilla, CampoSelect, CampoTexto } from '@/components/campos';
import { Estado } from '@/components/estado';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { fecha, fechaHora, pesos } from '@/lib/formato';
import { index, revisar, update } from '@/routes/clientes';
import { ajuste } from '@/routes/lealtad';
import { show as verPedido } from '@/routes/pedidos';

type Opcion = { id: number; nombre: string };

type Cliente = {
    id: number;
    nombre: string;
    correo: string;
    activo: boolean;
    sucursal_id: number | null;
    registrado: string | null;
    numero: string | null;
    apellidos: string | null;
    nombre_farmacia: string | null;
    rfc: string | null;
    celular: string | null;
    telefono: string | null;
    ruta_id: number | null;
    lista_precio_id: number | null;
    vendedor_id: number | null;
    restringido: boolean;
    estado: 'pendiente' | 'aprobado' | 'rechazado';
    aprobado_en: string | null;
    direcciones: { id: number; texto: string }[];
    facturacion: { id: number; texto: string }[];
};

const NOMBRE_ESTADO = {
    pendiente: 'Por aprobar',
    aprobado: 'Aprobado',
    rechazado: 'Rechazado',
};

const opciones = (lista: Opcion[]) =>
    lista.map((o) => ({ valor: String(o.id), nombre: o.nombre }));

export default function MostrarCliente({
    cliente,
    pedidos,
    sucursales,
    rutas,
    vendedores,
    listas,
    puedeEditar,
    lealtad,
}: {
    cliente: Cliente;
    pedidos: {
        id: number;
        folio: string;
        fecha: string | null;
        total: number;
        estado_pago: { clave: string | null; nombre: string | null };
    }[];
    sucursales: Opcion[];
    rutas: Opcion[];
    vendedores: Opcion[];
    listas: Opcion[];
    puedeEditar: boolean;
    lealtad: {
        bolsas: {
            id: number;
            nombre: string;
            disponibles: number;
            pendientes: number;
        }[];
        movimientos: {
            id: number;
            fecha: string | null;
            bolsa: string;
            tipo: string;
            estado: string;
            puntos: number;
            pedido_id: number | null;
            campana: string | null;
            notas: string | null;
            vence: string | null;
        }[];
        puedeAjustar: boolean;
    } | null;
}) {
    const formAjuste = useForm({
        bolsa_id: String(lealtad?.bolsas[0]?.id ?? ''),
        puntos: '',
        motivo: '',
        dias_vigencia: '',
    });
    const form = useForm({
        nombre: cliente.nombre,
        correo: cliente.correo,
        sucursal_id: String(cliente.sucursal_id ?? ''),
        numero: cliente.numero ?? '',
        apellidos: cliente.apellidos ?? '',
        nombre_farmacia: cliente.nombre_farmacia ?? '',
        rfc: cliente.rfc ?? '',
        celular: cliente.celular ?? '',
        telefono: cliente.telefono ?? '',
        ruta_id: String(cliente.ruta_id ?? ''),
        vendedor_id: String(cliente.vendedor_id ?? ''),
        lista_precio_id: String(cliente.lista_precio_id ?? ''),
        restringido: cliente.restringido,
        activo: cliente.activo,
    });

    const guardar = (evento: FormEvent) => {
        evento.preventDefault();
        form.transform((d) => ({
            ...d,
            ruta_id: d.ruta_id || null,
            vendedor_id: d.vendedor_id || null,
            lista_precio_id: d.lista_precio_id || null,
        }));
        form.put(update(cliente.id).url, { preserveScroll: true });
    };

    const decidir = (decision: 'aprobar' | 'rechazar') => {
        const motivo =
            decision === 'rechazar'
                ? window.prompt('Motivo (se le manda al cliente, opcional):')
                : '';

        if (motivo === null) {
            return;
        }

        router.post(
            revisar(cliente.id).url,
            { decision, motivo },
            { preserveScroll: true },
        );
    };

    const campo = (nombre: keyof typeof form.data) => ({
        id: nombre,
        valor: String(form.data[nombre]),
        onCambio: (v: string) => form.setData(nombre, v as never),
        error: form.errors[nombre],
    });

    return (
        <>
            <Head title={cliente.nombre} />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Link
                            href={index()}
                            className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                        >
                            <ArrowLeft className="size-4" /> Clientes
                        </Link>
                        <h1 className="text-xl font-semibold">
                            {cliente.nombre} {cliente.apellidos}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Registrado el {fecha(cliente.registrado)}
                            {cliente.aprobado_en &&
                                ` · revisado el ${fecha(cliente.aprobado_en)}`}
                        </p>
                        <div className="mt-2">
                            <Estado
                                clave={cliente.estado}
                                nombre={NOMBRE_ESTADO[cliente.estado]}
                            />
                        </div>
                    </div>
                    {puedeEditar && cliente.estado !== 'aprobado' && (
                        <div className="flex gap-2">
                            <Button onClick={() => decidir('aprobar')}>
                                Aprobar
                            </Button>
                            {cliente.estado === 'pendiente' && (
                                <Button
                                    variant="outline"
                                    onClick={() => decidir('rechazar')}
                                >
                                    Rechazar
                                </Button>
                            )}
                        </div>
                    )}
                </div>

                <div className="grid gap-4 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="text-base">Datos</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={guardar} className="space-y-4">
                                <fieldset
                                    disabled={!puedeEditar}
                                    className="grid gap-4 sm:grid-cols-2"
                                >
                                    <CampoTexto
                                        etiqueta="Nombre"
                                        requerido
                                        {...campo('nombre')}
                                    />
                                    <CampoTexto
                                        etiqueta="Apellidos"
                                        {...campo('apellidos')}
                                    />
                                    <CampoTexto
                                        etiqueta="Correo"
                                        tipo="email"
                                        requerido
                                        {...campo('correo')}
                                    />
                                    <CampoTexto
                                        etiqueta="Número de cliente"
                                        {...campo('numero')}
                                    />
                                    <CampoTexto
                                        etiqueta="Farmacia"
                                        {...campo('nombre_farmacia')}
                                    />
                                    <CampoTexto
                                        etiqueta="RFC"
                                        {...campo('rfc')}
                                    />
                                    <CampoTexto
                                        etiqueta="Celular"
                                        {...campo('celular')}
                                    />
                                    <CampoTexto
                                        etiqueta="Teléfono"
                                        {...campo('telefono')}
                                    />
                                    <CampoSelect
                                        etiqueta="Sucursal"
                                        opciones={opciones(sucursales)}
                                        ayuda="El cliente compra solo en su sucursal."
                                        {...campo('sucursal_id')}
                                    />
                                    <CampoSelect
                                        etiqueta="Ruta"
                                        ninguno="Sin ruta"
                                        opciones={opciones(rutas)}
                                        {...campo('ruta_id')}
                                    />
                                    <CampoSelect
                                        etiqueta="Asistente de compra"
                                        ninguno="Sin asistente"
                                        opciones={opciones(vendedores)}
                                        {...campo('vendedor_id')}
                                    />
                                    {listas.length > 0 && (
                                        <CampoSelect
                                            etiqueta="Lista de precios"
                                            ninguno="La de su ruta o sucursal"
                                            opciones={opciones(listas)}
                                            {...campo('lista_precio_id')}
                                        />
                                    )}
                                    <div className="space-y-3 sm:col-span-2">
                                        <CampoCasilla
                                            id="activo"
                                            etiqueta="Cuenta activa"
                                            ayuda="Si la desactivas, se cierran sus sesiones y no puede entrar."
                                            marcado={form.data.activo}
                                            onCambio={(v) =>
                                                form.setData('activo', v)
                                            }
                                        />
                                        <CampoCasilla
                                            id="restringido"
                                            etiqueta="Restringido"
                                            ayuda="Marca de los sistemas anteriores para clientes con condiciones especiales."
                                            marcado={form.data.restringido}
                                            onCambio={(v) =>
                                                form.setData('restringido', v)
                                            }
                                        />
                                    </div>
                                </fieldset>
                                {puedeEditar && (
                                    <Button disabled={form.processing}>
                                        Guardar
                                    </Button>
                                )}
                            </form>
                        </CardContent>
                    </Card>

                    <div className="space-y-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Últimos pedidos
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                {pedidos.length === 0 && (
                                    <p className="text-sm text-muted-foreground">
                                        Aún no compra.
                                    </p>
                                )}
                                <ul className="space-y-2 text-sm">
                                    {pedidos.map((p) => (
                                        <li
                                            key={p.id}
                                            className="flex items-center justify-between gap-2"
                                        >
                                            <Link
                                                href={verPedido(p.id)}
                                                className="hover:underline"
                                            >
                                                {p.folio}
                                                <span className="block text-xs text-muted-foreground">
                                                    {fechaHora(p.fecha)}
                                                </span>
                                            </Link>
                                            <span className="text-right">
                                                {pesos(p.total)}
                                                <span className="block">
                                                    <Estado
                                                        {...p.estado_pago}
                                                    />
                                                </span>
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            </CardContent>
                        </Card>
                        {lealtad && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Puntos
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    <ul className="space-y-1 text-sm">
                                        {lealtad.bolsas.map((b) => (
                                            <li
                                                key={b.id}
                                                className="flex justify-between"
                                            >
                                                <span>{b.nombre}</span>
                                                <span className="tabular-nums">
                                                    {b.disponibles} pts
                                                    {b.pendientes > 0 && (
                                                        <span className="text-muted-foreground">
                                                            {' '}
                                                            (+{
                                                                b.pendientes
                                                            }{' '}
                                                            pendientes)
                                                        </span>
                                                    )}
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                    {lealtad.puedeAjustar &&
                                        lealtad.bolsas.length > 0 && (
                                            <form
                                                className="space-y-2 border-t pt-3"
                                                onSubmit={(e) => {
                                                    e.preventDefault();
                                                    formAjuste.post(
                                                        ajuste(cliente.id).url,
                                                        {
                                                            preserveScroll: true,
                                                            onSuccess: () =>
                                                                formAjuste.reset(
                                                                    'puntos',
                                                                    'motivo',
                                                                    'dias_vigencia',
                                                                ),
                                                        },
                                                    );
                                                }}
                                            >
                                                <CampoSelect
                                                    id="bolsa_id"
                                                    etiqueta="Bolsa"
                                                    valor={
                                                        formAjuste.data.bolsa_id
                                                    }
                                                    onCambio={(v) =>
                                                        formAjuste.setData(
                                                            'bolsa_id',
                                                            v,
                                                        )
                                                    }
                                                    opciones={lealtad.bolsas.map(
                                                        (b) => ({
                                                            valor: String(b.id),
                                                            nombre: b.nombre,
                                                        }),
                                                    )}
                                                />
                                                <CampoTexto
                                                    id="puntos"
                                                    etiqueta="Puntos (negativo para quitar)"
                                                    tipo="number"
                                                    valor={
                                                        formAjuste.data.puntos
                                                    }
                                                    onCambio={(v) =>
                                                        formAjuste.setData(
                                                            'puntos',
                                                            v,
                                                        )
                                                    }
                                                    error={
                                                        formAjuste.errors.puntos
                                                    }
                                                />
                                                <CampoTexto
                                                    id="motivo"
                                                    etiqueta="Motivo"
                                                    valor={
                                                        formAjuste.data.motivo
                                                    }
                                                    onCambio={(v) =>
                                                        formAjuste.setData(
                                                            'motivo',
                                                            v,
                                                        )
                                                    }
                                                    error={
                                                        formAjuste.errors.motivo
                                                    }
                                                />
                                                <CampoTexto
                                                    id="dias_vigencia"
                                                    etiqueta="Días que duran (vacío = no vencen)"
                                                    tipo="number"
                                                    min={1}
                                                    valor={
                                                        formAjuste.data
                                                            .dias_vigencia
                                                    }
                                                    onCambio={(v) =>
                                                        formAjuste.setData(
                                                            'dias_vigencia',
                                                            v,
                                                        )
                                                    }
                                                    error={
                                                        formAjuste.errors
                                                            .dias_vigencia
                                                    }
                                                />
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={
                                                        formAjuste.processing
                                                    }
                                                >
                                                    Ajustar puntos
                                                </Button>
                                            </form>
                                        )}
                                    {lealtad.movimientos.length > 0 && (
                                        <details className="border-t pt-3 text-sm">
                                            <summary className="cursor-pointer font-medium">
                                                Últimos movimientos
                                            </summary>
                                            <ul className="mt-2 max-h-80 space-y-2 overflow-y-auto">
                                                {lealtad.movimientos.map(
                                                    (m) => (
                                                        <li
                                                            key={m.id}
                                                            className="flex justify-between gap-2"
                                                        >
                                                            <span>
                                                                {m.tipo} ·{' '}
                                                                {m.estado}
                                                                <span className="block text-xs text-muted-foreground">
                                                                    {[
                                                                        fecha(
                                                                            m.fecha,
                                                                        ),
                                                                        m.bolsa,
                                                                        m.campana,
                                                                        m.notas,
                                                                        m.vence &&
                                                                            `vence ${fecha(m.vence)}`,
                                                                    ]
                                                                        .filter(
                                                                            Boolean,
                                                                        )
                                                                        .join(
                                                                            ' · ',
                                                                        )}
                                                                </span>
                                                            </span>
                                                            <span className="tabular-nums">
                                                                {m.puntos > 0
                                                                    ? '+'
                                                                    : ''}
                                                                {m.puntos}
                                                            </span>
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        </details>
                                    )}
                                </CardContent>
                            </Card>
                        )}
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Direcciones y facturación
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2 text-sm">
                                {cliente.direcciones.map((d) => (
                                    <p key={`d${d.id}`}>{d.texto}</p>
                                ))}
                                {cliente.facturacion.map((f) => (
                                    <p
                                        key={`f${f.id}`}
                                        className="text-muted-foreground"
                                    >
                                        {f.texto}
                                    </p>
                                ))}
                                {cliente.direcciones.length +
                                    cliente.facturacion.length ===
                                    0 && (
                                    <p className="text-muted-foreground">
                                        Sin datos guardados.
                                    </p>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </>
    );
}

MostrarCliente.layout = {
    breadcrumbs: [{ title: 'Clientes', href: index() }],
};
