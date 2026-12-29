import { Head, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import Paginacion from '@/components/paginacion';
import { Badge } from '@/components/ui/badge';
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
import { index } from '@/routes/sistema/auditoria';
import type { Paginado } from '@/types';

type Valores = Record<string, unknown> | null;

type Registro = {
    id: number;
    fecha: string | null;
    usuario: string | null;
    modulo: string | null;
    evento: string | null;
    descripcion: string;
    sujeto: string | null;
    cambios: { antes: Valores; despues: Valores };
};

const EVENTOS: Record<string, string> = {
    created: 'Creó',
    updated: 'Cambió',
    deleted: 'Eliminó',
    permisos: 'Permisos',
    roles: 'Roles',
};

const TODOS = 'todos';

function texto(valor: unknown): string {
    if (valor === null || valor === undefined || valor === '') {
        return '—';
    }

    if (Array.isArray(valor)) {
        return valor.length ? valor.join(', ') : '—';
    }

    if (
        typeof valor === 'string' ||
        typeof valor === 'number' ||
        typeof valor === 'boolean'
    ) {
        return String(valor);
    }

    return JSON.stringify(valor);
}

function Cambios({ antes, despues }: { antes: Valores; despues: Valores }) {
    const campos = Object.keys({ ...antes, ...despues });

    if (campos.length === 0) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <ul className="space-y-0.5 text-xs whitespace-normal">
            {campos.map((campo) => (
                <li key={campo}>
                    <span className="font-medium">{campo}:</span>{' '}
                    {antes && (
                        <span className="text-muted-foreground line-through">
                            {texto(antes[campo])}
                        </span>
                    )}{' '}
                    {texto(despues?.[campo])}
                </li>
            ))}
        </ul>
    );
}

export default function Auditoria({
    registros,
    filtros,
    modulos,
}: {
    registros: Paginado<Registro>;
    filtros: { modulo: string };
    modulos: string[];
}) {
    const filtrar = (modulo: string) => {
        router.get(index().url, modulo === TODOS ? {} : { modulo }, {
            preserveState: true,
        });
    };

    return (
        <>
            <Head title="Auditoría" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Auditoría"
                    description="Quién cambió qué en el panel."
                />

                <div className="max-w-xs">
                    <Select
                        value={filtros.modulo || TODOS}
                        onValueChange={filtrar}
                    >
                        <SelectTrigger aria-label="Módulo">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={TODOS}>
                                Todos los módulos
                            </SelectItem>
                            {modulos.map((modulo) => (
                                <SelectItem key={modulo} value={modulo}>
                                    {modulo}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Fecha</TableHead>
                            <TableHead>Usuario</TableHead>
                            <TableHead>Módulo</TableHead>
                            <TableHead>Acción</TableHead>
                            <TableHead>Registro</TableHead>
                            <TableHead>Cambios</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {registros.data.length === 0 && (
                            <TableRow>
                                <TableCell
                                    colSpan={6}
                                    className="text-center text-muted-foreground"
                                >
                                    Todavía no hay movimientos.
                                </TableCell>
                            </TableRow>
                        )}
                        {registros.data.map((registro) => (
                            <TableRow key={registro.id}>
                                <TableCell>
                                    {registro.fecha
                                        ? new Date(
                                              registro.fecha,
                                          ).toLocaleString('es-MX')
                                        : '—'}
                                </TableCell>
                                <TableCell>
                                    {registro.usuario ?? 'Sistema'}
                                </TableCell>
                                <TableCell>{registro.modulo ?? '—'}</TableCell>
                                <TableCell>
                                    <Badge variant="outline">
                                        {EVENTOS[registro.evento ?? ''] ??
                                            registro.descripcion}
                                    </Badge>
                                </TableCell>
                                <TableCell>{registro.sujeto ?? '—'}</TableCell>
                                <TableCell>
                                    <Cambios {...registro.cambios} />
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>

                <Paginacion pagina={registros} />
            </div>
        </>
    );
}

Auditoria.layout = {
    breadcrumbs: [{ title: 'Auditoría', href: index() }],
};
