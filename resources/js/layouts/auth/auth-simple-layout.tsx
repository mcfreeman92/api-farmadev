import { Link, usePage } from '@inertiajs/react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Logotipo } from '@/components/logotipo';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const { name } = usePage().props;

    return (
        <div className="grid min-h-svh bg-background lg:grid-cols-[1fr_1.1fr]">
            <div className="relative hidden overflow-hidden bg-sidebar p-12 text-sidebar-foreground lg:flex lg:flex-col lg:justify-between">
                <AppLogoIcon className="absolute -right-24 -bottom-24 size-[30rem] fill-sidebar-primary/25" />
                <AppLogoIcon className="absolute top-24 -left-16 size-56 fill-sidebar-accent" />
                <Link href={home()} className="relative flex items-center">
                    <Logotipo className="h-16 w-auto max-w-56 min-w-16 p-2" />
                </Link>
                <div className="relative space-y-3">
                    <p className="text-4xl leading-tight font-semibold tracking-tight">
                        {name}
                    </p>
                    <p className="max-w-sm text-sidebar-foreground/80">
                        Pedidos, catálogo, clientes y pagos de tu tienda en un
                        solo lugar.
                    </p>
                </div>
            </div>
            <div className="flex flex-col items-center justify-center p-6 md:p-10">
                <div className="w-full max-w-sm space-y-8">
                    <div className="flex flex-col items-center gap-4 lg:items-start">
                        <Link href={home()} className="lg:hidden">
                            <Logotipo className="h-14 w-auto max-w-48 min-w-14" />
                        </Link>
                        <div className="space-y-2 text-center lg:text-left">
                            <h1 className="text-2xl font-semibold tracking-tight">
                                {title}
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                {description}
                            </p>
                        </div>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
