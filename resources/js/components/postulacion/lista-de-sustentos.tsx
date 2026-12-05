import { router } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { tamanoLegible } from '@/lib/tamano-de-archivo';
import { destroy, show } from '@/routes/postulacion/sustentos';
import type {
    RutaDeLaConvocatoria,
    SustentoDelBorrador,
} from '@/types/postulacion';

/**
 * Sustentos de un requisito o de una bonificación con su estado y el motivo de un rechazo (FR-015). «Ver» abre el PDF
 * en otra pestaña con una URL temporal; «Quitar» lo saca del borrador. La lista se anuncia al
 * cambiar (`aria-live`).
 */
export default function ListaDeSustentos({
    ruta,
    sustentos,
    editable,
    vacio = 'Aún no adjuntaste sustentos para este requisito.',
}: {
    ruta: RutaDeLaConvocatoria;
    sustentos: SustentoDelBorrador[];
    editable: boolean;
    vacio?: string;
}) {
    if (sustentos.length === 0) {
        return (
            <p className="text-ayuda text-muted-foreground" aria-live="polite">
                {vacio}
            </p>
        );
    }

    return (
        <ul className="grid gap-2" aria-live="polite">
            {sustentos.map((sustento) => {
                const enProceso =
                    sustento.estado === 'pendiente' ||
                    sustento.estado === 'subido';

                return (
                    <li
                        key={sustento.id}
                        className="flex flex-wrap items-start justify-between gap-3 rounded-lg border border-border bg-card p-3"
                    >
                        <div className="flex min-w-0 items-start gap-3">
                            <FileText
                                aria-hidden="true"
                                className="mt-0.5 size-5 shrink-0 text-muted-foreground"
                            />
                            <div className="min-w-0">
                                <p className="font-semibold break-words">
                                    {sustento.nombre}
                                </p>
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
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Badge
                                variant={
                                    sustento.estado === 'verificado'
                                        ? 'secondary'
                                        : sustento.estado === 'rechazado'
                                          ? 'destructive'
                                          : 'outline'
                                }
                                className="h-6 rounded-full px-2.5"
                            >
                                {enProceso && <Spinner aria-hidden="true" />}
                                {sustento.estado_etiqueta}
                            </Badge>
                            {sustento.estado !== 'rechazado' &&
                                sustento.estado !== 'pendiente' && (
                                    <Button variant="outline" size="sm" asChild>
                                        <a
                                            href={show.url([
                                                ...ruta,
                                                sustento.id,
                                            ])}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            Ver
                                            <span className="sr-only">
                                                {' '}
                                                {sustento.nombre} (se abre en
                                                otra pestaña)
                                            </span>
                                        </a>
                                    </Button>
                                )}
                            {editable && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() =>
                                        router.delete(
                                            destroy.url([...ruta, sustento.id]),
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Quitar
                                    <span className="sr-only">
                                        {' '}
                                        {sustento.nombre}
                                    </span>
                                </Button>
                            )}
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}
