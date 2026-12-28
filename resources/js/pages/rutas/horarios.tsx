import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { index as recursos } from '@/routes/recursos';
import { guardar } from '@/routes/rutas/horarios';

type Dia = {
    dia: number;
    nombre: string;
    activo: boolean;
    hora_corte: string;
    entrega_desde: string;
    entrega_hasta: string;
    nota: string;
};

export default function HorariosRuta({
    ruta,
    dias,
    puedeEditar,
}: {
    ruta: { id: number; nombre: string };
    dias: Dia[];
    puedeEditar: boolean;
}) {
    const form = useForm({ dias });
    const cambiar = (i: number, cambios: Partial<Dia>) =>
        form.setData(
            'dias',
            form.data.dias.map((d, j) => (j === i ? { ...d, ...cambios } : d)),
        );

    return (
        <>
            <Head title={`Horarios de ${ruta.nombre}`} />
            <form
                className="max-w-4xl space-y-6 p-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(guardar(ruta.id).url, { preserveScroll: true });
                }}
            >
                <div>
                    <Link
                        href={recursos('rutas')}
                        className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                    >
                        <ArrowLeft className="size-4" /> Rutas
                    </Link>
                    <Heading
                        title={`Horarios de ${ruta.nombre}`}
                        description="Marca los días que pasa la ruta, hasta qué hora se toman pedidos para ese día y el horario de entrega."
                    />
                </div>
                <fieldset disabled={!puedeEditar}>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Día</TableHead>
                                <TableHead>Corte de pedidos</TableHead>
                                <TableHead>Entrega desde</TableHead>
                                <TableHead>Entrega hasta</TableHead>
                                <TableHead>Nota</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {form.data.dias.map((d, i) => (
                                <TableRow key={d.dia}>
                                    <TableCell>
                                        <label className="flex items-center gap-2">
                                            <Checkbox
                                                checked={d.activo}
                                                onCheckedChange={(v) =>
                                                    cambiar(i, {
                                                        activo: v === true,
                                                    })
                                                }
                                            />
                                            {d.nombre}
                                        </label>
                                    </TableCell>
                                    {(
                                        [
                                            'hora_corte',
                                            'entrega_desde',
                                            'entrega_hasta',
                                        ] as const
                                    ).map((campo) => (
                                        <TableCell key={campo}>
                                            <Input
                                                type="time"
                                                className="w-28"
                                                disabled={!d.activo}
                                                value={d[campo]}
                                                aria-label={`${campo.replace('_', ' ')} del ${d.nombre}`}
                                                onChange={(e) =>
                                                    cambiar(i, {
                                                        [campo]: e.target.value,
                                                    })
                                                }
                                            />
                                        </TableCell>
                                    ))}
                                    <TableCell>
                                        <Input
                                            disabled={!d.activo}
                                            value={d.nota}
                                            onChange={(e) =>
                                                cambiar(i, {
                                                    nota: e.target.value,
                                                })
                                            }
                                            aria-label={`Nota del ${d.nombre}`}
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </fieldset>
                {Object.keys(form.errors).length > 0 && (
                    <p className="text-sm text-red-600">
                        Revisa las horas (formato 24 h).
                    </p>
                )}
                {puedeEditar && (
                    <Button disabled={form.processing}>Guardar horarios</Button>
                )}
            </form>
        </>
    );
}
