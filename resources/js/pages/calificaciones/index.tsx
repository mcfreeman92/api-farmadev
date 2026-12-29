import { Head, Link, router, useForm } from '@inertiajs/react';
import { Star } from 'lucide-react';
import { useState } from 'react';
import { CampoAreaTexto } from '@/components/campos';
import { FiltroSelect } from '@/components/filtro-select';
import Heading from '@/components/heading';
import Paginacion from '@/components/paginacion';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { fechaHora } from '@/lib/formato';
import { index, responder } from '@/routes/calificaciones';
import { show as verPedido } from '@/routes/pedidos';
import type { Paginado } from '@/types';

type Calificacion = {
    id: number;
    pedido_id: number;
    folio: string;
    sucursal: string | null;
    cliente: string;
    estrellas: number;
    comentario: string | null;
    respuesta: string | null;
    fecha: string | null;
};

function Estrellas({ valor }: { valor: number }) {
    return (
        <span className="inline-flex" aria-label={`${valor} de 5 estrellas`}>
            {[1, 2, 3, 4, 5].map((n) => (
                <Star
                    key={n}
                    className={`size-4 ${n <= valor ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground/40'}`}
                />
            ))}
        </span>
    );
}

function Responder({ calificacion }: { calificacion: Calificacion }) {
    const [abierto, setAbierto] = useState(false);
    const form = useForm({ respuesta: calificacion.respuesta ?? '' });

    if (!abierto) {
        return (
            <Button
                variant="outline"
                size="sm"
                onClick={() => setAbierto(true)}
            >
                {calificacion.respuesta ? 'Editar respuesta' : 'Responder'}
            </Button>
        );
    }

    return (
        <form
            className="space-y-2"
            onSubmit={(e) => {
                e.preventDefault();
                form.patch(responder(calificacion.id).url, {
                    preserveScroll: true,
                    onSuccess: () => setAbierto(false),
                });
            }}
        >
            <CampoAreaTexto
                id={`respuesta-${calificacion.id}`}
                etiqueta="Respuesta"
                filas={3}
                valor={form.data.respuesta}
                onCambio={(v) => form.setData('respuesta', v)}
                error={form.errors.respuesta}
            />
            <div className="flex gap-2">
                <Button size="sm" disabled={form.processing}>
                    Guardar
                </Button>
                <Button
                    size="sm"
                    type="button"
                    variant="ghost"
                    onClick={() => setAbierto(false)}
                >
                    Cancelar
                </Button>
            </div>
        </form>
    );
}

export default function Calificaciones({
    calificaciones,
    filtros,
    resumen,
    puedeResponder,
}: {
    calificaciones: Paginado<Calificacion>;
    filtros: { estrellas: string; sin_respuesta: boolean };
    resumen: { total: number; promedio: number };
    puedeResponder: boolean;
}) {
    const ir = (
        cambios: Partial<{ estrellas: string; sin_respuesta: boolean }>,
    ) => {
        const datos = { ...filtros, ...cambios };

        router.get(
            index().url,
            {
                estrellas: datos.estrellas,
                sin_respuesta: datos.sin_respuesta ? '1' : '',
            },
            { preserveState: true },
        );
    };

    return (
        <>
            <Head title="Calificaciones de pedidos" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Calificaciones de pedidos"
                    description={
                        resumen.total > 0
                            ? `Promedio de ${resumen.promedio} estrellas en ${resumen.total} calificaciones.`
                            : 'Aún no hay calificaciones.'
                    }
                />
                <div className="flex flex-wrap items-center gap-4">
                    <FiltroSelect
                        etiqueta="Estrellas"
                        todos="Todas las estrellas"
                        valor={filtros.estrellas}
                        onCambio={(v) => ir({ estrellas: v })}
                        opciones={[5, 4, 3, 2, 1].map((n) => ({
                            valor: String(n),
                            nombre: `${n} estrella${n > 1 ? 's' : ''}`,
                        }))}
                    />
                    <div className="flex items-center gap-2">
                        <Checkbox
                            id="sin_respuesta"
                            checked={filtros.sin_respuesta}
                            onCheckedChange={(v) =>
                                ir({ sin_respuesta: v === true })
                            }
                        />
                        <Label htmlFor="sin_respuesta">
                            Solo sin respuesta
                        </Label>
                    </div>
                </div>
                <div className="space-y-3">
                    {calificaciones.data.length === 0 && (
                        <p className="py-8 text-center text-muted-foreground">
                            No hay calificaciones con ese filtro.
                        </p>
                    )}
                    {calificaciones.data.map((c) => (
                        <Card key={c.id} className="py-4">
                            <CardContent className="space-y-2 px-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div className="flex items-center gap-3">
                                        <Estrellas valor={c.estrellas} />
                                        <span className="font-medium">
                                            {c.cliente}
                                        </span>
                                        <Link
                                            href={verPedido(c.pedido_id)}
                                            className="text-sm text-muted-foreground hover:underline"
                                        >
                                            {c.folio}
                                            {c.sucursal && ` · ${c.sucursal}`}
                                        </Link>
                                    </div>
                                    <span className="text-xs text-muted-foreground">
                                        {fechaHora(c.fecha)}
                                    </span>
                                </div>
                                {c.comentario && (
                                    <p className="text-sm">{c.comentario}</p>
                                )}
                                {c.respuesta && (
                                    <p className="rounded-md bg-muted/50 p-2 text-sm text-muted-foreground">
                                        Respuesta: {c.respuesta}
                                    </p>
                                )}
                                {puedeResponder && (
                                    <Responder calificacion={c} />
                                )}
                            </CardContent>
                        </Card>
                    ))}
                </div>
                <Paginacion pagina={calificaciones} />
            </div>
        </>
    );
}

Calificaciones.layout = {
    breadcrumbs: [{ title: 'Calificaciones de pedidos', href: index() }],
};
