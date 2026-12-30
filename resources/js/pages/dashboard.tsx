import { Head, router } from '@inertiajs/react';
import { ClipboardList, PiggyBank, Receipt, Users, Wallet } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { entero, fecha, pesos } from '@/lib/formato';
import { dashboard } from '@/routes';

type Metricas = {
    periodo: { desde: string; hasta: string; dias: number };
    resumen: {
        ventas: number;
        pedidos: number;
        ticket: number;
        clientes_compraron: number;
        clientes_nuevos: number;
        ganancia: number | null;
    };
    cambio: { ventas: number | null; pedidos: number | null };
    por_dia: { fecha: string; ventas: number; pedidos: number }[];
    por_sucursal: { sucursal: string; ventas: number; pedidos: number }[];
    top_productos: {
        producto: string;
        sku: string;
        piezas: number;
        ventas: number;
    }[];
    estados_envio: { clave: string; nombre: string; pedidos: number }[];
};

type Filtro = { dias: number | null; desde: string; hasta: string };

function Cambio({ valor }: { valor: number | null }) {
    if (valor === null) {
        return null;
    }

    const sube = valor >= 0;

    return (
        <span
            className={
                sube
                    ? 'text-emerald-600 dark:text-emerald-400'
                    : 'text-red-600 dark:text-red-400'
            }
        >
            {sube ? '▲' : '▼'} {Math.abs(valor)}% vs periodo anterior
        </span>
    );
}

function Indicador({
    titulo,
    valor,
    pie,
    icono: Icono,
    tono,
}: {
    titulo: string;
    valor: string;
    pie?: React.ReactNode;
    icono: LucideIcon;
    /** Color de la marca, del 1 al 5. */
    tono: number;
}) {
    return (
        <Card className="gap-2 py-5">
            <CardHeader className="flex-row items-center justify-between px-5">
                <CardTitle className="text-sm font-medium text-muted-foreground">
                    {titulo}
                </CardTitle>
                <span
                    className="flex size-10 items-center justify-center rounded-xl"
                    style={{
                        backgroundColor: `var(--chart-${tono}-suave)`,
                        color: `var(--chart-${tono}-texto)`,
                    }}
                >
                    <Icono className="size-5" />
                </span>
            </CardHeader>
            <CardContent className="px-5">
                <div className="text-3xl font-semibold tracking-tight tabular-nums">
                    {valor}
                </div>
                {pie && <div className="mt-1 text-xs">{pie}</div>}
            </CardContent>
        </Card>
    );
}

function GraficaVentas({ datos }: { datos: Metricas['por_dia'] }) {
    const [activo, setActivo] = useState<number | null>(null);
    const maximo = Math.max(1, ...datos.map((d) => d.ventas));
    const ancho = 100 / Math.max(1, datos.length);
    const punto = activo !== null ? datos[activo] : null;

    return (
        <div>
            <div className="mb-2 h-5 text-sm text-muted-foreground">
                {punto
                    ? `${fecha(punto.fecha)}: ${pesos(punto.ventas)} en ${entero(punto.pedidos)} pedidos`
                    : 'Pasa el cursor sobre una barra para ver el día.'}
            </div>
            <svg
                viewBox="0 0 100 40"
                preserveAspectRatio="none"
                className="h-48 w-full"
                role="img"
                aria-label="Ventas por día"
            >
                {datos.map((d, i) => {
                    const alto = (d.ventas / maximo) * 38;

                    return (
                        <rect
                            key={d.fecha}
                            x={i * ancho + ancho * 0.15}
                            y={40 - alto}
                            width={ancho * 0.7}
                            height={Math.max(alto, 0.3)}
                            rx={0.4}
                            className={
                                activo === i
                                    ? 'fill-chart-1'
                                    : 'fill-chart-1/70'
                            }
                            onMouseEnter={() => setActivo(i)}
                            onMouseLeave={() => setActivo(null)}
                        >
                            <title>{`${fecha(d.fecha)}: ${pesos(d.ventas)}`}</title>
                        </rect>
                    );
                })}
            </svg>
            <div className="mt-1 flex justify-between text-xs text-muted-foreground">
                <span>{datos[0] && fecha(datos[0].fecha)}</span>
                <span>{datos.at(-1) && fecha(datos.at(-1)!.fecha)}</span>
            </div>
        </div>
    );
}

function Barras({
    filas,
    tono,
}: {
    filas: { nombre: string; valor: number; detalle: string }[];
    tono: number;
}) {
    const maximo = Math.max(1, ...filas.map((f) => f.valor));

    if (filas.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Sin ventas en el periodo.
            </p>
        );
    }

    return (
        <ul className="space-y-3">
            {filas.map((f) => (
                <li key={f.nombre} className="text-sm">
                    <div className="mb-1 flex justify-between gap-2">
                        <span className="truncate">{f.nombre}</span>
                        <span className="shrink-0 text-muted-foreground tabular-nums">
                            {f.detalle}
                        </span>
                    </div>
                    <div className="h-2 rounded-full bg-muted">
                        <div
                            className="h-2 rounded-full"
                            style={{
                                width: `${(f.valor / maximo) * 100}%`,
                                backgroundColor: `var(--chart-${tono})`,
                            }}
                        />
                    </div>
                </li>
            ))}
        </ul>
    );
}

export default function Dashboard({
    nombre,
    metricas,
    filtro,
}: {
    nombre: string;
    metricas: Metricas | null;
    filtro: Filtro;
}) {
    const [rango, setRango] = useState({
        desde: filtro.desde,
        hasta: filtro.hasta,
    });
    const ir = (datos: Record<string, string | number>) =>
        router.get(dashboard().url, datos, {
            preserveState: true,
            preserveScroll: true,
        });

    return (
        <>
            <Head title="Dashboard" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <Heading
                        title={`Hola, ${nombre}`}
                        description={
                            metricas
                                ? `Resumen del ${fecha(filtro.desde)} al ${fecha(filtro.hasta)}.`
                                : 'Bienvenido al panel.'
                        }
                    />
                    {metricas && (
                        <div className="flex flex-wrap items-center gap-2">
                            <ToggleGroup
                                type="single"
                                variant="outline"
                                value={filtro.dias ? String(filtro.dias) : ''}
                                onValueChange={(v) => v && ir({ dias: v })}
                            >
                                {[7, 14, 30, 90].map((d) => (
                                    <ToggleGroupItem
                                        key={d}
                                        value={String(d)}
                                        className="px-3"
                                    >
                                        {d} días
                                    </ToggleGroupItem>
                                ))}
                            </ToggleGroup>
                            <form
                                className="flex flex-wrap items-center gap-1"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    ir(rango);
                                }}
                            >
                                <Input
                                    type="date"
                                    aria-label="Desde"
                                    className="w-40 md:w-36"
                                    value={rango.desde}
                                    onChange={(e) =>
                                        setRango({
                                            ...rango,
                                            desde: e.target.value,
                                        })
                                    }
                                />
                                <Input
                                    type="date"
                                    aria-label="Hasta"
                                    className="w-40 md:w-36"
                                    value={rango.hasta}
                                    onChange={(e) =>
                                        setRango({
                                            ...rango,
                                            hasta: e.target.value,
                                        })
                                    }
                                />
                                <Button variant="outline" size="sm">
                                    Ver
                                </Button>
                            </form>
                        </div>
                    )}
                </div>

                {metricas && (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                            <Indicador
                                titulo="Ventas"
                                icono={Wallet}
                                tono={1}
                                valor={pesos(metricas.resumen.ventas)}
                                pie={<Cambio valor={metricas.cambio.ventas} />}
                            />
                            <Indicador
                                titulo="Pedidos"
                                icono={ClipboardList}
                                tono={2}
                                valor={entero(metricas.resumen.pedidos)}
                                pie={<Cambio valor={metricas.cambio.pedidos} />}
                            />
                            <Indicador
                                titulo="Ticket promedio"
                                icono={Receipt}
                                tono={3}
                                valor={pesos(metricas.resumen.ticket)}
                            />
                            {metricas.resumen.ganancia !== null ? (
                                <Indicador
                                    titulo="Ganancia estimada"
                                    icono={PiggyBank}
                                    tono={4}
                                    valor={pesos(metricas.resumen.ganancia)}
                                    pie={
                                        <span className="text-muted-foreground">
                                            Sin IVA, con el costo de cada
                                            producto
                                        </span>
                                    }
                                />
                            ) : (
                                <Indicador
                                    titulo="Clientes"
                                    icono={Users}
                                    tono={4}
                                    valor={entero(
                                        metricas.resumen.clientes_compraron,
                                    )}
                                    pie={
                                        <span className="text-muted-foreground">
                                            {entero(
                                                metricas.resumen
                                                    .clientes_nuevos,
                                            )}{' '}
                                            nuevos en el periodo
                                        </span>
                                    }
                                />
                            )}
                        </div>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Ventas por día
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <GraficaVentas datos={metricas.por_dia} />
                            </CardContent>
                        </Card>

                        <div className="grid gap-4 lg:grid-cols-2">
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Productos más vendidos
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <Barras
                                        tono={2}
                                        filas={metricas.top_productos.map(
                                            (p) => ({
                                                nombre: p.producto,
                                                valor: p.ventas,
                                                detalle: `${entero(p.piezas)} pzas · ${pesos(p.ventas)}`,
                                            }),
                                        )}
                                    />
                                </CardContent>
                            </Card>
                            <div className="space-y-4">
                                {metricas.por_sucursal.length > 0 && (
                                    <Card>
                                        <CardHeader>
                                            <CardTitle className="text-base">
                                                Ventas por sucursal
                                            </CardTitle>
                                        </CardHeader>
                                        <CardContent>
                                            <Barras
                                                tono={3}
                                                filas={metricas.por_sucursal.map(
                                                    (s) => ({
                                                        nombre: s.sucursal,
                                                        valor: s.ventas,
                                                        detalle: `${entero(s.pedidos)} pedidos · ${pesos(s.ventas)}`,
                                                    }),
                                                )}
                                            />
                                        </CardContent>
                                    </Card>
                                )}
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="text-base">
                                            Pedidos por estado de envío
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent>
                                        <Barras
                                            tono={4}
                                            filas={metricas.estados_envio.map(
                                                (e) => ({
                                                    nombre: e.nombre,
                                                    valor: e.pedidos,
                                                    detalle: entero(e.pedidos),
                                                }),
                                            )}
                                        />
                                    </CardContent>
                                </Card>
                            </div>
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
