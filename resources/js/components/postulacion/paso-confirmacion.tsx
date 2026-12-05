import { Link, usePoll } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useEffect } from 'react';
import DialogoDeAccion from '@/components/dialogo-de-accion';
import { Button } from '@/components/ui/button';
import { formatearFechaHoraConSegundos } from '@/lib/fecha';
import { show } from '@/routes/postulacion';
import { show as constancia } from '@/routes/postulacion/constancias';
import { store as retirar } from '@/routes/postulacion/retiro';
import type {
    PostulacionDelAsistente,
    RutaDeLaConvocatoria,
    VersionVigente,
} from '@/types/postulacion';

/** Cada cuánto se pregunta si la constancia ya está lista (R-88). */
const SONDEO_MS = 3000;

/**
 * Paso «Confirmación» (FR-024, FR-026): el código, el número de versión, la hora del envío en
 * hora de Lima, la huella y el sello salen de la versión, así que se ven al instante. El PDF se
 * genera en cola: mientras no esté listo, se consulta cada 3 s solo la postulación.
 */
export default function PasoConfirmacion({
    ruta,
    postulacion,
    version,
    editable,
}: {
    ruta: RutaDeLaConvocatoria;
    postulacion: PostulacionDelAsistente;
    version: VersionVigente;
    /** Hasta el cierre se puede corregir, retirar y volver a enviar. */
    editable: boolean;
}) {
    const { start, stop } = usePoll(
        SONDEO_MS,
        { only: ['postulacion'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (version.constancia_lista) {
            stop();

            return;
        }

        start();

        return stop;
    }, [version.constancia_lista, start, stop]);

    const datos = [
        { etiqueta: 'Versión', valor: String(version.numero), mono: false },
        {
            etiqueta: 'Enviada el (hora de Lima)',
            valor: formatearFechaHoraConSegundos(version.enviada_en),
            mono: false,
        },
        {
            etiqueta: 'Huella del expediente',
            valor: version.huella,
            mono: true,
        },
        {
            etiqueta: 'Sello de integridad',
            valor: version.sello ?? '',
            mono: true,
        },
    ];

    return (
        <div className="grid gap-5">
            <div className="rounded-xl border border-transparent bg-primary-soft p-5 text-primary">
                <p className="text-etiqueta font-semibold">
                    {postulacion.estado === 'retirada'
                        ? 'Retiraste tu postulación'
                        : 'Recibimos tu postulación'}
                </p>
                <p className="text-ayuda">Código de la postulación</p>
                <p className="font-mono text-titulo-pagina font-bold tracking-wide">
                    {postulacion.codigo}
                </p>
            </div>

            <dl className="grid gap-4 rounded-xl border border-border bg-card p-5">
                {datos.map(({ etiqueta, valor, mono }) => (
                    <div key={etiqueta} className="grid gap-0.5">
                        <dt className="text-ayuda text-muted-foreground">
                            {etiqueta}
                        </dt>
                        <dd
                            className={
                                mono
                                    ? 'font-mono text-ayuda break-all'
                                    : 'text-cuerpo font-semibold'
                            }
                        >
                            {valor}
                        </dd>
                    </div>
                ))}
            </dl>

            <div className="grid gap-2">
                {version.constancia_lista ? (
                    <div>
                        <Button asChild>
                            <a href={constancia.url([...ruta, version.numero])}>
                                <FileText aria-hidden="true" />
                                Ver constancia en PDF
                            </a>
                        </Button>
                    </div>
                ) : (
                    <div>
                        <Button disabled>
                            <FileText aria-hidden="true" />
                            Ver constancia en PDF
                        </Button>
                    </div>
                )}
                <p
                    className="text-ayuda text-muted-foreground"
                    aria-live="polite"
                >
                    {version.constancia_lista
                        ? 'Tu constancia está lista. Puedes descargarla las veces que quieras.'
                        : 'Estamos preparando tu constancia. Estará lista en unos segundos.'}
                </p>
            </div>

            {editable && postulacion.estado === 'enviada' && (
                <div className="grid gap-2 rounded-xl border border-border bg-card p-5">
                    <p className="text-etiqueta font-semibold">
                        ¿Quieres corregir o retirar tu postulación?
                    </p>
                    <p className="text-ayuda text-muted-foreground">
                        Hasta el cierre puedes corregir tu expediente y volver a
                        enviarlo: la versión que vale es la última. También
                        puedes retirar tu postulación.
                    </p>
                    <div className="flex flex-wrap gap-3">
                        <Button asChild variant="outline">
                            <Link
                                href={show(ruta, { query: { paso: 'datos' } })}
                            >
                                Corregir mi postulación
                            </Link>
                        </Button>
                        <DialogoDeAccion
                            disparador="Retirar mi postulación"
                            titulo="¿Retirar tu postulación?"
                            descripcion="Tu postulación quedará retirada y no se tomará en cuenta para la evaluación. Los PDF que ya descargaste no cambian. Puedes volver a enviarla hasta el cierre de la convocatoria; después del cierre, el retiro es definitivo."
                            accion={retirar.form(ruta)}
                            etiquetaConfirmar="Retirar postulación"
                            peligro
                            tamanoDisparador="default"
                        >
                            <input
                                type="hidden"
                                name="confirmacion"
                                value="1"
                            />
                        </DialogoDeAccion>
                    </div>
                </div>
            )}

            {postulacion.estado === 'retirada' && (
                <div className="grid gap-2 rounded-xl border border-border bg-card p-5">
                    <p className="text-ayuda text-muted-foreground">
                        {editable
                            ? 'Tu postulación está retirada y no se evalúa. Puedes volver a enviarla hasta el cierre.'
                            : 'Tu postulación está retirada. Como la convocatoria ya cerró, el retiro es definitivo.'}
                    </p>
                    {editable && (
                        <div>
                            <Button asChild>
                                <Link
                                    href={show(ruta, {
                                        query: { paso: 'revision' },
                                    })}
                                >
                                    Volver a enviar mi postulación
                                </Link>
                            </Button>
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
