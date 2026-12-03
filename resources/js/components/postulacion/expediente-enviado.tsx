import { FileText } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    formatearDiaDeCalendario,
    formatearFechaHoraConSegundos,
} from '@/lib/fecha';
import { tamanoLegible } from '@/lib/tamano-de-archivo';
import { show as constancia } from '@/routes/postulacion/constancias';
import { show as verSustento } from '@/routes/postulacion/sustentos';
import type {
    EstadoPostulacion,
    ExpedienteEnviado as Expediente,
    RutaDeLaConvocatoria,
    SustentoEnviado,
} from '@/types/postulacion';

const CLASE_TARJETA = 'grid gap-4 rounded-xl border border-border bg-card p-5';

function Sustento({
    ruta,
    sustento,
}: {
    ruta: RutaDeLaConvocatoria;
    sustento: SustentoEnviado;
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
                            href={verSustento.url([...ruta, sustento.id])}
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

/**
 * La versión enviada en solo lectura (FR-027): reemplaza al asistente cuando la postulación ya
 * cerró. Todo sale de la foto del envío; las declaraciones se muestran como texto plano.
 */
export default function ExpedienteEnviado({
    ruta,
    codigo,
    estado,
    estadoDeLaConvocatoria,
    expediente,
}: {
    ruta: RutaDeLaConvocatoria;
    codigo: string;
    estado: EstadoPostulacion;
    estadoDeLaConvocatoria: string;
    expediente: Expediente;
}) {
    const { identidad } = expediente;
    const datos = [
        { etiqueta: 'Puesto', valor: expediente.puesto, mono: false },
        {
            etiqueta: 'Postulante',
            valor: `${identidad.nombres} · DNI ${identidad.dni} · nacimiento ${formatearDiaDeCalendario(identidad.fecha_nacimiento)}`,
            mono: false,
        },
        { etiqueta: 'Código de la postulación', valor: codigo, mono: true },
        {
            etiqueta: 'Versión',
            valor: String(expediente.numero),
            mono: false,
        },
        {
            etiqueta: 'Enviada el (hora de Lima)',
            valor: formatearFechaHoraConSegundos(expediente.enviada_en),
            mono: false,
        },
        {
            etiqueta: 'Huella del expediente',
            valor: expediente.huella,
            mono: true,
        },
        {
            etiqueta: 'Sello de integridad',
            valor: expediente.sello ?? '',
            mono: true,
        },
    ];

    return (
        <section aria-labelledby="titulo-del-expediente" className="grid gap-5">
            <div className="grid gap-1">
                <h2
                    id="titulo-del-expediente"
                    className="text-titulo-tarjeta font-semibold"
                >
                    {estado === 'retirada'
                        ? 'Tu expediente retirado'
                        : 'Tu expediente enviado'}
                </h2>
                <p className="text-ayuda text-muted-foreground">
                    La convocatoria figura como «{estadoDeLaConvocatoria}». Este
                    expediente es de solo lectura.
                </p>
            </div>

            <dl className={CLASE_TARJETA}>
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
                <div>
                    <Button asChild>
                        <a href={constancia.url([...ruta, expediente.numero])}>
                            <FileText aria-hidden="true" />
                            Ver constancia en PDF
                        </a>
                    </Button>
                </div>
                {!expediente.constancia_lista && (
                    <p className="text-ayuda text-muted-foreground">
                        Tu constancia todavía se está preparando.
                    </p>
                )}
            </div>

            <h3 className="text-titulo-tarjeta font-semibold">
                Requisitos del puesto
            </h3>
            <ul className="grid gap-4">
                {expediente.requisitos.map((requisito) => {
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
                            {requisito.sustentos.length > 0 ? (
                                <ul className="grid gap-2">
                                    {requisito.sustentos.map((sustento) => (
                                        <Sustento
                                            key={sustento.id}
                                            ruta={ruta}
                                            sustento={sustento}
                                        />
                                    ))}
                                </ul>
                            ) : (
                                <p className="text-ayuda text-muted-foreground">
                                    Sin sustentos adjuntos.
                                </p>
                            )}
                        </li>
                    );
                })}
            </ul>

            <div className={CLASE_TARJETA}>
                <h3 className="font-semibold">
                    Declaraciones y consentimiento aceptados
                </h3>
                <ul className="grid list-disc gap-1 pl-5 text-ayuda">
                    {expediente.aceptaciones.map((aceptacion, posicion) => (
                        <li key={posicion}>{aceptacion.titulo}</li>
                    ))}
                </ul>
            </div>
        </section>
    );
}
