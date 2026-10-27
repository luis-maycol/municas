import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { formatearFechaHora } from '@/lib/fecha';
import { index } from '@/routes/admin/auditoria';

type Registro = {
    id: number;
    quien: string;
    accion: string;
    sujeto: string | null;
    municipalidad: string | null;
    detalle: Record<string, unknown> | null;
    cambios: Cambio[] | null;
    fecha: string;
};

type Cambio = {
    campo: string;
    antes: unknown;
    despues: unknown;
};

type Paginado<T> = {
    data: T[];
    prev_page_url: string | null;
    next_page_url: string | null;
};

function valorLegible(valor: unknown): string {
    if (valor === null || valor === undefined) {
        return '—';
    }

    if (
        typeof valor === 'string' ||
        typeof valor === 'number' ||
        typeof valor === 'boolean'
    ) {
        return String(valor);
    }

    return JSON.stringify(valor);
}

/**
 * El `detalle` tal como se guardó: el DNI ya viene enmascarado (`****5678`).
 */
function Detalle({
    detalle,
    cambios,
}: {
    detalle: Registro['detalle'];
    cambios: Registro['cambios'];
}) {
    if (cambios !== null) {
        return <Cambios cambios={cambios} />;
    }

    if (detalle === null || Object.keys(detalle).length === 0) {
        return <span className="text-muted-foreground">—</span>;
    }

    return (
        <dl className="grid gap-0.5 text-xs">
            {Object.entries(detalle).map(([clave, valor]) => (
                <div key={clave} className="flex flex-wrap gap-x-1.5">
                    <dt className="text-muted-foreground">{clave}:</dt>
                    <dd className="font-mono break-all">
                        {valorLegible(valor)}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/**
 * Lo que cambió, como pares legibles: «Máx. usuarios: 2 → 15».
 */
function Cambios({ cambios }: { cambios: Cambio[] }) {
    if (cambios.length === 0) {
        return (
            <span className="text-xs text-muted-foreground">Sin cambios</span>
        );
    }

    return (
        <dl className="grid gap-0.5 text-xs">
            {cambios.map((cambio) => (
                <div key={cambio.campo} className="flex flex-wrap gap-x-1.5">
                    <dt className="text-muted-foreground">{cambio.campo}:</dt>
                    <dd>
                        {valorLegible(cambio.antes)}{' '}
                        <span aria-hidden="true">→</span>
                        <span className="sr-only">pasa a</span>{' '}
                        {valorLegible(cambio.despues)}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

export default function AuditoriaDePlataforma({
    registros,
}: {
    registros: Paginado<Registro>;
}) {
    return (
        <>
            <Head title="Auditoría" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-[1.75rem] leading-tight font-bold">
                        Auditoría
                    </h1>
                    <p className="max-w-[72ch] text-sm text-muted-foreground">
                        Acciones de plataforma y las realizadas por un Súper
                        Admin sobre cualquier municipalidad. Solo lectura. Las
                        fechas están en hora de Perú.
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
                                    <p className="text-sm break-words">
                                        Municipalidad:{' '}
                                        {registro.municipalidad ??
                                            'Ninguna (plataforma)'}
                                    </p>
                                    <div className="mt-2">
                                        <Detalle
                                            detalle={registro.detalle}
                                            cambios={registro.cambios}
                                        />
                                    </div>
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
                                    Acciones de plataforma y del Súper Admin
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
                                        <th scope="col" className="px-4 py-3">
                                            Municipalidad
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Detalle
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {registros.data.map((registro) => (
                                        <tr
                                            key={registro.id}
                                            className="border-b border-border align-top last:border-b-0"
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
                                            <td className="px-4 py-3.5">
                                                {registro.municipalidad ?? (
                                                    <span className="text-muted-foreground">
                                                        Ninguna (plataforma)
                                                    </span>
                                                )}
                                            </td>
                                            <td className="max-w-xs px-4 py-3.5">
                                                <Detalle
                                                    detalle={registro.detalle}
                                                    cambios={registro.cambios}
                                                />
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

AuditoriaDePlataforma.layout = {
    breadcrumbs: [{ title: 'Auditoría', href: index() }],
};
