import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { index, store, update } from '@/routes/sistema/usuarios';

type Props = {
    usuario: {
        id: number;
        name: string;
        email: string;
        sucursal_id: number | null;
        roles: string[];
    } | null;
    roles: string[];
    sucursales: { id: number; nombre: string }[];
};

export default function FormularioUsuario({
    usuario,
    roles,
    sucursales,
}: Props) {
    const form = useForm({
        name: usuario?.name ?? '',
        email: usuario?.email ?? '',
        password: '',
        password_confirmation: '',
        sucursal_id: usuario?.sucursal_id?.toString() ?? '',
        roles: usuario?.roles ?? [],
    });

    const alternarRol = (rol: string, marcado: boolean) => {
        form.setData(
            'roles',
            marcado
                ? [...form.data.roles, rol]
                : form.data.roles.filter((r) => r !== rol),
        );
    };

    const enviar = (evento: FormEvent) => {
        evento.preventDefault();

        if (usuario) {
            form.put(update(usuario.id).url);
        } else {
            form.post(store().url);
        }
    };

    const titulo = usuario ? `Editar a ${usuario.name}` : 'Nuevo usuario';

    return (
        <>
            <Head title={titulo} />
            <form onSubmit={enviar} className="max-w-2xl space-y-6 p-4">
                <Heading title={titulo} />

                <div className="grid gap-2">
                    <Label htmlFor="name">Nombre</Label>
                    <Input
                        id="name"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        required
                        autoComplete="off"
                    />
                    <InputError message={form.errors.name} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="email">Correo</Label>
                    <Input
                        id="email"
                        type="email"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                        required
                        autoComplete="off"
                    />
                    <InputError message={form.errors.email} />
                </div>

                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="password">
                            Contraseña
                            {usuario && (
                                <span className="font-normal text-muted-foreground">
                                    {' '}
                                    (déjala vacía para no cambiarla)
                                </span>
                            )}
                        </Label>
                        <Input
                            id="password"
                            type="password"
                            value={form.data.password}
                            onChange={(e) =>
                                form.setData('password', e.target.value)
                            }
                            required={!usuario}
                            autoComplete="new-password"
                        />
                        <InputError message={form.errors.password} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="password_confirmation">
                            Repite la contraseña
                        </Label>
                        <Input
                            id="password_confirmation"
                            type="password"
                            value={form.data.password_confirmation}
                            onChange={(e) =>
                                form.setData(
                                    'password_confirmation',
                                    e.target.value,
                                )
                            }
                            required={!usuario}
                            autoComplete="new-password"
                        />
                    </div>
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="sucursal_id">Sucursal</Label>
                    <Select
                        value={form.data.sucursal_id}
                        onValueChange={(valor) =>
                            form.setData('sucursal_id', valor)
                        }
                    >
                        <SelectTrigger id="sucursal_id">
                            <SelectValue placeholder="Elige una sucursal" />
                        </SelectTrigger>
                        <SelectContent>
                            {sucursales.map((sucursal) => (
                                <SelectItem
                                    key={sucursal.id}
                                    value={sucursal.id.toString()}
                                >
                                    {sucursal.nombre}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={form.errors.sucursal_id} />
                </div>

                <fieldset className="grid gap-3">
                    <legend className="mb-2 text-sm font-medium">Roles</legend>
                    {roles.map((rol) => (
                        <label
                            key={rol}
                            className="flex items-center gap-2 text-sm"
                        >
                            <Checkbox
                                checked={form.data.roles.includes(rol)}
                                onCheckedChange={(v) =>
                                    alternarRol(rol, v === true)
                                }
                            />
                            {rol}
                        </label>
                    ))}
                    <InputError message={form.errors.roles} />
                </fieldset>

                <div className="flex gap-2">
                    <Button disabled={form.processing}>Guardar</Button>
                    <Button variant="outline" asChild>
                        <Link href={index()}>Cancelar</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

FormularioUsuario.layout = {
    breadcrumbs: [{ title: 'Usuarios', href: index() }],
};
