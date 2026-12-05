import { Head, setLayoutProps } from '@inertiajs/react';
import {
    AccionesDeResolucion,
    Paginacion,
} from '@/components/resolucion-de-solicitud';
import type { Paginado } from '@/components/resolucion-de-solicitud';
import { formatearFechaHora } from '@/lib/fecha';
import { index, update } from '@/routes/admin/eliminaciones';

type Solicitud = {
    id: number;
    motivo: string | null;
    postulante: { dni: string; nombres: string };
    solicitada_en: string | null;
    /** Por qué todavía no se puede aprobar, o nulo (R-98). */
    bloqueo: string | null;
};

type Props = {
    solicitudes: Paginado<Solicitud>;
};

function Acciones({
    solicitud,
    anchoCompleto = false,
}: {
    solicitud: Solicitud;
    anchoCompleto?: boolean;
}) {
    const nombre = solicitud.postulante.nombres;

    return (
        <AccionesDeResolucion
            clave={`eliminacion-${solicitud.id}`}
            nombre={nombre}
            accion={update.form(solicitud.id)}
            tituloAprobar={`¿Anonimizar la cuenta de ${nombre}?`}
            descripcionAprobar={
                <>
                    <strong>
                        La cuenta se anonimizará y no se puede deshacer.
                    </strong>{' '}
                    Se vacían el DNI, los nombres, el correo y el celular, se
                    borran la formación, la experiencia y los cambios de correo,
                    y la cuenta ya no podrá iniciar sesión. Las postulaciones
                    enviadas y la auditoría se conservan.
                </>
            }
            etiquetaAprobar="Aprobar y anonimizar"
            aprobarEsPeligroso
            tituloRechazar={`¿Rechazar la eliminación de ${nombre}?`}
            descripcionRechazar="La cuenta sigue activa. El postulante recibe la observación por correo."
            anchoCompleto={anchoCompleto}
        />
    );
}

function Bloqueo({ bloqueo }: { bloqueo: string | null }) {
    return bloqueo ? (
        <p className="mt-2 rounded-lg border border-border bg-muted p-2 text-celda">
            {bloqueo}
        </p>
    ) : null;
}

function Motivo({ motivo }: { motivo: string | null }) {
    return motivo ? (
        <>{motivo}</>
    ) : (
        <span className="text-muted-foreground">Sin motivo</span>
    );
}

export default function EliminacionesDeCuenta({ solicitudes }: Props) {
    setLayoutProps({
        breadcrumbs: [{ title: 'Eliminaciones de cuenta', href: index() }],
    });

    return (
        <>
            <Head title="Eliminaciones de cuenta" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-titulo-pagina font-bold">
                        Eliminaciones de cuenta
                    </h1>
                    <p className="max-w-3xl text-cuerpo text-muted-foreground">
                        Solicitudes pendientes, de la más antigua a la más
                        reciente. Aprobar una anonimiza la cuenta del
                        postulante. Fechas en hora de Lima.
                    </p>
                </header>

                {solicitudes.data.length === 0 ? (
                    <div className="rounded-xl border border-border bg-card p-8">
                        <p className="text-ayuda text-muted-foreground">
                            No hay solicitudes de eliminación pendientes.
                        </p>
                    </div>
                ) : (
                    <>
                        <ul className="flex flex-col gap-3 lg:hidden">
                            {solicitudes.data.map((solicitud) => (
                                <li
                                    key={solicitud.id}
                                    className="min-w-0 rounded-xl border border-border bg-card p-4"
                                >
                                    <p className="font-semibold break-words">
                                        {solicitud.postulante.nombres}
                                    </p>
                                    <p className="text-ayuda text-muted-foreground">
                                        DNI{' '}
                                        <span className="font-mono">
                                            {solicitud.postulante.dni}
                                        </span>
                                    </p>
                                    <p className="mt-3 text-celda break-words">
                                        <span className="text-muted-foreground">
                                            Motivo:{' '}
                                        </span>
                                        <Motivo motivo={solicitud.motivo} />
                                    </p>
                                    <Bloqueo bloqueo={solicitud.bloqueo} />
                                    {solicitud.solicitada_en && (
                                        <p className="mt-2 text-celda">
                                            <span className="text-muted-foreground">
                                                Solicitada:{' '}
                                            </span>
                                            {formatearFechaHora(
                                                solicitud.solicitada_en,
                                            )}
                                        </p>
                                    )}
                                    <div className="mt-4">
                                        <Acciones
                                            solicitud={solicitud}
                                            anchoCompleto
                                        />
                                    </div>
                                </li>
                            ))}
                        </ul>

                        <div className="hidden overflow-x-auto rounded-xl border border-border bg-card lg:block">
                            <table className="w-full border-collapse text-celda">
                                <caption className="sr-only">
                                    Solicitudes de eliminación de cuenta
                                    pendientes
                                </caption>
                                <thead>
                                    <tr className="border-b border-border bg-muted text-left text-ayuda font-semibold text-muted-foreground">
                                        <th scope="col" className="px-4 py-3">
                                            Postulante
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Motivo
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Solicitada
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 text-right"
                                        >
                                            <span className="sr-only">
                                                Acciones
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {solicitudes.data.map((solicitud) => (
                                        <tr
                                            key={solicitud.id}
                                            className="border-b border-border align-top last:border-b-0"
                                        >
                                            <th
                                                scope="row"
                                                className="px-4 py-3.5 text-left font-normal"
                                            >
                                                <span className="block font-semibold">
                                                    {
                                                        solicitud.postulante
                                                            .nombres
                                                    }
                                                </span>
                                                <span className="font-mono whitespace-nowrap text-muted-foreground">
                                                    {' '}
                                                    {solicitud.postulante.dni}
                                                </span>
                                            </th>
                                            <td className="max-w-sm px-4 py-3.5 break-words">
                                                <Motivo
                                                    motivo={solicitud.motivo}
                                                />
                                                <Bloqueo
                                                    bloqueo={solicitud.bloqueo}
                                                />
                                            </td>
                                            <td className="px-4 py-3.5 whitespace-nowrap">
                                                {solicitud.solicitada_en
                                                    ? formatearFechaHora(
                                                          solicitud.solicitada_en,
                                                      )
                                                    : '—'}
                                            </td>
                                            <td className="px-4 py-3.5">
                                                <Acciones
                                                    solicitud={solicitud}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <Paginacion pagina={solicitudes} />
                    </>
                )}
            </div>
        </>
    );
}
