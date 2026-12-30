import { Head } from '@inertiajs/react';
import { FormularioCuenta } from '@/components/formulario-cuenta';
import type { Cuenta } from '@/components/formulario-cuenta';
import { index, store, update } from '@/routes/asistentes-compra';

export default function FormularioAsistente({
    cuenta,
    sucursales,
}: {
    cuenta: Cuenta | null;
    sucursales: { id: number; nombre: string }[];
}) {
    const titulo = cuenta
        ? `Editar a ${cuenta.name}`
        : 'Nuevo asistente de compra';

    return (
        <>
            <Head title={titulo} />
            <FormularioCuenta
                cuenta={cuenta}
                sucursales={sucursales}
                titulo={titulo}
                descripcion="Entra a la tienda solo a nombre de los clientes que le asignes y a un panel limitado a esos clientes."
                guardarEn={cuenta ? update(cuenta.id).url : store().url}
                volverA={index().url}
            />
        </>
    );
}

FormularioAsistente.layout = {
    breadcrumbs: [{ title: 'Asistentes de compra', href: index() }],
};
