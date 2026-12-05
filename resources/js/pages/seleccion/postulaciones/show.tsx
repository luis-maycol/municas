import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import RequisitosEnviados, {
    CLASE_TARJETA,
    ListaDeSustentosEnviados,
} from '@/components/postulacion/requisitos-enviados';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    formatearDiaDeCalendario,
    formatearFechaHoraConSegundos,
} from '@/lib/fecha';
import { index as seleccion } from '@/routes/seleccion';
import { index, show } from '@/routes/seleccion/postulaciones';
import { show as verSustento } from '@/routes/seleccion/sustentos';
import type { ExpedienteDeSeleccion } from '@/types/seleccion';

type Props = {
    convocatoria: { id: number; codigo: string };
    postulacion: { id: number; codigo: string };
    expediente: ExpedienteDeSeleccion;
};

/**
 * Expediente de la versión vigente en solo lectura (FR-031): sin ningún formulario. Cada sustento
 * se pide al servidor, que audita la apertura y redirige a una dirección temporal.
 */
export default function ExpedienteDeLaPostulacion({
    convocatoria,
    postulacion,
    expediente,
}: Props) {
    const slug = usePage().props.municipalidadSlug ?? '';
    const argumentos = { municipalidad: slug, convocatoria: convocatoria.id };
    const url = (sustento: number) =>
        verSustento.url({
            ...argumentos,
            postulacion: postulacion.id,
            sustento,
        });
    const { identidad } = expediente;
    const datos = [
        { etiqueta: 'Puesto', valor: expediente.puesto },
        { etiqueta: 'Postulante', valor: identidad.nombres },
        { etiqueta: 'DNI', valor: identidad.dni },
        ...(expediente.datos_suprimidos
            ? []
            : [
                  {
                      etiqueta: 'Fecha de nacimiento',
                      valor: formatearDiaDeCalendario(
                          identidad.fecha_nacimiento,
                      ),
                  },
              ]),
        { etiqueta: 'Versión', valor: String(expediente.numero) },
        {
            etiqueta: 'Enviada el (hora de Lima)',
            valor: formatearFechaHoraConSegundos(expediente.enviada_en),
        },
        {
            etiqueta: 'Huella del expediente',
            valor: expediente.huella,
            mono: true,
        },
        {
            etiqueta: 'Sello de integridad',
            valor: expediente.sello ?? '',
            mono: true,
        },
    ];

    setLayoutProps({
        breadcrumbs: [
            { title: 'Selección', href: seleccion(slug) },
            { title: convocatoria.codigo, href: index(argumentos) },
            {
                title: postulacion.codigo,
                href: show({ ...argumentos, postulacion: postulacion.id }),
            },
        ],
    });

    return (
        <>
            <Head title={`Expediente ${postulacion.codigo}`} />

            <div className="flex max-w-[880px] flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-titulo-pagina font-bold break-words">
                        Expediente{' '}
                        <span className="font-mono">{postulacion.codigo}</span>
                    </h1>
                    <p className="text-ayuda text-muted-foreground">
                        {convocatoria.codigo} · Solo lectura. La apertura queda
                        registrada en la auditoría.
                    </p>
                </header>

                {expediente.datos_suprimidos && (
                    <Alert variant="warning" role="note">
                        <AlertTitle>Datos personales eliminados</AlertTitle>
                        <AlertDescription>
                            La cuenta se eliminó y se cumplió el plazo de
                            conservación. Quedan el código, las versiones, las
                            fechas y las huellas.
                        </AlertDescription>
                    </Alert>
                )}

                <dl className={CLASE_TARJETA}>
                    {datos.map(({ etiqueta, valor, mono }) => (
                        <div key={etiqueta} className="grid gap-0.5">
                            <dt className="text-ayuda text-muted-foreground">
                                {etiqueta}
                            </dt>
                            <dd
                                className={
                                    mono
                                        ? 'font-mono text-ayuda break-all'
                                        : 'text-cuerpo font-semibold break-words'
                                }
                            >
                                {valor}
                            </dd>
                        </div>
                    ))}
                </dl>

                <section
                    aria-labelledby="titulo-requisitos"
                    className="grid gap-4"
                >
                    <h2
                        id="titulo-requisitos"
                        className="text-titulo-tarjeta font-semibold"
                    >
                        Requisitos del puesto
                    </h2>
                    <RequisitosEnviados
                        requisitos={expediente.requisitos}
                        url={url}
                    />
                </section>

                <section
                    aria-labelledby="titulo-bonificaciones"
                    className="grid gap-4"
                >
                    <h2
                        id="titulo-bonificaciones"
                        className="text-titulo-tarjeta font-semibold"
                    >
                        Bonificaciones declaradas
                    </h2>
                    {expediente.bonificaciones.length === 0 ? (
                        <p className="text-ayuda text-muted-foreground">
                            No declaró bonificaciones.
                        </p>
                    ) : (
                        expediente.bonificaciones.map((bonificacion) => (
                            <div
                                key={bonificacion.tipo}
                                className={CLASE_TARJETA}
                            >
                                <h3 className="font-semibold">
                                    {bonificacion.etiqueta}
                                </h3>
                                <ListaDeSustentosEnviados
                                    sustentos={bonificacion.sustentos}
                                    url={url}
                                />
                            </div>
                        ))
                    )}
                </section>

                <section
                    aria-labelledby="titulo-aceptaciones"
                    className={CLASE_TARJETA}
                >
                    <h2
                        id="titulo-aceptaciones"
                        className="text-titulo-tarjeta font-semibold"
                    >
                        Declaraciones y consentimiento aceptados
                    </h2>
                    <ul className="grid gap-3">
                        {expediente.aceptaciones.map((aceptacion, posicion) => (
                            <li
                                key={posicion}
                                className="grid gap-0.5 rounded-lg border border-border p-3"
                            >
                                <p className="font-semibold break-words">
                                    {aceptacion.titulo}
                                </p>
                                <p className="text-ayuda text-muted-foreground">
                                    {aceptacion.version === null
                                        ? 'Formato de la convocatoria'
                                        : `Versión ${aceptacion.version}`}
                                    {` · aceptada el ${formatearFechaHoraConSegundos(aceptacion.aceptada_en)}`}
                                </p>
                                <p className="text-ayuda break-all">
                                    Huella SHA-256:{' '}
                                    <span className="font-mono">
                                        {aceptacion.sha256}
                                    </span>
                                </p>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </>
    );
}
