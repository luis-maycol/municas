import { Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import EstadoDeLaConvocatoria from '@/components/convocatorias/estado-convocatoria';
import AvancePorEtapa from '@/components/evaluacion/avance-por-etapa';
import {
    Concluir,
    DeclararDesierta,
} from '@/components/evaluacion/conclusion-de-la-convocatoria';
import EtapaDeResultados from '@/components/evaluacion/etapa-de-resultados';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { finDePlazoCorto, formatearFechaHora } from '@/lib/fecha';
import { index as seleccion } from '@/routes/seleccion';
import { index as curricular } from '@/routes/seleccion/curricular';
import { index as entrevista } from '@/routes/seleccion/entrevista';
import { index } from '@/routes/seleccion/evaluacion';
import { index as finales } from '@/routes/seleccion/finales';
import type { PropsDelPanelDeEvaluacion as Props } from '@/types/evaluacion';

function TarjetaDeEtapa({
    etapa,
    argumentos,
    esRrhh,
    actaMaxBytes,
}: {
    etapa: Props['etapas'][number];
    argumentos: { municipalidad: string; convocatoria: number };
    esRrhh: boolean;
    actaMaxBytes: number;
}) {
    return (
        <section
            aria-labelledby={`etapa-${etapa.etapa}`}
            className="grid gap-4 rounded-xl border border-border bg-card p-5"
        >
            <h2
                id={`etapa-${etapa.etapa}`}
                className="text-titulo-tarjeta font-semibold"
            >
                {etapa.etiqueta}
            </h2>

            {etapa.ventana.inicio && etapa.ventana.fin && (
                <p className="text-ayuda text-muted-foreground">
                    Ventana (hora de Lima):{' '}
                    {formatearFechaHora(etapa.ventana.inicio)} a{' '}
                    {finDePlazoCorto(etapa.ventana.fin)}
                </p>
            )}

            {etapa.ventana.abierta ? (
                <p className="font-semibold">La ventana está abierta.</p>
            ) : (
                <Alert variant="warning" role="note">
                    <AlertDescription>{etapa.ventana.motivo}</AlertDescription>
                </Alert>
            )}

            <AvancePorEtapa titulo={etapa.etiqueta} avance={etapa.avance} />

            <Button asChild className="w-fit">
                {etapa.etapa === 'finales' ? (
                    <Link href={finales(argumentos)}>
                        {etapa.puede.evaluar
                            ? 'Ver resultados y desempatar'
                            : 'Ver resultados finales'}
                    </Link>
                ) : (
                    <Link href={curricular(argumentos)}>
                        {etapa.puede.evaluar
                            ? 'Evaluar postulaciones'
                            : 'Ver postulaciones'}
                    </Link>
                )}
            </Button>

            <EtapaDeResultados
                etapa={etapa}
                argumentos={argumentos}
                maximoBytes={actaMaxBytes}
                esRrhh={esRrhh}
            />
        </section>
    );
}

/**
 * Panel de evaluación de una convocatoria (FR-001, FR-002): el avance de cada etapa y su ventana,
 * con la hora de Lima. El acta, el escaneo firmado y la publicación de cada etapa; y, para RRHH, la
 * conclusión de la convocatoria o su declaración de desierta (FR-035, FR-036).
 */
export default function PanelDeEvaluacion({
    convocatoria,
    puestos,
    etapas,
    es_comite,
    es_rrhh: esRrhh,
    acta_max_bytes: actaMaxBytes,
    puede_concluir: puedeConcluir,
    motivo_conclusion: motivoConclusion,
    puede_declarar_desierta: puedeDeclararDesierta,
    motivo_desierta: motivoDesierta,
}: Props) {
    const slug = usePage().props.municipalidadSlug ?? '';
    const argumentos = { municipalidad: slug, convocatoria: convocatoria.id };

    setLayoutProps({
        breadcrumbs: [
            { title: 'Selección', href: seleccion(slug) },
            { title: convocatoria.codigo, href: index(argumentos) },
        ],
    });

    return (
        <>
            <Head title={`Evaluación · ${convocatoria.codigo}`} />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="grid justify-items-start gap-2">
                    <h1 className="text-titulo-pagina font-bold">Evaluación</h1>
                    <p className="font-mono font-semibold break-words">
                        {convocatoria.codigo}
                    </p>
                    <EstadoDeLaConvocatoria
                        estado={convocatoria.estado_efectivo}
                        etiqueta={convocatoria.estado_etiqueta}
                    />
                    {convocatoria.postulacion_cierre_en && (
                        <p className="text-ayuda text-muted-foreground">
                            Cierre (hora de Lima):{' '}
                            {finDePlazoCorto(
                                convocatoria.postulacion_cierre_en,
                            )}
                        </p>
                    )}
                    <p className="text-ayuda text-muted-foreground">
                        {puestos.length === 1
                            ? '1 puesto'
                            : `${puestos.length} puestos`}{' '}
                        ·{' '}
                        {es_comite
                            ? 'Eres miembro vigente del comité.'
                            : 'Solo consulta: no eres miembro del comité.'}
                    </p>
                </header>

                {etapas
                    .filter((etapa) => etapa.etapa === 'curricular')
                    .map((etapa) => (
                        <TarjetaDeEtapa
                            key={etapa.etapa}
                            etapa={etapa}
                            argumentos={argumentos}
                            esRrhh={esRrhh}
                            actaMaxBytes={actaMaxBytes}
                        />
                    ))}

                <section
                    aria-labelledby="etapa-entrevista"
                    className="grid gap-4 rounded-xl border border-border bg-card p-5"
                >
                    <h2
                        id="etapa-entrevista"
                        className="text-titulo-tarjeta font-semibold"
                    >
                        Entrevista personal
                    </h2>
                    <p className="text-ayuda text-muted-foreground">
                        Se registra para las postulaciones aptas, después de
                        publicar los resultados curriculares y de cerrar su
                        plazo de reclamos.
                    </p>
                    <Button asChild className="w-fit">
                        <Link href={entrevista(argumentos)}>
                            {es_comite
                                ? 'Registrar entrevistas'
                                : 'Ver entrevistas'}
                        </Link>
                    </Button>
                </section>
                {etapas
                    .filter((etapa) => etapa.etapa === 'finales')
                    .map((etapa) => (
                        <TarjetaDeEtapa
                            key={etapa.etapa}
                            etapa={etapa}
                            argumentos={argumentos}
                            esRrhh={esRrhh}
                            actaMaxBytes={actaMaxBytes}
                        />
                    ))}

                {esRrhh && (
                    <section
                        aria-labelledby="conclusion"
                        className="grid gap-4 rounded-xl border border-border bg-card p-5"
                    >
                        <h2
                            id="conclusion"
                            className="text-titulo-tarjeta font-semibold"
                        >
                            Conclusión de la convocatoria
                        </h2>
                        <p className="text-ayuda text-muted-foreground">
                            Con los resultados finales publicados y su plazo de
                            reclamos vencido, la convocatoria queda finalizada,
                            o desierta si ningún puesto tiene ganador.
                        </p>
                        <Concluir
                            argumentos={argumentos}
                            version={convocatoria.version}
                            puede={puedeConcluir}
                            motivo={motivoConclusion}
                        />
                        <div className="grid gap-3 border-t border-border pt-4">
                            <h3 className="text-etiqueta font-semibold">
                                Declarar desierta
                            </h3>
                            <DeclararDesierta
                                argumentos={argumentos}
                                version={convocatoria.version}
                                puede={puedeDeclararDesierta}
                                motivo={motivoDesierta}
                            />
                        </div>
                    </section>
                )}
            </div>
        </>
    );
}
