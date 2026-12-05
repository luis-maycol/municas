import { Head, Link, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { index as seleccion } from '@/routes/seleccion';

export default function Dashboard() {
    const { auth, municipalidadSlug } = usePage().props;
    const esEvaluador = auth.user.rol === 'evaluador';

    return (
        <>
            <Head title="Inicio" />
            <div className="flex flex-col gap-6 p-4 md:p-8">
                <h1 className="text-titulo-pagina font-bold">Inicio</h1>

                {esEvaluador && municipalidadSlug ? (
                    <div className="grid justify-items-start gap-4 rounded-xl border border-border bg-card p-8">
                        <h2 className="text-titulo-tarjeta font-semibold">
                            Selección
                        </h2>
                        <p className="text-ayuda text-muted-foreground">
                            Convocatorias en cuyo comité participas. Los
                            expedientes se muestran desde el cierre.
                        </p>
                        <Button asChild>
                            <Link href={seleccion(municipalidadSlug)}>
                                Ver mis convocatorias
                            </Link>
                        </Button>
                    </div>
                ) : (
                    <div className="rounded-xl border border-border bg-card p-8">
                        <p className="text-ayuda text-muted-foreground">
                            Aún no hay nada que mostrar aquí. Cuando haya
                            información de la cuenta, aparecerá en esta página.
                        </p>
                    </div>
                )}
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
