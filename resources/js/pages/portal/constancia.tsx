import { Head, Link } from '@inertiajs/react';
import { CircleCheck, CircleX } from 'lucide-react';
import { formatearFechaHoraConSegundos } from '@/lib/fecha';
import { cn } from '@/lib/utils';
import portal from '@/routes/portal';

type EstadoDeVersion = 'vigente' | 'reemplazada' | 'retirada';

type Version = {
    numero: number;
    enviada_en: string;
    huella: string;
    estado: EstadoDeVersion;
    integridad: boolean;
};

type Props = {
    municipalidad: { slug: string; razon_social: string };
    convocatoria: { codigo: string };
    puesto: string;
    codigo: string;
    versiones: Version[];
    integridad: boolean;
};

const ESTADOS: Record<EstadoDeVersion, { etiqueta: string; tono: string }> = {
    vigente: {
        etiqueta: 'Vigente',
        tono: 'border-transparent bg-primary text-primary-foreground',
    },
    reemplazada: {
        etiqueta: 'Reemplazada',
        tono: 'border-input bg-muted text-foreground',
    },
    retirada: {
        etiqueta: 'Retirada',
        tono: 'border-transparent bg-warning-soft text-warning',
    },
};

/**
 * Verificación pública de una constancia (FR-024, FR-026, SC-008), a la que lleva su QR. Dice si
 * los datos guardados coinciden con la huella y el sello impresos, y el estado de cada versión.
 * Nunca muestra nombres, DNI ni el contenido del expediente.
 */
export default function PortalConstancia({
    municipalidad,
    convocatoria,
    puesto,
    codigo,
    versiones,
    integridad,
}: Props) {
    return (
        <>
            <Head title={`Constancia ${codigo}`} />

            <header className="mb-8 grid gap-2">
                <p className="text-etiqueta font-semibold">
                    <Link
                        href={portal.municipalidad(municipalidad.slug)}
                        className="rounded-sm underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                    >
                        {municipalidad.razon_social}
                    </Link>
                </p>
                <h1 className="text-titulo-pagina font-bold tracking-tight">
                    Verificación de constancia
                </h1>
                <p className="max-w-[72ch] text-cuerpo text-muted-foreground">
                    Aquí puedes comprobar que la constancia de una postulación
                    corresponde a lo que se registró en MuniCAS. Compara el
                    código y la huella con los de tu constancia impresa.
                </p>
            </header>

            <div className="grid max-w-3xl gap-6">
                <section
                    aria-labelledby="resultado"
                    className={cn(
                        'flex gap-3 rounded-xl border p-5',
                        integridad
                            ? 'border-transparent bg-primary-soft text-primary'
                            : 'border-transparent bg-danger-soft text-danger',
                    )}
                >
                    {integridad ? (
                        <CircleCheck
                            aria-hidden="true"
                            className="mt-0.5 size-5 shrink-0"
                        />
                    ) : (
                        <CircleX
                            aria-hidden="true"
                            className="mt-0.5 size-5 shrink-0"
                        />
                    )}
                    <div className="grid gap-1">
                        <h2
                            id="resultado"
                            className="text-titulo-tarjeta font-semibold"
                        >
                            {integridad ? 'Coincide' : 'No coincide'}
                        </h2>
                        <p className="text-cuerpo">
                            {integridad
                                ? 'Los datos guardados de cada versión coinciden con su huella y su sello.'
                                : 'Los datos guardados de alguna versión no coinciden con su huella o su sello. Comunícate con la municipalidad.'}
                        </p>
                    </div>
                </section>

                <dl className="grid gap-4 rounded-xl border border-border bg-card p-5 sm:grid-cols-3">
                    <div className="grid gap-0.5">
                        <dt className="text-ayuda text-muted-foreground">
                            Código de la postulación
                        </dt>
                        <dd className="font-mono text-cuerpo font-semibold">
                            {codigo}
                        </dd>
                    </div>
                    <div className="grid gap-0.5">
                        <dt className="text-ayuda text-muted-foreground">
                            Convocatoria
                        </dt>
                        <dd className="text-cuerpo">{convocatoria.codigo}</dd>
                    </div>
                    <div className="grid gap-0.5">
                        <dt className="text-ayuda text-muted-foreground">
                            Puesto
                        </dt>
                        <dd className="text-cuerpo">{puesto}</dd>
                    </div>
                </dl>

                <section aria-labelledby="versiones" className="grid gap-3">
                    <h2
                        id="versiones"
                        className="text-titulo-tarjeta font-semibold"
                    >
                        Versiones enviadas
                    </h2>
                    <p className="text-ayuda text-muted-foreground">
                        Fechas y horas de Lima. Solo la versión vigente es la
                        que evalúa la municipalidad.
                    </p>
                    <ul className="grid gap-3">
                        {versiones.map((version) => (
                            <li
                                key={version.numero}
                                className="grid gap-2 rounded-xl border border-border bg-card p-5"
                            >
                                <div className="flex flex-wrap items-center gap-3">
                                    <span className="text-etiqueta font-semibold">
                                        Versión {version.numero}
                                    </span>
                                    <span
                                        className={cn(
                                            'inline-flex h-6 items-center rounded-full border px-2.5 text-ayuda font-semibold',
                                            ESTADOS[version.estado].tono,
                                        )}
                                    >
                                        {ESTADOS[version.estado].etiqueta}
                                    </span>
                                    {!version.integridad && (
                                        <span className="text-ayuda font-semibold text-danger">
                                            No coincide
                                        </span>
                                    )}
                                </div>
                                <p className="text-cuerpo">
                                    Enviada el{' '}
                                    {formatearFechaHoraConSegundos(
                                        version.enviada_en,
                                    )}
                                </p>
                                <p className="text-ayuda break-all text-muted-foreground">
                                    Huella:{' '}
                                    <span className="font-mono">
                                        {version.huella}…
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
