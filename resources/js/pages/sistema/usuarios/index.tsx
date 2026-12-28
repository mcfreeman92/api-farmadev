import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import Heading from '@/components/heading';
import Paginacion from '@/components/paginacion';
import { Badge } from '@/components/ui/badge';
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
import { create, edit, estado, index } from '@/routes/sistema/usuarios';
import type { Paginado } from '@/types';

type Usuario = {
    id: number;
    nombre: string;
    email: string;
    sucursal: string | null;
    roles: string[];
    activo: boolean;
    puedeEditar: boolean;
    puedeCambiarEstado: boolean;
};

export default function Usuarios({
    usuarios,
    filtros,
    puedeCrear,
}: {
    usuarios: Paginado<Usuario>;
    filtros: { q: string };
    puedeCrear: boolean;
}) {
    const [busqueda, setBusqueda] = useState(filtros.q);

    const buscar = (evento: FormEvent) => {
        evento.preventDefault();
        router.get(index().url, busqueda ? { q: busqueda } : {}, {
            preserveState: true,
        });
    };

    const cambiarEstado = (usuario: Usuario) => {
        const accion = usuario.activo ? 'Desactivar' : 'Activar';

        if (window.confirm(`¿${accion} a ${usuario.nombre}?`)) {
            router.patch(estado(usuario.id).url, {}, { preserveScroll: true });
        }
    };

    return (
        <>
            <Head title="Usuarios" />
            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Usuarios internos"
                        description="Personal que entra al panel. Los clientes del ecommerce se gestionan en Clientes."
                    />
                    {puedeCrear && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus /> Nuevo usuario
                            </Link>
                        </Button>
                    )}
                </div>

                <form onSubmit={buscar} className="flex max-w-md gap-2">
                    <Input
                        value={busqueda}
                        onChange={(e) => setBusqueda(e.target.value)}
                        placeholder="Buscar por nombre o correo"
                        aria-label="Buscar"
                    />
                    <Button variant="outline">Buscar</Button>
                </form>

                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Nombre</TableHead>
                            <TableHead>Correo</TableHead>
                            <TableHead>Sucursal</TableHead>
                            <TableHead>Roles</TableHead>
                            <TableHead>Estado</TableHead>
                            <TableHead className="text-right">
                                Acciones
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {usuarios.data.length === 0 && (
                            <TableRow>
                                <TableCell
                                    colSpan={6}
                                    className="text-center text-muted-foreground"
                                >
                                    No hay usuarios que coincidan.
                                </TableCell>
                            </TableRow>
                        )}
                        {usuarios.data.map((usuario) => (
                            <TableRow key={usuario.id}>
                                <TableCell className="font-medium">
                                    {usuario.nombre}
                                </TableCell>
                                <TableCell>{usuario.email}</TableCell>
                                <TableCell>{usuario.sucursal ?? '—'}</TableCell>
                                <TableCell>
                                    <div className="flex flex-wrap gap-1">
                                        {usuario.roles.map((rol) => (
                                            <Badge key={rol} variant="outline">
                                                {rol}
                                            </Badge>
                                        ))}
                                    </div>
                                </TableCell>
                                <TableCell>
                                    <Badge
                                        variant={
                                            usuario.activo
                                                ? 'secondary'
                                                : 'destructive'
                                        }
                                    >
                                        {usuario.activo ? 'Activo' : 'Inactivo'}
                                    </Badge>
                                </TableCell>
                                <TableCell className="text-right">
                                    <div className="flex justify-end gap-1">
                                        {usuario.puedeEditar && (
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <Link
                                                    href={edit(usuario.id)}
                                                    aria-label={`Editar ${usuario.nombre}`}
                                                >
                                                    <Pencil />
                                                </Link>
                                            </Button>
                                        )}
                                        {usuario.puedeCambiarEstado && (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    cambiarEstado(usuario)
                                                }
                                            >
                                                {usuario.activo
                                                    ? 'Desactivar'
                                                    : 'Activar'}
                                            </Button>
                                        )}
                                    </div>
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>

                <Paginacion pagina={usuarios} />
            </div>
        </>
    );
}

Usuarios.layout = {
    breadcrumbs: [{ title: 'Usuarios', href: index() }],
};
