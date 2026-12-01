import { usePoll } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useEffect } from 'react';
import { Button } from '@/components/ui/button';
import { formatearFechaHoraConSegundos } from '@/lib/fecha';
import { show as constancia } from '@/routes/postulacion/constancias';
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
}: {
    ruta: RutaDeLaConvocatoria;
    postulacion: PostulacionDelAsistente;
    version: VersionVigente;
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
        </div>
    );
}
