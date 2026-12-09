import { Head, Link, setLayoutProps, usePage } from '@inertiajs/react';
import EstadoDeLaConvocatoria from '@/components/convocatorias/estado-convocatoria';
import { Button } from '@/components/ui/button';
import { finDePlazoCorto } from '@/lib/fecha';
import { index } from '@/routes/seleccion';
import { index as evaluacion } from '@/routes/seleccion/evaluacion';
import { index as postulaciones } from '@/routes/seleccion/postulaciones';
import type { ConvocatoriaDeSeleccion } from '@/types/seleccion';

function textoDelConteo(enviadas: number): string {
    return enviadas === 1
        ? '1 postulación enviada'
        : `${enviadas} postulaciones enviadas`;
}

/**
 * Inicio de selección (FR-029, FR-030): las convocatorias que esta cuenta puede consultar. El
 * servidor decide qué conteo viaja; sin él no se ofrece el enlace, que respondería 403.
 */
export default function Seleccion({
    convocatorias,
}: {
    convocatorias: ConvocatoriaDeSeleccion[];
}) {
    const slug = usePage().props.municipalidadSlug ?? '';

    setLayoutProps({
        breadcrumbs: [{ title: 'Selección', href: index(slug) }],
    });

    return (
        <>
            <Head title="Selección" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-titulo-pagina font-bold">Selección</h1>
                    <p className="text-cuerpo text-muted-foreground">
                        Postulaciones de cada convocatoria. Los expedientes se
                        consultan en solo lectura desde el cierre.
                    </p>
                </header>

                {convocatorias.length === 0 ? (
                    <p className="rounded-xl border border-border bg-card p-5 text-muted-foreground">
                        No hay convocatorias para mostrar.
                    </p>
                ) : (
                    <ul className="grid gap-4">
                        {convocatorias.map((convocatoria) => (
                            <li
                                key={convocatoria.id}
                                className="grid min-w-0 justify-items-start gap-3 rounded-xl border border-border bg-card p-5"
                            >
                                <h2 className="font-mono text-titulo-tarjeta font-semibold break-words">
                                    {convocatoria.codigo}
                                </h2>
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
                                {convocatoria.postulaciones_enviadas ===
                                null ? (
                                    <p className="text-ayuda">
                                        Los expedientes se muestran desde el
                                        cierre.
                                    </p>
                                ) : (
                                    <>
                                        <p className="font-semibold">
                                            {textoDelConteo(
                                                convocatoria.postulaciones_enviadas,
                                            )}
                                        </p>
                                        <Button variant="outline" asChild>
                                            <Link
                                                href={postulaciones({
                                                    municipalidad: slug,
                                                    convocatoria:
                                                        convocatoria.id,
                                                })}
                                            >
                                                Ver postulaciones
                                                <span className="sr-only">
                                                    {' '}
                                                    de {convocatoria.codigo}
                                                </span>
                                            </Link>
                                        </Button>
                                        <Button variant="outline" asChild>
                                            <Link
                                                href={evaluacion({
                                                    municipalidad: slug,
                                                    convocatoria:
                                                        convocatoria.id,
                                                })}
                                            >
                                                Evaluación
                                                <span className="sr-only">
                                                    {' '}
                                                    de {convocatoria.codigo}
                                                </span>
                                            </Link>
                                        </Button>
                                    </>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}
