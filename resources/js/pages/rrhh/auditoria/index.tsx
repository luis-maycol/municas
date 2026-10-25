import { Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { formatearFechaHora } from '@/lib/fecha';
import { index } from '@/routes/rrhh/auditoria';

type Registro = {
    id: number;
    quien: string;
    accion: string;
    sujeto: string | null;
    fecha: string;
};

type Paginado<T> = {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

export default function Auditoria({
    registros,
}: {
    registros: Paginado<Registro>;
}) {
    const slug = usePage().props.municipalidadSlug ?? '';

    setLayoutProps({
        breadcrumbs: [{ title: 'Auditoría', href: index(slug) }],
    });

    return (
        <>
            <Head title="Auditoría" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-[1.75rem] leading-tight font-bold">
                        Auditoría
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Registro de las acciones sobre tu municipalidad,
                        incluidas las de la administración de MuniCAS. Solo
                        lectura. Las fechas están en hora de Perú.
                    </p>
                </header>

                {registros.data.length === 0 ? (
                    <div className="rounded-xl border border-border bg-card p-8">
                        <p className="text-sm text-muted-foreground">
                            Aún no hay acciones registradas.
                        </p>
                    </div>
                ) : (
                    <>
                        <ul className="flex flex-col gap-3 md:hidden">
                            {registros.data.map((registro) => (
                                <li
                                    key={registro.id}
                                    className="min-w-0 rounded-xl border border-border bg-card p-4"
                                >
                                    <p className="font-semibold break-words">
                                        {registro.accion}
                                    </p>
                                    {registro.sujeto && (
                                        <p className="text-sm break-all">
                                            {registro.sujeto}
                                        </p>
                                    )}
                                    <p className="mt-2 text-sm break-words text-muted-foreground">
                                        {registro.quien} ·{' '}
                                        <time dateTime={registro.fecha}>
                                            {formatearFechaHora(registro.fecha)}
                                        </time>
                                    </p>
                                </li>
                            ))}
                        </ul>

                        <div className="hidden overflow-x-auto rounded-xl border border-border bg-card md:block">
                            <table className="w-full border-collapse text-sm">
                                <caption className="sr-only">
                                    Acciones registradas en la municipalidad
                                </caption>
                                <thead>
                                    <tr className="border-b border-border bg-muted text-left text-xs font-semibold text-muted-foreground">
                                        <th scope="col" className="px-4 py-3">
                                            Fecha
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Quién
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Acción
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Sujeto
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {registros.data.map((registro) => (
                                        <tr
                                            key={registro.id}
                                            className="border-b border-border last:border-b-0"
                                        >
                                            <td className="px-4 py-3.5 whitespace-nowrap">
                                                <time dateTime={registro.fecha}>
                                                    {formatearFechaHora(
                                                        registro.fecha,
                                                    )}
                                                </time>
                                            </td>
                                            <td className="px-4 py-3.5">
                                                {registro.quien}
                                            </td>
                                            <th
                                                scope="row"
                                                className="px-4 py-3.5 text-left font-semibold"
                                            >
                                                {registro.accion}
                                            </th>
                                            <td className="px-4 py-3.5 break-all text-muted-foreground">
                                                {registro.sujeto ?? '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {(registros.prev_page_url ||
                            registros.next_page_url) && (
                            <nav
                                aria-label="Paginación"
                                className="flex justify-between gap-2"
                            >
                                {registros.prev_page_url ? (
                                    <Button variant="outline" asChild>
                                        <Link href={registros.prev_page_url}>
                                            Anterior
                                        </Link>
                                    </Button>
                                ) : (
                                    <span />
                                )}
                                {registros.next_page_url && (
                                    <Button variant="outline" asChild>
                                        <Link href={registros.next_page_url}>
                                            Siguiente
                                        </Link>
                                    </Button>
                                )}
                            </nav>
                        )}
                    </>
                )}
            </div>
        </>
    );
}
