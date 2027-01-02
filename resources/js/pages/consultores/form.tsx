import { Head } from '@inertiajs/react';
import { FormularioCuenta } from '@/components/formulario-cuenta';
import type { Cuenta } from '@/components/formulario-cuenta';
import { index, store, update } from '@/routes/consultores';

export default function FormularioConsultor({
    cuenta,
    sucursales,
}: {
    cuenta: Cuenta | null;
    sucursales: { id: number; nombre: string }[];
}) {
    const titulo = cuenta ? `Editar a ${cuenta.name}` : 'Nuevo consultor';

    return (
        <>
            <Head title={titulo} />
            <FormularioCuenta
                cuenta={cuenta}
                sucursales={sucursales}
                titulo={titulo}
                descripcion="Entra solo a la tienda para ver productos y precios. No puede hacer pedidos ni entrar al panel."
                guardarEn={cuenta ? update(cuenta.id).url : store().url}
                volverA={index().url}
            />
        </>
    );
}

FormularioConsultor.layout = {
    breadcrumbs: [{ title: 'Consultores', href: index() }],
};
