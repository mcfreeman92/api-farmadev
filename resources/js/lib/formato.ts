const moneda = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
});

const numero = new Intl.NumberFormat('es-MX');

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
    });
}

export function fecha(valor: string | null | undefined): string {
    if (!valor) {
        return '—';
    }

    return new Date(
        valor.length === 10 ? `${valor}T12:00:00` : valor,
    ).toLocaleDateString('es-MX', { dateStyle: 'medium' });
}
