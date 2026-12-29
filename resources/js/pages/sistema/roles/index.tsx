import { Head, Link, router } from '@inertiajs/react';
import { Lock, Pencil, Plus, Trash2 } from 'lucide-react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { usePuede } from '@/hooks/use-puede';
import { create, destroy, edit, index } from '@/routes/sistema/roles';

type Rol = {
    id: number;
    nombre: string;
    alcance: string;
    fijo: boolean;
    permisos: number | null;
    usuarios: number;
};

export default function Roles({
    roles,
    puedeCrear,
}: {
    roles: Rol[];
    puedeCrear: boolean;
}) {
    const puede = usePuede();

    const eliminar = (rol: Rol) => {
        if (window.confirm(`¿Eliminar el rol ${rol.nombre}?`)) {
            router.delete(destroy(rol.id).url, { preserveScroll: true });
        }
    };

    return (
        <>
            <Head title="Roles y permisos" />
            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Roles y permisos"
                        description="Cliente y Administrador son fijos. Los demás roles se crean aquí con los permisos de cada módulo."
                    />
                    {puedeCrear && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus /> Nuevo rol
                            </Link>
                        </Button>
                    )}
                </div>

                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Rol</TableHead>
                            <TableHead>Alcance</TableHead>
                            <TableHead>Permisos</TableHead>
                            <TableHead>Usuarios</TableHead>
                            <TableHead className="text-right">
                                Acciones
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {roles.map((rol) => (
                            <TableRow key={rol.id}>
                                <TableCell className="font-medium">
                                    <span className="inline-flex items-center gap-2">
                                        {rol.nombre}
                                        {rol.fijo && (
                                            <Badge variant="secondary">
                                                <Lock /> Fijo
                                            </Badge>
                                        )}
                                    </span>
                                </TableCell>
                                <TableCell>{rol.alcance}</TableCell>
                                <TableCell>
                                    {rol.permisos === null
                                        ? 'Todos'
                                        : rol.permisos}
                                </TableCell>
                                <TableCell>{rol.usuarios}</TableCell>
                                <TableCell className="text-right">
                                    {!rol.fijo && (
                                        <div className="flex justify-end gap-1">
                                            {puede('roles.editar') && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    asChild
                                                >
                                                    <Link
                                                        href={edit(rol.id)}
                                                        aria-label={`Editar ${rol.nombre}`}
                                                    >
                                                        <Pencil />
                                                    </Link>
                                                </Button>
                                            )}
                                            {puede('roles.eliminar') && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Eliminar ${rol.nombre}`}
                                                    onClick={() =>
                                                        eliminar(rol)
                                                    }
                                                >
                                                    <Trash2 />
                                                </Button>
                                            )}
                                        </div>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
        </>
    );
}

Roles.layout = {
    breadcrumbs: [{ title: 'Roles y permisos', href: index() }],
};
