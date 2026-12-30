import { Link, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { CampoSelect, CampoTexto } from '@/components/campos';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';

export type Cuenta = {
    id: number;
    name: string;
    email: string;
    sucursal_id: number | null;
};

/**
 * Datos de acceso de una cuenta cuyo rol pone el servidor (consultores,
 * asistentes de compra).
 */
export function FormularioCuenta({
    cuenta,
    sucursales,
    titulo,
    descripcion,
    guardarEn,
    volverA,
    children,
}: {
    cuenta: Cuenta | null;
    sucursales: { id: number; nombre: string }[];
    titulo: string;
    descripcion: string;
    guardarEn: string;
    volverA: string;
    children?: ReactNode;
}) {
    const form = useForm({
        name: cuenta?.name ?? '',
        email: cuenta?.email ?? '',
        password: '',
        password_confirmation: '',
        sucursal_id: String(cuenta?.sucursal_id ?? ''),
    });
    const campo = (nombre: keyof typeof form.data) => ({
        id: nombre,
        valor: form.data[nombre],
        onCambio: (v: string) => form.setData(nombre, v),
        error: form.errors[nombre],
    });

    return (
        <form
            className="max-w-2xl space-y-6 p-4"
            onSubmit={(e) => {
                e.preventDefault();

                if (cuenta) {
                    form.put(guardarEn);
                } else {
                    form.post(guardarEn);
                }
            }}
        >
            <Heading title={titulo} description={descripcion} />
            <div className="grid gap-4 sm:grid-cols-2">
                <CampoTexto etiqueta="Nombre" requerido {...campo('name')} />
                <CampoTexto
                    etiqueta="Correo"
                    tipo="email"
                    requerido
                    ayuda="Con él inicia sesión."
                    {...campo('email')}
                />
                <CampoTexto
                    etiqueta="Contraseña"
                    tipo="password"
                    requerido={!cuenta}
                    ayuda={
                        cuenta
                            ? 'Déjala vacía para no cambiarla. Al cambiarla se cierran sus sesiones de la tienda.'
                            : undefined
                    }
                    {...campo('password')}
                />
                <CampoTexto
                    etiqueta="Repite la contraseña"
                    tipo="password"
                    requerido={!cuenta}
                    {...campo('password_confirmation')}
                />
                <CampoSelect
                    etiqueta="Sucursal"
                    ayuda="Trabaja con los productos, precios y clientes de esta sucursal."
                    opciones={sucursales.map((s) => ({
                        valor: String(s.id),
                        nombre: s.nombre,
                    }))}
                    {...campo('sucursal_id')}
                />
            </div>
            {children}
            <div className="flex gap-2">
                <Button disabled={form.processing}>Guardar</Button>
                <Button variant="outline" asChild>
                    <Link href={volverA}>Cancelar</Link>
                </Button>
            </div>
        </form>
    );
}
