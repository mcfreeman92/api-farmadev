import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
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
import { cn } from '@/lib/utils';

const NINGUNO = '__ninguno__';

export function Campo({
    id,
    etiqueta,
    error,
    ayuda,
    className,
    children,
}: {
    id: string;
    etiqueta: string;
    error?: string;
    ayuda?: string;
    className?: string;
    children: ReactNode;
}) {
    return (
        <div className={cn('grid content-start gap-1.5', className)}>
            <Label htmlFor={id}>{etiqueta}</Label>
            {children}
            {ayuda && <p className="text-xs text-muted-foreground">{ayuda}</p>}
            <InputError message={error} />
        </div>
    );
}

export function CampoTexto({
    id,
    etiqueta,
    valor,
    onCambio,
    error,
    ayuda,
    tipo = 'text',
    requerido = false,
    className,
    ...resto
}: {
    id: string;
    etiqueta: string;
    valor: string | number;
    onCambio: (valor: string) => void;
    error?: string;
    ayuda?: string;
    tipo?: string;
    requerido?: boolean;
    className?: string;
    min?: number | string;
    max?: number | string;
    step?: number | string;
    list?: string;
    placeholder?: string;
}) {
    return (
        <Campo
            id={id}
            etiqueta={etiqueta}
            error={error}
            ayuda={ayuda}
            className={className}
        >
            <Input
                id={id}
                type={tipo}
                value={valor}
                onChange={(e) => onCambio(e.target.value)}
                required={requerido}
                autoComplete="off"
                {...resto}
            />
        </Campo>
    );
}

export function CampoAreaTexto({
    id,
    etiqueta,
    valor,
    onCambio,
    error,
    filas = 4,
    className,
}: {
    id: string;
    etiqueta: string;
    valor: string;
    onCambio: (valor: string) => void;
    error?: string;
    filas?: number;
    className?: string;
}) {
    return (
        <Campo id={id} etiqueta={etiqueta} error={error} className={className}>
            <textarea
                id={id}
                rows={filas}
                value={valor}
                onChange={(e) => onCambio(e.target.value)}
                className="rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            />
        </Campo>
    );
}

export function CampoSelect({
    id,
    etiqueta,
    valor,
    onCambio,
    opciones,
    ninguno,
    error,
    ayuda,
    className,
}: {
    id: string;
    etiqueta: string;
    valor: string;
    onCambio: (valor: string) => void;
    opciones: { valor: string; nombre: string }[];
    /** Texto de la opción vacía; sin él, el campo es obligatorio. */
    ninguno?: string;
    error?: string;
    ayuda?: string;
    className?: string;
}) {
    return (
        <Campo
            id={id}
            etiqueta={etiqueta}
            error={error}
            ayuda={ayuda}
            className={className}
        >
            <Select
                value={valor === '' ? (ninguno ? NINGUNO : undefined) : valor}
                onValueChange={(v) => onCambio(v === NINGUNO ? '' : v)}
            >
                <SelectTrigger id={id} className="w-full">
                    <SelectValue placeholder="Elige una opción" />
                </SelectTrigger>
                <SelectContent>
                    {ninguno && (
                        <SelectItem value={NINGUNO}>{ninguno}</SelectItem>
                    )}
                    {opciones.map((o) => (
                        <SelectItem key={o.valor} value={o.valor}>
                            {o.nombre}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
        </Campo>
    );
}

export function CampoCasilla({
    id,
    etiqueta,
    marcado,
    onCambio,
    ayuda,
}: {
    id: string;
    etiqueta: string;
    marcado: boolean;
    onCambio: (valor: boolean) => void;
    ayuda?: string;
}) {
    return (
        <div className="flex items-start gap-2">
            <Checkbox
                id={id}
                checked={marcado}
                onCheckedChange={(v) => onCambio(v === true)}
            />
            <div className="grid gap-0.5">
                <Label htmlFor={id}>{etiqueta}</Label>
                {ayuda && (
                    <p className="text-xs text-muted-foreground">{ayuda}</p>
                )}
            </div>
        </div>
    );
}
