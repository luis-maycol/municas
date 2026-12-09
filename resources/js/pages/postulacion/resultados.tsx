import { Head, Link } from '@inertiajs/react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { formatearFechaLarga } from '@/lib/fecha';
import FormularioDeReclamo from '@/components/evaluacion/formulario-de-reclamo';
import { formatearFechaHora } from '@/lib/fecha';
import {
    estadoDelPlazo,
    textoPlazoPorAbrir,
    textoPuedesReclamar,
} from '@/lib/plazo-de-reclamos';
import { formatearPuntaje } from '@/lib/puntajes-de-entrevista';
import { index as misPostulaciones } from '@/routes/postulante/postulaciones';
import type {
    EtapaDeMisResultados,
    PropsDeMisResultados,
    ReclamoDelPostulante,
} from '@/types/postulacion';

/** Puntajes que se muestran de los resultados finales, en centésimas. */
const PUNTAJES = [
    ['curricular', 'Evaluación curricular'],
    ['entrevista', 'Entrevista personal'],
    ['total', 'Puntaje total'],
    ['final', 'Puntaje final'],
] as const;

type Publicada = Extract<EtapaDeMisResultados, { publicada: true }>;

/**
 * Mis resultados (FR-027, R-111): por etapa, lo que se publicó de mi postulación. Antes de
 * publicar solo dice «En evaluación». El detalle por requisito y la decisión de las
 * bonificaciones solo los ve el dueño. El plazo de reclamos se escribe con la hora de Lima.
 */
export default function MisResultados({
    municipalidad,
    convocatoria,
    codigo,
    etapas,
    hora_servidor,
}: PropsDeMisResultados) {
    return (
        <>
            <Head title={`Mis resultados · ${convocatoria.codigo}`} />

            <div className="grid gap-6">
                <header className="grid gap-1">
                    <p className="text-etiqueta font-semibold text-muted-foreground">
                        {municipalidad.razon_social}
                    </p>
                    <h1 className="text-titulo-pagina font-bold tracking-tight">
                        Mis resultados
                    </h1>
                    <p className="text-cuerpo break-words">
                        {convocatoria.codigo} · Código{' '}
                        <span className="font-mono font-semibold">
                            {codigo}
                        </span>
                    </p>
                </header>

                {etapas.map((etapa) =>
                    etapa.publicada ? (
                        <EtapaPublicada
                            key={etapa.etapa}
                            etapa={etapa}
                            municipalidad={municipalidad.slug}
                            convocatoria={convocatoria.id}
                            horaServidor={hora_servidor}
                        />
                    ) : (
                        <section
                            key={etapa.etapa}
                            aria-labelledby={`etapa-${etapa.etapa}`}
                            className="grid gap-1 rounded-xl border border-border bg-card p-5"
                        >
                            <h2
                                id={`etapa-${etapa.etapa}`}
                                className="text-titulo-tarjeta font-semibold"
                            >
                                {etapa.etiqueta}
                            </h2>
                            <p className="text-muted-foreground">
                                En evaluación.
                            </p>
                        </section>
                    ),
                )}

                <Button asChild variant="outline" className="w-fit">
                    <Link href={misPostulaciones()}>
                        Volver a mis postulaciones
                    </Link>
                </Button>
            </div>
        </>
    );
}

function EtapaPublicada({
    etapa,
    municipalidad,
    convocatoria,
    horaServidor,
}: {
    etapa: Publicada;
    municipalidad: string;
    convocatoria: number;
    horaServidor: string;
}) {
    const estadoDelReclamo = estadoDelPlazo(etapa.plazo, horaServidor);
    const requisitos = etapa.detalle?.requisitos ?? [];
    const bonificaciones = etapa.detalle?.bonificaciones ?? [];
    const puntajes = PUNTAJES.filter(
        ([clave]) => typeof etapa.publico?.[clave] === 'number',
    );
    const incumplidos = requisitos.filter(
        (requisito) => requisito.cumple === false,
    );

    return (
        <section
            aria-labelledby={`etapa-${etapa.etapa}`}
            className="grid gap-4 rounded-xl border border-border bg-card p-5"
        >
            <div className="grid gap-1">
                <h2
                    id={`etapa-${etapa.etapa}`}
                    className="text-titulo-tarjeta font-semibold"
                >
                    {etapa.etiqueta}
                </h2>
                <p className="text-cuerpo font-semibold">
                    Resultado: {etapa.resultado_etiqueta}
                </p>
                <p className="text-ayuda text-muted-foreground">
                    Publicado el{' '}
                    {formatearFechaLarga(etapa.publicacion.publicada_en)}
                    {etapa.publicacion.actualizada ? ' (actualizado)' : ''}.
                </p>
            </div>

            {puntajes.length > 0 && (
                <div className="grid gap-2">
                    <h3 className="text-etiqueta font-semibold">Puntajes</h3>
                    <ul className="grid gap-1">
                        {puntajes.map(([clave, etiqueta]) => (
                            <li key={clave} className="text-cuerpo">
                                {etiqueta}:{' '}
                                {formatearPuntaje(
                                    etapa.publico[clave] as number,
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {requisitos.length > 0 && (
                <div className="grid gap-2">
                    <h3 className="text-etiqueta font-semibold">Requisitos</h3>
                    <ul className="grid gap-2">
                        {requisitos.map((requisito) => (
                            <li
                                key={requisito.requisito_id}
                                className="grid gap-0.5 text-cuerpo"
                            >
                                <span className="break-words">
                                    {requisito.texto}
                                </span>
                                <span className="font-semibold">
                                    {requisito.cumple === true
                                        ? 'Cumple'
                                        : requisito.cumple === false
                                          ? 'No cumple'
                                          : 'Sin marcar'}
                                </span>
                                {requisito.cumple === false &&
                                    requisito.observacion && (
                                        <span className="text-ayuda text-muted-foreground">
                                            Observación: {requisito.observacion}
                                        </span>
                                    )}
                            </li>
                        ))}
                    </ul>
                    {incumplidos.length === 0 && (
                        <p className="text-ayuda text-muted-foreground">
                            No tienes requisitos observados.
                        </p>
                    )}
                </div>
            )}

            {bonificaciones.length > 0 && (
                <div className="grid gap-2">
                    <h3 className="text-etiqueta font-semibold">
                        Bonificaciones
                    </h3>
                    <ul className="grid gap-1">
                        {bonificaciones.map((bonificacion) => (
                            <li key={bonificacion.tipo} className="text-cuerpo">
                                {bonificacion.tipo === 'discapacidad'
                                    ? 'Discapacidad'
                                    : 'Licenciado de las Fuerzas Armadas'}
                                :{' '}
                                {bonificacion.aceptada
                                    ? 'Aceptada'
                                    : 'No aceptada'}
                                {bonificacion.observacion
                                    ? `. ${bonificacion.observacion}`
                                    : ''}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {etapa.plazo.inicio &&
                etapa.plazo.fin &&
                etapa.puede_reclamar &&
                !etapa.reclamo && (
                    <Alert role="note">
                        <AlertDescription>
                            {estadoDelReclamo === 'por_abrir'
                                ? `${textoPlazoPorAbrir(etapa.plazo.inicio, etapa.plazo.fin)}.`
                                : estadoDelReclamo === 'abierto'
                                  ? `${textoPuedesReclamar(etapa.plazo.fin)}.`
                                  : 'El plazo de reclamos de esta etapa ya no está abierto.'}
                        </AlertDescription>
                    </Alert>
                )}

            {etapa.reclamo ? (
                <DetalleDelReclamo reclamo={etapa.reclamo} />
            ) : (
                etapa.puede_reclamar &&
                etapa.plazo.fin && (
                    <FormularioDeReclamo
                        municipalidad={municipalidad}
                        convocatoria={convocatoria}
                        publicacionId={etapa.publicacion_id}
                        horaServidor={horaServidor}
                        plazo={etapa.plazo}
                        puedeReclamar={etapa.puede_reclamar}
                    />
                )
            )}

            {etapa.reclamos_anteriores.length > 0 && (
                <div className="grid gap-2">
                    <h3 className="text-etiqueta font-semibold">
                        Reclamos de publicaciones anteriores
                    </h3>
                    {etapa.reclamos_anteriores.map((reclamo) => (
                        <DetalleDelReclamo key={reclamo.id} reclamo={reclamo} />
                    ))}
                </div>
            )}
        </section>
    );
}

/**
 * Tu reclamo: número, texto, estado y la respuesta del comité. El texto es plano: React lo
 * escapa y nunca se interpreta como HTML.
 */
function DetalleDelReclamo({ reclamo }: { reclamo: ReclamoDelPostulante }) {
    return (
        <article
            aria-label={reclamo.numero}
            className="grid gap-1 rounded-lg border border-border p-4"
        >
            <h3 className="text-etiqueta font-semibold">{reclamo.numero}</h3>
            <p className="text-ayuda text-muted-foreground">
                Presentado el {formatearFechaHora(reclamo.presentado_en)}.
            </p>
            {reclamo.texto && (
                <p className="text-cuerpo break-words whitespace-pre-line">
                    {reclamo.texto}
                </p>
            )}
            <p className="text-cuerpo font-semibold">
                Estado: {reclamo.estado_etiqueta}
            </p>
            {reclamo.respuesta && (
                <p className="text-cuerpo break-words whitespace-pre-line">
                    Respuesta: {reclamo.respuesta}
                </p>
            )}
            {reclamo.estado === 'fundado' && (
                <p className="text-ayuda text-muted-foreground">
                    Tu reclamo fue fundado: el comité corregirá la evaluación y
                    verás aquí el resultado actualizado cuando se publique de
                    nuevo.
                </p>
            )}
        </article>
    );
}
