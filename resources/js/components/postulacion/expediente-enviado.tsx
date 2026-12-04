import { FileText } from 'lucide-react';
import RequisitosEnviados, {
    CLASE_TARJETA,
    ListaDeSustentosEnviados,
} from '@/components/postulacion/requisitos-enviados';
import { Button } from '@/components/ui/button';
import {
    formatearDiaDeCalendario,
    formatearFechaHoraConSegundos,
} from '@/lib/fecha';
import { show as constancia } from '@/routes/postulacion/constancias';
import { show as verSustento } from '@/routes/postulacion/sustentos';
import type {
    EstadoPostulacion,
    ExpedienteEnviado as Expediente,
    RutaDeLaConvocatoria,
} from '@/types/postulacion';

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
            <RequisitosEnviados
                requisitos={expediente.requisitos}
                url={(sustento) => verSustento.url([...ruta, sustento])}
            />

            <div className={CLASE_TARJETA}>
                <h3 className="font-semibold">Bonificaciones declaradas</h3>
                {expediente.bonificaciones.length === 0 ? (
                    <p className="text-ayuda text-muted-foreground">
                        No declaraste bonificaciones.
                    </p>
                ) : (
                    expediente.bonificaciones.map((bonificacion) => (
                        <div key={bonificacion.tipo} className="grid gap-2">
                            <h4 className="text-etiqueta font-semibold">
                                {bonificacion.etiqueta}
                            </h4>
                            <ListaDeSustentosEnviados
                                sustentos={bonificacion.sustentos}
                                url={(sustento) =>
                                    verSustento.url([...ruta, sustento])
                                }
                            />
                        </div>
                    ))
                )}
            </div>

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
