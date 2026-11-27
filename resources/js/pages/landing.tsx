import '@fontsource/instrument-serif/400-italic.css';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, CalendarDays, Landmark } from 'lucide-react';
import BarraLanding from '@/components/landing/barra-landing';
import type { InicioDeCuenta } from '@/components/landing/barra-landing';
import ComoFunciona from '@/components/landing/como-funciona';
import FranjaNormas from '@/components/landing/franja-normas';
import LlamadaFinal from '@/components/landing/llamada-final';
import PieLanding from '@/components/landing/pie-landing';
import PreguntasFrecuentes from '@/components/landing/preguntas-frecuentes';
import SeccionPlanes from '@/components/landing/seccion-planes';
import Titular, { Acento } from '@/components/landing/titular';
import VistasDeEjemplo from '@/components/landing/vistas-de-ejemplo';
import portal from '@/routes/portal';
import type { PlanPublico } from '@/types';

type Props = {
    planes: PlanPublico[];
    precios_referenciales: boolean;
    correo_contacto: string | null;
    conservacion_meses: number;
    politica_version: string;
    marca: string;
    inicio: InicioDeCuenta;
};

/**
 * Landing comercial (`/`, FR-011 a FR-016): lienzo y contenedor de radio 28 px con la barra
 * flotante, titular, franja de normas, producto, cómo funciona, planes, preguntas, llamada
 * final con el formulario de demo (#demo, solo si hay correo de contacto) y pie, en ese orden. Sin fotos ni video; un
 * solo `h1`.
 */
export default function Landing({
    planes,
    precios_referenciales,
    correo_contacto,
    conservacion_meses,
    politica_version,
    marca,
    inicio,
}: Props) {
    // Sin correo de contacto (para pedir que se borren los datos, FR-022b) no se ofrece la demo.
    const conDemo = correo_contacto !== null;

    return (
        <>
            <Head title="Convocatorias CAS para municipalidades" />

            <div className="min-h-svh bg-landing-lienzo p-0 sm:p-4">
                <div className="overflow-clip bg-landing-contenedor text-foreground sm:rounded-[28px]">
                    <BarraLanding inicio={inicio} conDemo={conDemo} />

                    <main>
                        <section className="mx-auto flex max-w-[960px] flex-col items-center gap-6 px-4 pt-14 pb-6 text-center sm:px-6 sm:pt-20">
                            <p className="inline-flex items-center gap-2 rounded-full border border-border bg-card px-3 py-1.5 text-ayuda text-muted-foreground">
                                <Landmark
                                    aria-hidden="true"
                                    className="size-4 shrink-0"
                                />
                                Contratación CAS para municipalidades del Perú ·
                                D. Leg. 1057
                            </p>

                            <Titular>
                                Convocatorias CAS <Acento>claras</Acento>, de la
                                publicación al <Acento>resultado</Acento>
                            </Titular>

                            <p className="max-w-[62ch] text-cuerpo text-muted-foreground sm:text-titulo-tarjeta sm:font-normal">
                                MuniCAS ayuda a las oficinas de Recursos Humanos
                                a publicar convocatorias, recibir expedientes en
                                línea y evaluar con trazabilidad. Y el ciudadano
                                postula con una sola cuenta a cualquier
                                municipalidad.
                            </p>

                            <p className="text-cuerpo text-muted-foreground">
                                ¿Buscas trabajo en una municipalidad?{' '}
                                <Link
                                    href={portal.index()}
                                    className="inline-flex items-center gap-1 rounded-sm font-semibold text-primary underline underline-offset-4 hover:decoration-2 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                >
                                    Ver convocatorias abiertas
                                    <ArrowRight
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                </Link>
                            </p>

                            {conDemo && (
                                <a
                                    href="#demo"
                                    className="inline-flex min-h-11 items-center gap-3 rounded-full border border-border bg-card py-2 pr-5 pl-2 text-left transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                >
                                    <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-secondary text-foreground">
                                        <CalendarDays
                                            aria-hidden="true"
                                            className="size-5"
                                        />
                                    </span>
                                    <span className="flex flex-col">
                                        <span className="text-etiqueta font-semibold">
                                            Agenda una demo de 20 minutos
                                        </span>
                                        <span className="text-ayuda text-muted-foreground">
                                            Para oficinas de RRHH municipales
                                        </span>
                                    </span>
                                </a>
                            )}
                        </section>

                        <FranjaNormas />

                        <VistasDeEjemplo />

                        <ComoFunciona />

                        <SeccionPlanes
                            planes={planes}
                            preciosReferenciales={precios_referenciales}
                            conDemo={conDemo}
                        />

                        <PreguntasFrecuentes
                            conservacionMeses={conservacion_meses}
                            correoContacto={correo_contacto}
                        />

                        {correo_contacto !== null && (
                            <LlamadaFinal
                                correoContacto={correo_contacto}
                                marca={marca}
                                politicaVersion={politica_version}
                                conservacionMeses={conservacion_meses}
                            />
                        )}
                    </main>

                    <PieLanding correoContacto={correo_contacto} />
                </div>
            </div>
        </>
    );
}
