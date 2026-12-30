const moneda = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
});

const numero = new Intl.NumberFormat('es-MX');

/** Hora de la tienda, igual para todos: la del navegador puede ser otra. */
const timeZone = 'America/Mexico_City';

export function pesos(valor: number | string | null | undefined): string {
    return moneda.format(Number(valor ?? 0));
}

export function entero(valor: number | null | undefined): string {
    return numero.format(valor ?? 0);
}

export function fechaHora(valor: string | null | undefined): string {
    if (!valor) {
        return '—';
    }

    return new Date(valor).toLocaleString('es-MX', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone,
    });
}

export function fecha(valor: string | null | undefined): string {
    if (!valor) {
        return '—';
    }

    // Un día sin hora no se convierte: se lee a mediodía de México.
    return new Date(
        valor.length === 10 ? `${valor}T12:00:00-06:00` : valor,
    ).toLocaleDateString('es-MX', { dateStyle: 'medium', timeZone });
}
