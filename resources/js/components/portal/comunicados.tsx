import { FileDown } from 'lucide-react';
import { formatearFechaHoraLarga } from '@/lib/fecha';
import type { AdjuntoPublico, ComunicadoPublico } from '@/types/portal';

/**
 * «PDF · 2,3 MB» a partir del tamaño en bytes.
 */
export function tamanoDelPdf(bytes: number | null): string {
    if (bytes === null) {
        return 'PDF';
    }

    if (bytes < 1024 * 1024) {
        return `PDF · ${Math.max(1, Math.round(bytes / 1024))} KB`;
    }

    return `PDF · ${(bytes / (1024 * 1024)).toFixed(1).replace('.', ',')} MB`;
}

/**
 * Enlace de descarga de un documento público (FR-016). Es un enlace normal, no una visita de
 * Inertia: el servidor responde con una redirección a la URL temporal del archivo.
 */
export function EnlaceDeDescarga({
    documento,
    texto,
}: {
    documento: AdjuntoPublico;
    texto?: string;
}) {
    return (
        <a
            href={documento.url}
            className="inline-flex min-h-11 items-center gap-2 rounded-lg text-etiqueta font-semibold text-primary underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
        >
            <FileDown aria-hidden="true" className="size-5 shrink-0" />
            <span>
                {texto ?? documento.nombre}{' '}
                <span className="font-normal text-muted-foreground">
                    ({tamanoDelPdf(documento.tamano_bytes)})
                </span>
            </span>
        </a>
    );
}

/**
 * Comunicados y fe de erratas en orden cronológico, con su tipo y fecha y hora de Lima
 * (FR-025, FR-026). El texto se muestra como texto plano (FR-037).
 */
export default function Comunicados({
    comunicados,
}: {
    comunicados: ComunicadoPublico[];
}) {
    if (comunicados.length === 0) {
        return (
            <p className="text-cuerpo text-muted-foreground">
                Todavía no hay comunicados para esta convocatoria.
            </p>
        );
    }

    return (
        <ol className="grid gap-4">
            {comunicados.map((comunicado) => (
                <li
                    key={comunicado.id}
                    className="grid gap-2 rounded-xl border border-border bg-card p-5"
                >
                    <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-ayuda text-muted-foreground">
                        <span className="inline-flex h-6 items-center rounded-full bg-muted px-2.5 font-semibold text-foreground">
                            {comunicado.tipo_etiqueta}
                        </span>
                        <time dateTime={comunicado.publicado_en}>
                            {formatearFechaHoraLarga(comunicado.publicado_en)}
                        </time>
                    </p>
                    <h3 className="text-titulo-tarjeta font-semibold">
                        {comunicado.titulo}
                    </h3>
                    <p className="text-cuerpo whitespace-pre-line">
                        {comunicado.texto}
                    </p>
                    {comunicado.documento && (
                        <EnlaceDeDescarga documento={comunicado.documento} />
                    )}
                </li>
            ))}
        </ol>
    );
}
