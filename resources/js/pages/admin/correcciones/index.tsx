import { Head, setLayoutProps } from '@inertiajs/react';
import DialogoDeAccion from '@/components/dialogo-de-accion';
import {
    Campo,
    CLASE_AREA_DE_TEXTO,
} from '@/components/municipalidad-formulario';
import {
    AccionesDeResolucion,
    Paginacion,
} from '@/components/resolucion-de-solicitud';
import type { Paginado } from '@/components/resolucion-de-solicitud';
import { formatearDiaDeCalendario, formatearFechaHora } from '@/lib/fecha';
import { index, update, validacion } from '@/routes/admin/correcciones';

type Solicitud = {
    id: number;
    campo: 'dni' | 'nombres' | 'fecha_nacimiento';
    campo_etiqueta: string;
    valor_actual: string;
    valor_solicitado: string;
    motivo: string;
    postulante: { dni: string; nombres: string };
    solicitada_en: string | null;
    revision_vence_en: string;
};

type Props = {
    solicitudes: Paginado<Solicitud>;
};

function valorLegible(solicitud: Solicitud, valor: string): string {
    return solicitud.campo === 'fecha_nacimiento'
        ? formatearDiaDeCalendario(valor)
        : valor;
}

function Valor({ solicitud, valor }: { solicitud: Solicitud; valor: string }) {
    return (
        <span
            className={
                solicitud.campo === 'dni'
                    ? 'font-mono whitespace-nowrap'
                    : 'break-words'
            }
        >
            {valorLegible(solicitud, valor)}
        </span>
    );
}

function Cambio({ solicitud }: { solicitud: Solicitud }) {
    return (
        <dl className="grid gap-0.5 text-celda">
            <div>
                <dt className="inline text-muted-foreground">Actual: </dt>
                <dd className="inline">
                    <Valor
                        solicitud={solicitud}
                        valor={solicitud.valor_actual}
                    />
                </dd>
            </div>
            <div>
                <dt className="inline text-muted-foreground">Solicitado: </dt>
                <dd className="inline font-semibold">
                    <Valor
                        solicitud={solicitud}
                        valor={solicitud.valor_solicitado}
                    />
                </dd>
            </div>
        </dl>
    );
}

function Acciones({
    solicitud,
    anchoCompleto = false,
}: {
    solicitud: Solicitud;
    anchoCompleto?: boolean;
}) {
    const nombre = solicitud.postulante.nombres;
    const cambio = `${solicitud.campo_etiqueta}: «${valorLegible(solicitud, solicitud.valor_actual)}» pasará a «${valorLegible(solicitud, solicitud.valor_solicitado)}».`;

    return (
        <AccionesDeResolucion
            clave={`correccion-${solicitud.id}`}
            nombre={nombre}
            accion={update.form(solicitud.id)}
            tituloAprobar={`¿Aprobar la corrección de ${nombre}?`}
            descripcionAprobar={`${cambio} El cambio queda auditado y se avisa al postulante por correo.`}
            etiquetaAprobar="Aprobar corrección"
            tituloRechazar={`¿Rechazar la corrección de ${nombre}?`}
            descripcionRechazar="El dato no cambia. El postulante recibe la observación por correo."
            anchoCompleto={anchoCompleto}
        >
            <DialogoDeAccion
                disparador={
                    <>
                        Pedir validación
                        <span className="sr-only"> a {nombre}</span>
                    </>
                }
                titulo={`Pedir validación a ${nombre}`}
                descripcion="La consulta llega al correo del postulante. La solicitud sigue pendiente hasta que la resuelvas."
                accion={validacion.form(solicitud.id)}
                etiquetaConfirmar="Enviar consulta"
                claseDisparador={anchoCompleto ? 'w-full sm:w-auto' : undefined}
                camposConError={['consulta']}
            >
                {(errores) => (
                    <Campo
                        id={`validacion-${solicitud.id}-consulta`}
                        etiqueta="Consulta"
                        error={errores.consulta}
                    >
                        {(describedBy) => (
                            <textarea
                                id={`validacion-${solicitud.id}-consulta`}
                                name="consulta"
                                maxLength={2000}
                                rows={4}
                                required
                                className={CLASE_AREA_DE_TEXTO}
                                aria-invalid={
                                    errores.consulta ? true : undefined
                                }
                                aria-describedby={describedBy}
                            />
                        )}
                    </Campo>
                )}
            </DialogoDeAccion>
        </AccionesDeResolucion>
    );
}

export default function CorreccionesDeIdentidad({ solicitudes }: Props) {
    setLayoutProps({
        breadcrumbs: [{ title: 'Correcciones de identidad', href: index() }],
    });

    return (
        <>
            <Head title="Correcciones de identidad" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-titulo-pagina font-bold">
                        Correcciones de identidad
                    </h1>
                    <p className="max-w-3xl text-cuerpo text-muted-foreground">
                        Solicitudes pendientes, de la más próxima a vencer a la
                        más lejana. El plazo de revisión es de 5 días hábiles.
                        Fechas en hora de Lima.
                    </p>
                </header>

                {solicitudes.data.length === 0 ? (
                    <div className="rounded-xl border border-border bg-card p-8">
                        <p className="text-ayuda text-muted-foreground">
                            No hay solicitudes de corrección pendientes.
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
                                    <p className="mt-3 text-celda font-semibold">
                                        {solicitud.campo_etiqueta}
                                    </p>
                                    <Cambio solicitud={solicitud} />
                                    <p className="mt-2 text-celda break-words">
                                        <span className="text-muted-foreground">
                                            Motivo:{' '}
                                        </span>
                                        {solicitud.motivo}
                                    </p>
                                    <p className="mt-2 text-celda">
                                        <span className="text-muted-foreground">
                                            Revisar hasta:{' '}
                                        </span>
                                        {formatearFechaHora(
                                            solicitud.revision_vence_en,
                                        )}
                                    </p>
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
                                    Solicitudes de corrección de identidad
                                    pendientes
                                </caption>
                                <thead>
                                    <tr className="border-b border-border bg-muted text-left text-ayuda font-semibold text-muted-foreground">
                                        <th scope="col" className="px-4 py-3">
                                            Postulante
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Corrección
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Motivo
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            Revisar hasta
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
                                            <td className="px-4 py-3.5">
                                                <span className="mb-0.5 block font-semibold">
                                                    {solicitud.campo_etiqueta}
                                                </span>
                                                <Cambio solicitud={solicitud} />
                                            </td>
                                            <td className="max-w-xs px-4 py-3.5 break-words">
                                                {solicitud.motivo}
                                            </td>
                                            <td className="px-4 py-3.5 whitespace-nowrap">
                                                {formatearFechaHora(
                                                    solicitud.revision_vence_en,
                                                )}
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
