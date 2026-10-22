import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import EstadoMunicipalidad from '@/components/estado-municipalidad';
import LogoMunicipalidad from '@/components/logo-municipalidad';
import type { DatosDeMunicipalidad } from '@/components/municipalidad-formulario';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/admin/municipalidades';

type Pagina = {
    data: DatosDeMunicipalidad[];
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export default function ListaDeMunicipalidades({
    municipalidades,
}: {
    municipalidades: Pagina;
}) {
    return (
        <>
            <Head title="Municipalidades" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div className="space-y-1">
                        <h1 className="text-[1.75rem] leading-tight font-bold">
                            Municipalidades
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Gestiona el alta, el plan y el estado de cada
                            municipalidad.
                        </p>
                    </div>
                    <Button asChild>
                        <Link href={create()}>
                            <Plus aria-hidden="true" />
                            Registrar municipalidad
                        </Link>
                    </Button>
                </header>

                {municipalidades.data.length === 0 ? (
                    <div className="rounded-xl border border-border bg-card p-8">
                        <p className="mb-4 text-sm text-muted-foreground">
                            Aún no hay municipalidades registradas. Registra la
                            primera para invitar a su administrador de Recursos
                            Humanos.
                        </p>
                        <Button asChild>
                            <Link href={create()}>Registrar municipalidad</Link>
                        </Button>
                    </div>
                ) : (
                    <>
                        <div className="overflow-x-auto rounded-xl border border-border bg-card">
                            <table className="w-full border-collapse text-sm">
                                <caption className="sr-only">
                                    Municipalidades registradas, con su plan y
                                    estado
                                </caption>
                                <thead>
                                    <tr className="border-b border-border bg-muted text-left text-xs font-semibold text-muted-foreground">
                                        <th scope="col" className="px-4 py-3">
                                            Municipalidad
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            RUC
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Identificador
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Plan
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Estado
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            <span className="sr-only">
                                                Acciones
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {municipalidades.data.map(
                                        (municipalidad) => (
                                            <tr
                                                key={municipalidad.id}
                                                className="border-b border-border last:border-b-0"
                                            >
                                                <th
                                                    scope="row"
                                                    className="px-4 py-3.5 text-left font-normal"
                                                >
                                                    <div className="flex items-center gap-3">
                                                        <LogoMunicipalidad
                                                            razonSocial={
                                                                municipalidad.razon_social
                                                            }
                                                            src={
                                                                municipalidad.logo_url
                                                            }
                                                        />
                                                        <div>
                                                            <div className="font-semibold">
                                                                {
                                                                    municipalidad.razon_social
                                                                }
                                                            </div>
                                                            <div className="text-xs text-muted-foreground">
                                                                {
                                                                    municipalidad.tipo_etiqueta
                                                                }{' '}
                                                                · Ubigeo{' '}
                                                                {
                                                                    municipalidad.ubigeo
                                                                }
                                                            </div>
                                                        </div>
                                                    </div>
                                                </th>
                                                <td className="px-4 py-3.5 font-mono">
                                                    {municipalidad.ruc}
                                                </td>
                                                <td className="px-4 py-3.5 font-mono">
                                                    {municipalidad.slug}
                                                </td>
                                                <td className="px-4 py-3.5">
                                                    {municipalidad.plan}
                                                </td>
                                                <td className="px-4 py-3.5">
                                                    <EstadoMunicipalidad
                                                        estado={
                                                            municipalidad.estado
                                                        }
                                                        etiqueta={
                                                            municipalidad.estado_etiqueta
                                                        }
                                                    />
                                                </td>
                                                <td className="px-4 py-3.5 text-right">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        asChild
                                                    >
                                                        <Link
                                                            href={show(
                                                                municipalidad.slug,
                                                            )}
                                                        >
                                                            Ver
                                                            <span className="sr-only">
                                                                {' '}
                                                                {
                                                                    municipalidad.razon_social
                                                                }
                                                            </span>
                                                        </Link>
                                                    </Button>
                                                </td>
                                            </tr>
                                        ),
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {(municipalidades.prev_page_url ||
                            municipalidades.next_page_url) && (
                            <nav
                                aria-label="Paginación"
                                className="flex items-center justify-between gap-3"
                            >
                                {municipalidades.prev_page_url ? (
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={municipalidades.prev_page_url}
                                        >
                                            Anterior
                                        </Link>
                                    </Button>
                                ) : (
                                    <span />
                                )}
                                {municipalidades.next_page_url && (
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={municipalidades.next_page_url}
                                        >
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

ListaDeMunicipalidades.layout = {
    breadcrumbs: [{ title: 'Municipalidades', href: index() }],
};
