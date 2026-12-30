import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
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
import { guardar } from '@/routes/lealtad/existencias';
import { index as recursos } from '@/routes/recursos';

type Fila = {
    sucursal_id: number;
    sucursal: string;
    existencia: string;
    apartados: number;
};

export default function ExistenciasPremio({
    premio,
    filas,
    puedeEditar,
}: {
    premio: { id: number; nombre: string; puntos: number };
    filas: Fila[];
    puedeEditar: boolean;
}) {
    const form = useForm({ filas });

    return (
        <>
            <Head title={`Existencias de ${premio.nombre}`} />
            <form
                className="max-w-2xl space-y-6 p-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.put(guardar(premio.id).url, { preserveScroll: true });
                }}
            >
                <div>
                    <Link
                        href={recursos('premios')}
                        className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                    >
                        <ArrowLeft className="size-4" /> Premios
                    </Link>
                    <Heading
                        title={`Existencias de ${premio.nombre}`}
                        description="Con 0, el cliente ve el premio pero no lo puede canjear. Vacío, su sucursal no participa y no lo ve. Apartados son los de canjes en curso."
                    />
                </div>
                <fieldset disabled={!puedeEditar}>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Sucursal</TableHead>
                                <TableHead>Existencia</TableHead>
                                <TableHead className="text-right">
                                    Apartados
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {form.data.filas.map((fila, i) => (
                                <TableRow key={fila.sucursal_id}>
                                    <TableCell>{fila.sucursal}</TableCell>
                                    <TableCell>
                                        <Input
                                            type="number"
                                            min={0}
                                            className="w-28"
                                            value={fila.existencia}
                                            aria-label={`Existencia en ${fila.sucursal}`}
                                            onChange={(e) =>
                                                form.setData(
                                                    'filas',
                                                    form.data.filas.map(
                                                        (f, j) =>
                                                            j === i
                                                                ? {
                                                                      ...f,
                                                                      existencia:
                                                                          e
                                                                              .target
                                                                              .value,
                                                                  }
                                                                : f,
                                                    ),
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                (
                                                    form.errors as Record<
                                                        string,
                                                        string
                                                    >
                                                )[`filas.${i}.existencia`]
                                            }
                                        />
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {fila.apartados}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </fieldset>
                {puedeEditar && (
                    <Button disabled={form.processing}>Guardar</Button>
                )}
            </form>
        </>
    );
}
