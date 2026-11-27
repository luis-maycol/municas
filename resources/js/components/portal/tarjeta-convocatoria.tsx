import { Link } from '@inertiajs/react';
import LogoMunicipalidad from '@/components/logo-municipalidad';
import AvisoMunicipalidad from '@/components/portal/aviso-municipalidad';
import InsigniaEstado from '@/components/portal/insignia-estado';
import { finDePlazo, formatearFechaHoraLarga } from '@/lib/fecha';
import { show } from '@/routes/portal/convocatorias';
import type { TarjetaDeConvocatoria } from '@/types/portal';

/**
 * Fecha que importa según el estado: el inicio mientras está publicada y el cierre en lo demás
 * (FR-029), en hora de Lima.
 */
export function fechaClave(convocatoria: TarjetaDeConvocatoria): {
    etiqueta: string;
    texto: string;
} | null {
    if (
        convocatoria.estado_efectivo === 'publicada' &&
        convocatoria.postulacion_inicio_en
    ) {
        return {
            etiqueta: 'Postulación desde',
            texto: formatearFechaHoraLarga(convocatoria.postulacion_inicio_en),
        };
    }

    if (convocatoria.postulacion_cierre_en) {
        return {
            etiqueta: 'Cierre',
            texto: finDePlazo(convocatoria.postulacion_cierre_en),
        };
    }

    return null;
}

function enlaceDe(convocatoria: TarjetaDeConvocatoria) {
    return show({
        municipalidad: convocatoria.municipalidad.slug,
        convocatoria: convocatoria.id,
    });
}

function Municipalidad({
    convocatoria,
}: {
    convocatoria: TarjetaDeConvocatoria;
}) {
    return (
        <div className="flex min-w-0 items-center gap-3">
            <LogoMunicipalidad
                razonSocial={convocatoria.municipalidad.razon_social}
                src={convocatoria.municipalidad.logo_url}
                loading="lazy"
                width={40}
                height={40}
            />
            <div className="min-w-0">
                <p className="text-etiqueta font-semibold">
                    {convocatoria.municipalidad.razon_social}
                </p>
                <p className="text-ayuda text-muted-foreground">
                    {convocatoria.provincia
                        ? `Provincia de ${convocatoria.provincia.nombre}`
                        : 'Provincia no registrada'}
                </p>
            </div>
        </div>
    );
}

/**
 * Convocatoria del catálogo en celular y tableta: tarjeta apilada con código, municipalidad,
 * cargos, estado y la fecha clave (FR-029, R-80).
 */
export default function TarjetaConvocatoria({
    convocatoria,
}: {
    convocatoria: TarjetaDeConvocatoria;
}) {
    const fecha = fechaClave(convocatoria);

    return (
        <article className="flex flex-col gap-4 rounded-xl border border-border bg-card p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <Municipalidad convocatoria={convocatoria} />
                <InsigniaEstado
                    estado={convocatoria.estado_efectivo}
                    etiqueta={convocatoria.estado_etiqueta}
                />
            </div>

            <div className="grid gap-1">
                <h2 className="text-titulo-tarjeta font-semibold">
                    <Link
                        href={enlaceDe(convocatoria)}
                        className="rounded-sm underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                    >
                        {convocatoria.codigo}
                    </Link>
                </h2>
                <p className="text-cuerpo text-foreground">
                    {convocatoria.cargos.join(' · ')}
                </p>
            </div>

            {fecha && (
                <p className="text-ayuda text-muted-foreground">
                    <span className="font-semibold text-foreground">
                        {fecha.etiqueta}:
                    </span>{' '}
                    {fecha.texto}
                </p>
            )}

            <AvisoMunicipalidad
                municipalidad={convocatoria.municipalidad}
                compacto
            />
        </article>
    );
}

/**
 * El mismo catálogo como tabla desde 1024 px (R-80): encabezado `#FAFBFC` del sistema y
 * desplazamiento horizontal propio.
 */
export function TablaDeConvocatorias({
    convocatorias,
}: {
    convocatorias: TarjetaDeConvocatoria[];
}) {
    return (
        <div className="overflow-x-auto rounded-xl border border-border bg-card">
            <table className="w-full text-left text-celda">
                <caption className="sr-only">
                    Convocatorias del portal, con su municipalidad, cargos,
                    estado y fecha clave
                </caption>
                <thead className="bg-muted/60 text-ayuda text-muted-foreground">
                    <tr>
                        <th scope="col" className="px-4 py-3 font-semibold">
                            Convocatoria
                        </th>
                        <th scope="col" className="px-4 py-3 font-semibold">
                            Municipalidad
                        </th>
                        <th scope="col" className="px-4 py-3 font-semibold">
                            Estado
                        </th>
                        <th scope="col" className="px-4 py-3 font-semibold">
                            Fecha clave
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-y divide-border">
                    {convocatorias.map((convocatoria) => {
                        const fecha = fechaClave(convocatoria);

                        return (
                            <tr key={convocatoria.id} className="align-top">
                                <td className="px-4 py-3.5">
                                    <Link
                                        href={enlaceDe(convocatoria)}
                                        className="rounded-sm font-semibold underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                    >
                                        {convocatoria.codigo}
                                    </Link>
                                    <p className="mt-1 text-ayuda text-muted-foreground">
                                        {convocatoria.cargos.join(' · ')}
                                    </p>
                                </td>
                                <td className="px-4 py-3.5">
                                    <Municipalidad
                                        convocatoria={convocatoria}
                                    />
                                    <div className="mt-1">
                                        <AvisoMunicipalidad
                                            municipalidad={
                                                convocatoria.municipalidad
                                            }
                                            compacto
                                        />
                                    </div>
                                </td>
                                <td className="px-4 py-3.5">
                                    <InsigniaEstado
                                        estado={convocatoria.estado_efectivo}
                                        etiqueta={convocatoria.estado_etiqueta}
                                    />
                                </td>
                                <td className="px-4 py-3.5">
                                    {fecha ? (
                                        <>
                                            <span className="block text-ayuda text-muted-foreground">
                                                {fecha.etiqueta}
                                            </span>
                                            {fecha.texto}
                                        </>
                                    ) : (
                                        '—'
                                    )}
                                </td>
                            </tr>
                        );
                    })}
                </tbody>
            </table>
        </div>
    );
}
