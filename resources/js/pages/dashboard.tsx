import { Head } from '@inertiajs/react';
import { dashboard } from '@/routes';

export default function Dashboard() {
    return (
        <>
            <Head title="Inicio" />
            <div className="flex flex-col gap-6 p-4 md:p-8">
                <h1 className="text-[1.75rem] leading-tight font-bold">
                    Inicio
                </h1>

                <div className="rounded-xl border border-border bg-card p-8">
                    <p className="text-sm text-muted-foreground">
                        Aún no hay nada que mostrar aquí. Cuando haya
                        información de la cuenta, aparecerá en esta página.
                    </p>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Inicio',
            href: dashboard(),
        },
    ],
};
