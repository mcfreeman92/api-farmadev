import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

const TODOS = '__todos__';

/**
 * Select de filtro con una opción "Todos" que equivale a vacío.
 */
export function FiltroSelect({
    valor,
    onCambio,
    opciones,
    todos,
    etiqueta,
    className = 'w-44',
}: {
    valor: string;
    onCambio: (valor: string) => void;
    opciones: { valor: string; nombre: string }[];
    todos: string;
    etiqueta: string;
    className?: string;
}) {
    return (
        <Select
            value={valor === '' ? TODOS : valor}
            onValueChange={(v) => onCambio(v === TODOS ? '' : v)}
        >
            <SelectTrigger className={className} aria-label={etiqueta}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={TODOS}>{todos}</SelectItem>
                {opciones.map((o) => (
                    <SelectItem key={o.valor} value={o.valor}>
                        {o.nombre}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
