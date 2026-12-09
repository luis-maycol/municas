import { Head, Link } from '@inertiajs/react';
import { Check, Copy, Share2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import LogoMunicipalidad from '@/components/logo-municipalidad';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { formatearFechaLarga } from '@/lib/fecha';
import { formatearPuntaje } from '@/lib/puntajes-de-entrevista';
import { descripcionDelPlazo } from '@/lib/plazo-de-reclamos';
import { cn } from '@/lib/utils';
import portal from '@/routes/portal';
import type {
    EtapaPublicada,
    PropsDeResultadosPublicos,
    ResultadoPublico,
} from '@/types/portal';

const ETIQUETAS_DE_BONIFICACION: Record<string, string> = {
    discapacidad: 'Persona con discapacidad',
    ffaa: 'Licenciado de las Fuerzas Armadas',
};

/** Un puntaje público en centésimas, o «—» si la postulación no lo tiene. */
function puntajePublico(valor: unknown): string {
    return typeof valor === 'number' ? formatearPuntaje(valor) : '—';
}

/** Las bonificaciones aplicadas de un resultado final, con sus puntos. */
function bonificacionesPublicas(fila: ResultadoPublico): string {
    const aplicadas = Object.entries(
        (fila.publico.bonificaciones ?? {}) as Record<string, number>,
    );

    return aplicadas.length === 0
        ? '—'
        : aplicadas
              .map(
                  ([tipo, puntos]) =>
                      `${ETIQUETAS_DE_BONIFICACION[tipo] ?? tipo} +${formatearPuntaje(puntos)}`,
              )
              .join('; ');
}

/**
 * Resultados publicados de una convocatoria, sin sesión (FR-025, FR-026, FR-028). Muestra apellidos
 * y nombres, DNI parcial y el resultado de cada postulación, por puesto y de a 50. La meta
 * `robots` va con `<Head>` y también en el HTML inicial del servidor: nada de esto se indexa. El
 * enlace para compartir es la URL absoluta de esta misma ruta, con Web Share en el celular.
 */
export default function PortalResultados({
    municipalidad,
    convocatoria,
    etapas,
    etapa_actual: etapaActual,
    puestos,
    puesto_actual: puestoActual,
    resultados,
    pesos,
}: PropsDeResultadosPublicos) {
    const etapa = etapas.find((candidata) => candidata.etapa === etapaActual);
    const esFinal = etapaActual === 'finales';
    const puesto = puestos.find((candidato) => candidato.id === puestoActual);
    const argumentos = {
        municipalidad: municipalidad.slug,
        convocatoria: convocatoria.id,
    };
    const ruta = (consulta: Record<string, string | number>) =>
        portal.resultados.show(argumentos, { query: consulta });

    return (
        <>
            <Head title={`Resultados · ${convocatoria.codigo}`}>
                <meta
                    head-key="robots"
                    name="robots"
                    content="noindex, nofollow"
                />
            </Head>

            <header className="mb-6 grid gap-4">
                <div className="flex items-center gap-4">
                    <LogoMunicipalidad
                        razonSocial={municipalidad.razon_social}
                        src={municipalidad.logo_url}
                        width={56}
                        height={56}
                        className="size-14"
                    />
                    <div className="min-w-0">
                        <p className="text-etiqueta font-semibold break-words">
                            <Link
                                href={portal.municipalidad(municipalidad.slug)}
                                className="rounded-sm underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                            >
                                {municipalidad.razon_social}
                            </Link>
                        </p>
                        <h1 className="text-titulo-pagina font-bold tracking-tight">
                            Resultados
                        </h1>
                        <p className="font-mono text-cuerpo font-semibold break-words">
                            {convocatoria.codigo}
                        </p>
                    </div>
                </div>
                <CompartirEnlace argumentos={argumentos} />
            </header>

            {etapas.length > 1 && (
                <nav aria-label="Etapas publicadas" className="mb-4">
                    <ul className="flex flex-wrap gap-2">
                        {etapas.map((candidata) => (
                            <li key={candidata.etapa}>
                                <EnlaceDeFiltro
                                    href={ruta({ etapa: candidata.etapa })}
                                    activo={candidata.etapa === etapaActual}
                                >
                                    {candidata.etiqueta}
                                </EnlaceDeFiltro>
                            </li>
                        ))}
                    </ul>
                </nav>
            )}

            {etapa && <Publicacion etapa={etapa} />}

            {esFinal && pesos && (
                <p className="mt-3 text-ayuda text-muted-foreground">
                    Pesos del puntaje: evaluación curricular {pesos.curricular}{' '}
                    %, entrevista personal {pesos.entrevista} %.
                </p>
            )}

            {puestos.length > 1 && (
                <nav aria-label="Puestos" className="mt-6">
                    <ul className="flex flex-wrap gap-2">
                        {puestos.map((candidato) => (
                            <li key={candidato.id}>
                                <EnlaceDeFiltro
                                    href={ruta({
                                        etapa: etapaActual,
                                        puesto: candidato.id,
                                    })}
                                    activo={candidato.id === puestoActual}
                                >
                                    {candidato.cargo}
                                </EnlaceDeFiltro>
                            </li>
                        ))}
                    </ul>
                </nav>
            )}

            {puesto && resultados ? (
                <section
                    aria-labelledby="puesto-resultados"
                    className="mt-6 grid gap-4"
                >
                    <h2
                        id="puesto-resultados"
                        className="text-titulo-tarjeta font-semibold break-words"
                    >
                        {puesto.cargo}
                    </h2>
                    <p className="text-ayuda text-muted-foreground">
                        {puesto.plazas === 1
                            ? '1 plaza'
                            : `${puesto.plazas} plazas`}{' '}
                        · {resultados.total}{' '}
                        {resultados.total === 1
                            ? 'postulación'
                            : 'postulaciones'}
                    </p>
                    {puesto.desierto && (
                        <p role="status" className="font-semibold">
                            Puesto desierto: ninguna postulación resultó
                            ganadora.
                        </p>
                    )}

                    <div className="overflow-x-auto rounded-xl border border-border bg-card">
                        <table className="w-full text-left text-cuerpo">
                            <caption className="sr-only">
                                Resultados de {puesto.cargo}, página{' '}
                                {resultados.pagina} de{' '}
                                {resultados.ultima_pagina}
                            </caption>
                            <thead className="bg-muted text-etiqueta">
                                <tr>
                                    {esFinal && (
                                        <th scope="col" className="p-3">
                                            Orden
                                        </th>
                                    )}
                                    <th scope="col" className="p-3">
                                        Apellidos y nombres
                                    </th>
                                    <th scope="col" className="p-3">
                                        DNI
                                    </th>
                                    <th scope="col" className="p-3">
                                        Resultado
                                    </th>
                                    {esFinal && (
                                        <>
                                            <th scope="col" className="p-3">
                                                Curricular
                                                {pesos
                                                    ? ` (${pesos.curricular} %)`
                                                    : ''}
                                            </th>
                                            <th scope="col" className="p-3">
                                                Entrevista
                                                {pesos
                                                    ? ` (${pesos.entrevista} %)`
                                                    : ''}
                                            </th>
                                            <th scope="col" className="p-3">
                                                Puntaje total
                                            </th>
                                            <th scope="col" className="p-3">
                                                Bonificaciones
                                            </th>
                                            <th scope="col" className="p-3">
                                                Puntaje final
                                            </th>
                                        </>
                                    )}
                                </tr>
                            </thead>
                            <tbody>
                                {resultados.data.map((fila) => (
                                    <tr
                                        key={fila.codigo}
                                        className="border-t border-border align-top"
                                    >
                                        {esFinal && (
                                            <td className="p-3 font-semibold">
                                                {fila.orden_merito ?? '—'}
                                            </td>
                                        )}
                                        <td className="p-3 break-words">
                                            {fila.nombres}
                                            <span className="block font-mono text-ayuda text-muted-foreground">
                                                {fila.codigo}
                                            </span>
                                        </td>
                                        <td className="p-3 font-mono whitespace-nowrap">
                                            {fila.dni_parcial}
                                        </td>
                                        <td className="p-3 font-semibold whitespace-nowrap">
                                            {fila.resultado_etiqueta}
                                        </td>
                                        {esFinal && (
                                            <>
                                                <td className="p-3 whitespace-nowrap">
                                                    {puntajePublico(
                                                        fila.publico.curricular,
                                                    )}
                                                </td>
                                                <td className="p-3 whitespace-nowrap">
                                                    {puntajePublico(
                                                        fila.publico.entrevista,
                                                    )}
                                                </td>
                                                <td className="p-3 whitespace-nowrap">
                                                    {puntajePublico(
                                                        fila.publico.total,
                                                    )}
                                                </td>
                                                <td className="p-3">
                                                    {bonificacionesPublicas(
                                                        fila,
                                                    )}
                                                </td>
                                                <td className="p-3 font-semibold whitespace-nowrap">
                                                    {puntajePublico(
                                                        fila.publico.final,
                                                    )}
                                                </td>
                                            </>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {resultados.ultima_pagina > 1 && (
                        <nav
                            aria-label="Paginación de los resultados"
                            className="flex items-center justify-between gap-3"
                        >
                            {resultados.pagina > 1 ? (
                                <Button asChild variant="outline">
                                    <Link
                                        href={ruta({
                                            etapa: etapaActual,
                                            puesto: puesto.id,
                                            page: resultados.pagina - 1,
                                        })}
                                    >
                                        Anterior
                                    </Link>
                                </Button>
                            ) : (
                                <span />
                            )}
                            <p className="text-ayuda">
                                Página {resultados.pagina} de{' '}
                                {resultados.ultima_pagina}
                            </p>
                            {resultados.pagina < resultados.ultima_pagina ? (
                                <Button asChild variant="outline">
                                    <Link
                                        href={ruta({
                                            etapa: etapaActual,
                                            puesto: puesto.id,
                                            page: resultados.pagina + 1,
                                        })}
                                    >
                                        Siguiente
                                    </Link>
                                </Button>
                            ) : (
                                <span />
                            )}
                        </nav>
                    )}
                </section>
            ) : (
                <p className="mt-6 rounded-xl border border-border bg-card p-5 text-muted-foreground">
                    Todavía no hay resultados publicados para mostrar.
                </p>
            )}
        </>
    );
}

function Publicacion({ etapa }: { etapa: EtapaPublicada }) {
    const { inicio, fin } = etapa.plazo_reclamos;

    return (
        <section
            aria-labelledby="etapa-publicada"
            className="grid gap-1 rounded-xl border border-border bg-card p-4"
        >
            <h2 id="etapa-publicada" className="text-etiqueta font-semibold">
                {etapa.etiqueta}
            </h2>
            <p className="text-cuerpo">
                Publicado el {formatearFechaLarga(etapa.publicada_en)}.
            </p>
            {etapa.actualizada_en && (
                <p className="text-cuerpo font-semibold">
                    Actualizado el {formatearFechaLarga(etapa.actualizada_en)}.
                </p>
            )}
            {inicio && fin && (
                <p className="text-ayuda text-muted-foreground">
                    Plazo de reclamos (hora de Lima):{' '}
                    {descripcionDelPlazo(inicio, fin)}.
                </p>
            )}
        </section>
    );
}

function EnlaceDeFiltro({
    href,
    activo,
    children,
}: {
    href: ReturnType<typeof portal.resultados.show>;
    activo: boolean;
    children: string;
}) {
    return (
        <Link
            href={href}
            aria-current={activo ? 'page' : undefined}
            className={cn(
                'inline-flex min-h-11 items-center rounded-lg border px-3 text-etiqueta font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none',
                activo
                    ? 'border-transparent bg-primary text-primary-foreground'
                    : 'border-input bg-background hover:bg-muted',
            )}
        >
            {children}
        </Link>
    );
}

/** «Copiar enlace» en el escritorio y, si el navegador lo ofrece, Web Share en el celular. */
function CompartirEnlace({
    argumentos,
}: {
    argumentos: { municipalidad: string; convocatoria: number };
}) {
    const [, copiar] = useClipboard();
    const [copiado, setCopiado] = useState(false);
    const [puedeCompartir, setPuedeCompartir] = useState(false);
    const enlace = () =>
        new URL(
            portal.resultados.show.url(argumentos),
            window.location.origin,
        ).toString();

    useEffect(() => {
        setPuedeCompartir(typeof navigator.share === 'function');
    }, []);

    async function alCopiar() {
        setCopiado(await copiar(enlace()));
    }

    return (
        <div className="flex flex-wrap items-center gap-2">
            <Button type="button" variant="outline" onClick={alCopiar}>
                {copiado ? (
                    <Check aria-hidden="true" />
                ) : (
                    <Copy aria-hidden="true" />
                )}
                Copiar enlace
            </Button>
            {puedeCompartir && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => navigator.share({ url: enlace() })}
                >
                    <Share2 aria-hidden="true" />
                    Compartir
                </Button>
            )}
            <span role="status" className="text-ayuda text-muted-foreground">
                {copiado ? 'Enlace copiado.' : ''}
            </span>
        </div>
    );
}
