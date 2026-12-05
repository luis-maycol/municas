import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { tamanoLegible } from '@/lib/tamano-de-archivo';
import type { ExpedienteEnviado, SustentoEnviado } from '@/types/postulacion';

export const CLASE_TARJETA =
    'grid gap-4 rounded-xl border border-border bg-card p-5';

type UrlDelSustento = (sustento: number) => string;

function Sustento({
    sustento,
    url,
}: {
    sustento: SustentoEnviado;
    url: UrlDelSustento;
}) {
    return (
        <li className="flex flex-wrap items-start justify-between gap-3 rounded-lg border border-border p-3">
            <div className="min-w-0">
                <p className="font-semibold break-words">{sustento.nombre}</p>
                <p className="text-ayuda text-muted-foreground">
                    {tamanoLegible(sustento.tamano)}
                    {sustento.paginas !== null &&
                        ` · ${sustento.paginas === 1 ? '1 página' : `${sustento.paginas} páginas`}`}
                </p>
                {sustento.motivo && (
                    <p className="text-ayuda text-destructive">
                        {sustento.motivo}
                    </p>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-2">
                {sustento.estado_etiqueta && (
                    <Badge
                        variant={
                            sustento.estado === 'rechazado'
                                ? 'destructive'
                                : sustento.estado === 'verificado'
                                  ? 'secondary'
                                  : 'outline'
                        }
                        className="h-6 rounded-full px-2.5"
                    >
                        {sustento.estado_etiqueta}
                    </Badge>
                )}
                {sustento.disponible && (
                    <Button variant="outline" size="sm" asChild>
                        <a
                            href={url(sustento.id)}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Ver
                            <span className="sr-only">
                                {' '}
                                {sustento.nombre} (se abre en otra pestaña)
                            </span>
                        </a>
                    </Button>
                )}
            </div>
        </li>
    );
}

export function ListaDeSustentosEnviados({
    sustentos,
    url,
}: {
    sustentos: SustentoEnviado[];
    url: UrlDelSustento;
}) {
    return sustentos.length > 0 ? (
        <ul className="grid gap-2">
            {sustentos.map((sustento) => (
                <Sustento key={sustento.id} sustento={sustento} url={url} />
            ))}
        </ul>
    ) : (
        <p className="text-ayuda text-muted-foreground">
            Sin sustentos adjuntos.
        </p>
    );
}

/**
 * Ficha por requisito de una versión enviada, en solo lectura; la comparten el postulante y
 * selección. Las declaraciones se muestran como texto plano y `url` da la dirección de cada
 * sustento según quién mira.
 */
export default function RequisitosEnviados({
    requisitos,
    url,
}: {
    requisitos: ExpedienteEnviado['requisitos'];
    url: UrlDelSustento;
}) {
    return (
        <ul className="grid gap-4">
            {requisitos.map((requisito) => {
                const entradas = [
                    ...requisito.formaciones,
                    ...requisito.experiencias,
                ];

                return (
                    <li key={requisito.id} className={CLASE_TARJETA}>
                        <div className="grid gap-1">
                            <p className="text-ayuda text-muted-foreground">
                                {requisito.grupo_etiqueta}
                            </p>
                            <h4 className="font-semibold break-words">
                                {requisito.texto}
                            </h4>
                        </div>
                        <p className="break-words whitespace-pre-line">
                            {requisito.declaracion}
                        </p>
                        {entradas.length > 0 && (
                            <ul className="grid list-disc gap-1 pl-5 text-ayuda">
                                {entradas.map((entrada, posicion) => (
                                    <li key={posicion}>{entrada}</li>
                                ))}
                            </ul>
                        )}
                        <ListaDeSustentosEnviados
                            sustentos={requisito.sustentos}
                            url={url}
                        />
                    </li>
                );
            })}
        </ul>
    );
}
