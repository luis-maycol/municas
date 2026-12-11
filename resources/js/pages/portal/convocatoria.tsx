import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useEffect, useState } from 'react';
import LogoMunicipalidad from '@/components/logo-municipalidad';
import BotonAsistente from '@/components/portal/asistente/boton-asistente';
import AvisoMunicipalidad from '@/components/portal/aviso-municipalidad';
import Comunicados, { EnlaceDeDescarga } from '@/components/portal/comunicados';
import Cronograma from '@/components/portal/cronograma';
import CuentaRegresiva from '@/components/portal/cuenta-regresiva';
import InsigniaEstado from '@/components/portal/insignia-estado';
import ListaRequisitos from '@/components/portal/lista-requisitos';
import { Button } from '@/components/ui/button';
import {
    crearRelojDelServidor,
    seguirEstadoDelPlazo,
} from '@/lib/cuenta-regresiva';
import type { CambioDeEstado } from '@/lib/cuenta-regresiva';
import { finDePlazo, formatearFechaHoraLarga } from '@/lib/fecha';
import { formatearRemuneracion } from '@/lib/moneda';
import portal from '@/routes/portal';
import { show as postulacion } from '@/routes/postulacion';
import type { AsistenteDelPortal, DetalleDeConvocatoria } from '@/types/portal';

type Props = {
    convocatoria: DetalleDeConvocatoria;
    /** Solo con un postulante en sesión que ya tiene postulación en esta convocatoria (005). */
    mi_postulacion?: { estado: string } | null;
    hora_servidor: string;
    asistente: AsistenteDelPortal;
};

type Cuenta = {
    modo: 'inicio' | 'cierre';
    objetivo: string;
    horaServidor: string;
};

/**
 * Cuenta regresiva según el estado efectivo (FR-032): hasta el inicio en «Publicada» y hasta el
 * cierre en «En postulación»; en los demás estados no hay cuenta.
 */
function cuentaDe(
    convocatoria: DetalleDeConvocatoria,
    horaServidor: string,
): Cuenta | null {
    if (
        convocatoria.estado_efectivo === 'publicada' &&
        convocatoria.postulacion_inicio_en
    ) {
        return {
            modo: 'inicio',
            objetivo: convocatoria.postulacion_inicio_en,
            horaServidor,
        };
    }

    if (
        convocatoria.estado_efectivo === 'en_postulacion' &&
        convocatoria.postulacion_cierre_en
    ) {
        return {
            modo: 'cierre',
            objetivo: convocatoria.postulacion_cierre_en,
            horaServidor,
        };
    }

    return null;
}

/**
 * Estado, etiqueta y cuenta que se muestran sin recargar: parten del estado efectivo que envió
 * el servidor y avanzan en cada hito con el reloj del servidor (`hora_servidor`), nunca con el
 * del dispositivo. Tras un cambio en vivo, la tarjeta cuenta hasta el cierre y, al pasarlo,
 * queda en «Postulación cerrada».
 */
function useEstadoEnVivo(
    convocatoria: DetalleDeConvocatoria,
    horaServidor: string,
) {
    const [cambio, setCambio] = useState<
        (CambioDeEstado & { base: string }) | null
    >(null);
    const {
        estado_efectivo: estado,
        postulacion_inicio_en: inicio,
        postulacion_cierre_en: cierre,
    } = convocatoria;

    useEffect(
        () =>
            seguirEstadoDelPlazo({
                estado,
                plazo: { inicio, cierre },
                reloj: crearRelojDelServidor(horaServidor),
                alCambiar: (nuevo) =>
                    setCambio({ ...nuevo, base: horaServidor }),
            }),
        [estado, inicio, cierre, horaServidor],
    );

    // Un cambio vale solo para la visita en la que ocurrió (cada visita trae su hora_servidor).
    if (cambio === null || cambio.base !== horaServidor) {
        return {
            estado,
            etiqueta: convocatoria.estado_etiqueta,
            cuenta: cuentaDe(convocatoria, horaServidor),
        };
    }

    return {
        estado: cambio.estado,
        etiqueta: cambio.etiqueta,
        cuenta: cierre
            ? {
                  modo: 'cierre' as const,
                  objetivo: cierre,
                  horaServidor: cambio.horaServidor,
              }
            : null,
    };
}

function Dato({ etiqueta, valor }: { etiqueta: string; valor: string }) {
    return (
        <div className="grid gap-0.5">
            <dt className="text-ayuda text-muted-foreground">{etiqueta}</dt>
            <dd className="text-cuerpo">{valor}</dd>
        </div>
    );
}

/**
 * Detalle público de una convocatoria (US3-3, FR-031): estado, aviso de la municipalidad,
 * cuenta regresiva con la hora del servidor, objeto, puestos con sus requisitos por grupo,
 * bonificaciones, bases y formatos, cronograma y comunicados. Los textos libres van como texto
 * plano (FR-037) y el comité no se muestra (FR-014).
 */
export default function PortalConvocatoria({
    convocatoria,
    mi_postulacion: miPostulacion = null,
    hora_servidor,
    asistente,
}: Props) {
    const { estado, etiqueta, cuenta } = useEstadoEnVivo(
        convocatoria,
        hora_servidor,
    );
    const { bonificaciones } = convocatoria;
    const rutaDePostulacion = postulacion([
        convocatoria.municipalidad.slug,
        convocatoria.id,
    ]);
    // «Postular» solo «En postulación» y con la municipalidad activa (FR-001); quien ya postuló
    // siempre puede volver a su postulación.
    const puedePostular =
        estado === 'en_postulacion' &&
        convocatoria.municipalidad.estado === 'activa';

    return (
        <>
            <Head title={convocatoria.codigo} />

            <Link
                href={portal.index()}
                className="mb-6 inline-flex min-h-11 items-center gap-2 rounded-lg text-etiqueta font-semibold text-primary underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
            >
                <ArrowLeft aria-hidden="true" className="size-4" />
                Todas las convocatorias
            </Link>

            <header className="mb-8 grid gap-4">
                <div className="flex items-center gap-3">
                    <LogoMunicipalidad
                        razonSocial={convocatoria.municipalidad.razon_social}
                        src={convocatoria.municipalidad.logo_url}
                        width={48}
                        height={48}
                        className="size-12"
                    />
                    <div>
                        <p className="text-etiqueta font-semibold">
                            <Link
                                href={portal.municipalidad(
                                    convocatoria.municipalidad.slug,
                                )}
                                className="rounded-sm underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                            >
                                {convocatoria.municipalidad.razon_social}
                            </Link>
                        </p>
                        <p className="text-ayuda text-muted-foreground">
                            {convocatoria.provincia
                                ? `Provincia de ${convocatoria.provincia.nombre}`
                                : 'Provincia no registrada'}
                        </p>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <h1 className="text-titulo-pagina font-bold tracking-tight">
                        {convocatoria.codigo}
                    </h1>
                    <InsigniaEstado estado={estado} etiqueta={etiqueta} />
                </div>

                <AvisoMunicipalidad
                    municipalidad={convocatoria.municipalidad}
                />

                {convocatoria.tiene_resultados && (
                    <div>
                        <Button asChild size="lg" variant="outline">
                            <Link
                                href={portal.resultados.show({
                                    municipalidad:
                                        convocatoria.municipalidad.slug,
                                    convocatoria: convocatoria.id,
                                })}
                            >
                                Ver resultados
                            </Link>
                        </Button>
                    </div>
                )}

                {(miPostulacion !== null || puedePostular) && (
                    <div>
                        <Button asChild size="lg">
                            <Link href={rutaDePostulacion}>
                                {miPostulacion !== null
                                    ? 'Ver mi postulación'
                                    : 'Postular'}
                            </Link>
                        </Button>
                    </div>
                )}
            </header>

            <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start">
                <div className="grid min-w-0 gap-8">
                    <section aria-labelledby="objeto" className="grid gap-2">
                        <h2
                            id="objeto"
                            className="text-titulo-tarjeta font-semibold"
                        >
                            Objeto de la convocatoria
                        </h2>
                        <p className="max-w-[72ch] text-cuerpo whitespace-pre-line">
                            {convocatoria.objeto}
                        </p>
                    </section>

                    <section aria-labelledby="puestos" className="grid gap-4">
                        <h2
                            id="puestos"
                            className="text-titulo-tarjeta font-semibold"
                        >
                            {convocatoria.puestos.length === 1
                                ? 'Puesto'
                                : `Puestos (${convocatoria.puestos.length})`}
                        </h2>

                        {convocatoria.puestos.map((puesto) => (
                            <article
                                key={puesto.id}
                                className="grid gap-5 rounded-xl border border-border bg-card p-5 sm:p-7"
                            >
                                <h3 className="text-titulo-tarjeta font-semibold">
                                    {puesto.cargo}
                                </h3>
                                <dl className="grid gap-4 sm:grid-cols-2">
                                    <Dato
                                        etiqueta="Unidad orgánica"
                                        valor={puesto.unidad_organica}
                                    />
                                    <Dato
                                        etiqueta="Plazas"
                                        valor={String(puesto.plazas)}
                                    />
                                    <Dato
                                        etiqueta="Remuneración mensual"
                                        valor={formatearRemuneracion(
                                            puesto.remuneracion_centimos,
                                        )}
                                    />
                                    <Dato
                                        etiqueta="Lugar de prestación del servicio"
                                        valor={puesto.lugar_prestacion}
                                    />
                                    <Dato
                                        etiqueta="Duración del contrato"
                                        valor={puesto.duracion_contrato}
                                    />
                                </dl>
                                <div className="grid gap-3 border-t border-border pt-5">
                                    <p className="text-etiqueta font-semibold">
                                        Requisitos mínimos
                                    </p>
                                    <ListaRequisitos
                                        grupos={puesto.requisitos}
                                    />
                                </div>
                            </article>
                        ))}
                    </section>

                    {(bonificaciones.discapacidad || bonificaciones.ffaa) && (
                        <section
                            aria-labelledby="bonificaciones"
                            className="grid gap-2"
                        >
                            <h2
                                id="bonificaciones"
                                className="text-titulo-tarjeta font-semibold"
                            >
                                Bonificaciones de ley
                            </h2>
                            <ul className="grid list-disc gap-1 pl-5 text-cuerpo">
                                {bonificaciones.discapacidad && (
                                    <li>
                                        15 % sobre el puntaje final si tienes
                                        discapacidad (Ley 29973).
                                    </li>
                                )}
                                {bonificaciones.ffaa && (
                                    <li>
                                        10 % sobre el puntaje final si eres
                                        licenciado de las Fuerzas Armadas (Ley
                                        29248).
                                    </li>
                                )}
                            </ul>
                        </section>
                    )}

                    <section
                        aria-labelledby="comunicados"
                        className="grid gap-4"
                    >
                        <h2
                            id="comunicados"
                            className="text-titulo-tarjeta font-semibold"
                        >
                            Comunicados y fe de erratas
                        </h2>
                        <Comunicados comunicados={convocatoria.comunicados} />
                    </section>
                </div>

                <aside className="grid gap-6" aria-label="Fechas y documentos">
                    {cuenta && (
                        <CuentaRegresiva
                            key={cuenta.modo}
                            horaServidor={cuenta.horaServidor}
                            objetivo={cuenta.objetivo}
                            modo={cuenta.modo}
                        />
                    )}

                    {convocatoria.postulacion_inicio_en &&
                        convocatoria.postulacion_cierre_en && (
                            <p className="rounded-xl border border-border bg-card p-5 text-cuerpo">
                                <span className="block text-etiqueta font-semibold">
                                    Postulación
                                </span>
                                Desde el{' '}
                                {formatearFechaHoraLarga(
                                    convocatoria.postulacion_inicio_en,
                                )}{' '}
                                ·{' '}
                                {finDePlazo(convocatoria.postulacion_cierre_en)}
                            </p>
                        )}

                    <section
                        aria-labelledby="documentos"
                        className="grid gap-2 rounded-xl border border-border bg-card p-5"
                    >
                        <h2
                            id="documentos"
                            className="text-titulo-tarjeta font-semibold"
                        >
                            Bases y formatos
                        </h2>
                        {convocatoria.documentos.length === 0 ? (
                            <p className="text-cuerpo text-muted-foreground">
                                Esta convocatoria no tiene documentos para
                                descargar.
                            </p>
                        ) : (
                            <ul className="grid gap-1">
                                {convocatoria.documentos.map((documento) => (
                                    <li key={documento.id}>
                                        <EnlaceDeDescarga
                                            documento={documento}
                                        />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section
                        aria-labelledby="cronograma"
                        className="grid gap-4 rounded-xl border border-border bg-card p-5"
                    >
                        <h2
                            id="cronograma"
                            className="text-titulo-tarjeta font-semibold"
                        >
                            Cronograma
                        </h2>
                        <p className="text-ayuda text-muted-foreground">
                            Fechas y horas de Lima.
                        </p>
                        <Cronograma etapas={convocatoria.cronograma} />
                    </section>
                </aside>
            </div>

            <BotonAsistente asistente={asistente} />
        </>
    );
}
