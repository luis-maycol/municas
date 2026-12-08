import { Head, Link } from '@inertiajs/react';
import { FileText, Info, TriangleAlert } from 'lucide-react';
import { useEffect, useState } from 'react';
import InsigniaEstado from '@/components/portal/insignia-estado';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    iniciarCuentaRegresiva,
    textoParaLectores,
} from '@/lib/cuenta-regresiva';
import { finDePlazo, formatearFechaHoraConSegundos } from '@/lib/fecha';
import { textoPuedesReclamar } from '@/lib/plazo-de-reclamos';
import { show } from '@/routes/postulacion';
import { show as constancia } from '@/routes/postulacion/constancias';
import { show as resultados } from '@/routes/postulacion/resultados';
import type {
    FilaDeMisPostulaciones,
    RutaDeLaConvocatoria,
} from '@/types/postulacion';

const ESTADOS = {
    borrador: { etiqueta: 'Borrador', variante: 'outline' },
    enviada: { etiqueta: 'Enviada', variante: 'default' },
    retirada: { etiqueta: 'Retirada', variante: 'secondary' },
} as const;

/**
 * Tiempo que falta para el cierre, con la hora del servidor. No usa `aria-live`: en una lista,
 * varias filas interrumpirían a la vez al lector de pantalla.
 */
function TiempoRestante({
    cierre,
    horaServidor,
}: {
    cierre: string;
    horaServidor: string;
}) {
    const [restanteMs, setRestanteMs] = useState(() =>
        Math.max(0, Date.parse(cierre) - Date.parse(horaServidor)),
    );

    useEffect(() => {
        const cuenta = iniciarCuentaRegresiva({
            horaServidor,
            objetivo: cierre,
            textoAlTerminar: '',
            alCambiar: (instantanea) => setRestanteMs(instantanea.restanteMs),
        });

        return cuenta.detener;
    }, [cierre, horaServidor]);

    return (
        <p className="text-ayuda font-semibold">
            {restanteMs > 0
                ? textoParaLectores(restanteMs)
                : 'La postulación ya cerró.'}
        </p>
    );
}

function Aviso({ texto, alerta }: { texto: string; alerta?: boolean }) {
    const Icono = alerta ? TriangleAlert : Info;

    return (
        <p
            className={
                alerta
                    ? 'flex items-start gap-2 rounded-lg bg-warning-soft p-3 text-ayuda text-warning'
                    : 'flex items-start gap-2 rounded-lg bg-muted p-3 text-ayuda'
            }
        >
            <Icono aria-hidden="true" className="mt-0.5 size-4 shrink-0" />
            <span>{texto}</span>
        </p>
    );
}

function textoDeRechazados(cantidad: number): string {
    return cantidad === 1
        ? 'Un sustento fue rechazado.'
        : `${cantidad} sustentos fueron rechazados.`;
}

function Fila({
    fila,
    horaServidor,
}: {
    fila: FilaDeMisPostulaciones;
    horaServidor: string;
}) {
    const { convocatoria, municipalidad, version_vigente: version } = fila;
    const ruta: RutaDeLaConvocatoria = [municipalidad.slug, convocatoria.id];
    const abierta = convocatoria.estado_efectivo === 'en_postulacion';
    const cierre = convocatoria.postulacion_cierre_en;
    const puedeSeguir = abierta && municipalidad.estado === 'activa';
    const accion = !puedeSeguir
        ? 'Ver mi postulación'
        : fila.estado === 'borrador'
          ? 'Continuar mi postulación'
          : 'Ver o corregir mi postulación';

    return (
        <li className="grid gap-4 rounded-xl border border-border bg-card p-5">
            <div className="grid gap-2">
                <div className="flex flex-wrap items-center gap-2">
                    <Badge
                        variant={ESTADOS[fila.estado].variante}
                        className="h-6 rounded-full px-2.5"
                    >
                        <span className="sr-only">Tu postulación: </span>
                        {ESTADOS[fila.estado].etiqueta}
                    </Badge>
                    <span className="text-ayuda text-muted-foreground">
                        Convocatoria:
                    </span>
                    <InsigniaEstado
                        estado={convocatoria.estado_efectivo}
                        etiqueta={convocatoria.estado_etiqueta}
                    />
                </div>
                <p className="text-etiqueta font-semibold text-muted-foreground">
                    {municipalidad.razon_social}
                </p>
                <h2 className="text-titulo-tarjeta font-semibold break-words">
                    {fila.puesto}
                </h2>
                <p className="text-ayuda text-muted-foreground">
                    {convocatoria.codigo}
                </p>
            </div>

            <dl className="grid gap-2 text-ayuda sm:grid-cols-2">
                <div>
                    <dt className="text-muted-foreground">Código</dt>
                    <dd className="font-mono font-semibold">{fila.codigo}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">
                        Último envío (hora de Lima)
                    </dt>
                    <dd className="font-semibold">
                        {fila.ultimo_envio_en
                            ? `${formatearFechaHoraConSegundos(fila.ultimo_envio_en)} · versión ${version?.numero}`
                            : 'Aún no la envías'}
                    </dd>
                </div>
                {cierre && (
                    <div className="sm:col-span-2">
                        <dt className="text-muted-foreground">
                            Cierre de la postulación
                        </dt>
                        <dd className="font-semibold">{finDePlazo(cierre)}</dd>
                    </div>
                )}
            </dl>

            {puedeSeguir && cierre && fila.estado !== 'enviada' && (
                <TiempoRestante cierre={cierre} horaServidor={horaServidor} />
            )}

            {municipalidad.estado !== 'activa' && (
                <Aviso
                    alerta
                    texto="Esta municipalidad no recibe postulaciones por ahora. Tu postulación y tus constancias se conservan."
                />
            )}
            {fila.estado === 'borrador' && !abierta && (
                <Aviso texto="No enviaste esta postulación y la convocatoria no la está recibiendo." />
            )}
            {fila.cambios_sin_enviar && (
                <Aviso
                    texto={
                        abierta
                            ? `Tienes cambios sin enviar. Vale la versión ${version?.numero} hasta que envíes la corrección.`
                            : `Tus cambios no enviados no se tomaron en cuenta. Vale la versión ${version?.numero}.`
                    }
                />
            )}
            {fila.sustentos_rechazados > 0 && (
                <Aviso
                    alerta
                    texto={`${textoDeRechazados(fila.sustentos_rechazados)}${puedeSeguir ? ' Reemplázalo y vuelve a enviar antes del cierre.' : ''}`}
                />
            )}

            {fila.resultado && (
                <Aviso
                    texto={`${fila.resultado.etapa_etiqueta}: ${fila.resultado.resultado_etiqueta}.${fila.resultado.plazo_abierto && fila.resultado.plazo_fin_en ? ` ${textoPuedesReclamar(fila.resultado.plazo_fin_en)}.` : ''}`}
                />
            )}

            <div className="flex flex-wrap gap-3">
                <Button asChild variant={puedeSeguir ? 'default' : 'outline'}>
                    <Link href={show(ruta)}>
                        {accion}
                        <span className="sr-only">: {fila.puesto}</span>
                    </Link>
                </Button>
                {fila.resultado && (
                    <Button asChild variant="outline">
                        <Link href={resultados(ruta)}>
                            Ver mis resultados
                            <span className="sr-only">: {fila.puesto}</span>
                        </Link>
                    </Button>
                )}
                {version && (
                    <Button asChild variant="outline">
                        <a href={constancia.url([...ruta, version.numero])}>
                            <FileText aria-hidden="true" />
                            Ver constancia en PDF
                            <span className="sr-only">: {fila.codigo}</span>
                        </a>
                    </Button>
                )}
            </div>
        </li>
    );
}

/**
 * «Mis postulaciones» (FR-027): las de todas las municipalidades, en el orden que envía el
 * servidor (primero lo que cierra antes).
 */
export default function MisPostulaciones({
    postulaciones,
    hora_servidor: horaServidor,
}: {
    postulaciones: FilaDeMisPostulaciones[];
    hora_servidor: string;
}) {
    return (
        <>
            <Head title="Mis postulaciones" />

            <div className="grid gap-6">
                <h1 className="text-titulo-pagina font-bold tracking-tight">
                    Mis postulaciones
                </h1>

                {postulaciones.length === 0 ? (
                    <p className="rounded-xl border border-border bg-card p-5 text-muted-foreground">
                        Todavía no tienes postulaciones. Cuando postules a una
                        convocatoria, aparecerá aquí con su constancia.
                    </p>
                ) : (
                    <ul className="grid gap-4">
                        {postulaciones.map((fila) => (
                            <Fila
                                key={fila.codigo}
                                fila={fila}
                                horaServidor={horaServidor}
                            />
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}
