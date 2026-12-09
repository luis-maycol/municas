import { Head, setLayoutProps, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useId, useState } from 'react';
import AvisoDeVersionCambiada from '@/components/evaluacion/aviso-de-version-cambiada';
import { Concluir } from '@/components/evaluacion/conclusion-de-la-convocatoria';
import InputError from '@/components/input-error';
import {
    CLASE_AREA_DE_TEXTO,
    CLASE_SELECT,
} from '@/components/municipalidad-formulario';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatearPuntaje } from '@/lib/puntajes-de-entrevista';
import { index as seleccion } from '@/routes/seleccion';
import { update as desempatar } from '@/routes/seleccion/desempates';
import { index as panel } from '@/routes/seleccion/evaluacion';
import { index } from '@/routes/seleccion/finales';
import type {
    EmpateSinResolver,
    PropsDeLosFinales as Props,
    ResultadoFinal,
} from '@/types/evaluacion';

type Argumentos = { municipalidad: string; convocatoria: number };

const ETIQUETAS_DE_BONIFICACION = {
    discapacidad: 'Persona con discapacidad',
    ffaa: 'Licenciado de las Fuerzas Armadas',
} as const;

function puntaje(centesimas: number | null): string {
    return centesimas === null ? '—' : formatearPuntaje(centesimas);
}

function bonificaciones(resultado: ResultadoFinal): string {
    const aplicadas = Object.entries(resultado.bonificaciones);

    if (aplicadas.length === 0) {
        return '—';
    }

    return aplicadas
        .map(
            ([tipo, puntos]) =>
                `${ETIQUETAS_DE_BONIFICACION[tipo as keyof typeof ETIQUETAS_DE_BONIFICACION] ?? tipo} +${formatearPuntaje(puntos)}`,
        )
        .join('; ');
}

/**
 * Formulario de desempate de un grupo: la prioridad de cada postulación (1 es la primera) y la
 * justificación obligatoria. El servidor vuelve a comprobar que sigan empatadas.
 */
function Desempate({
    empate,
    argumentos,
    puedeDesempatar,
}: {
    empate: EmpateSinResolver;
    argumentos: Argumentos;
    puedeDesempatar: boolean;
}) {
    const id = useId();
    const { data, setData, errors, processing, transform, submit } = useForm<{
        prioridades: Record<string, string>;
        justificacion: string;
    }>({
        prioridades: Object.fromEntries(
            empate.postulaciones.map((p, indice) => [
                String(p.id),
                String(indice + 1),
            ]),
        ),
        justificacion: '',
    });
    const [local, setLocal] = useState<string | null>(null);
    const errores: Record<string, string | undefined> = errors;
    const mensajeDeOrden = local ?? errores.orden ?? errores['orden.0'];

    transform((datos) => ({
        puesto_id: empate.puesto_id,
        orden: [...empate.postulaciones]
            .sort(
                (a, b) =>
                    Number(datos.prioridades[a.id]) -
                    Number(datos.prioridades[b.id]),
            )
            .map((p) => p.id),
        justificacion: datos.justificacion,
        ...(empate.reclamo_fundado
            ? { reclamo_id: empate.reclamo_fundado.id }
            : {}),
    }));

    function guardar(evento: FormEvent) {
        evento.preventDefault();
        setLocal(null);

        const elegidas = new Set(Object.values(data.prioridades));

        if (elegidas.size !== empate.postulaciones.length) {
            setLocal('Cada postulación necesita una prioridad distinta.');

            return;
        }

        submit(desempatar(argumentos), { preserveScroll: true });
    }

    return (
        <form
            onSubmit={guardar}
            noValidate
            className="grid gap-3 rounded-xl border border-border bg-card p-4"
        >
            <Alert variant="warning" role="note">
                <AlertTitle>Empate sin resolver</AlertTitle>
                <AlertDescription>
                    {empate.cruza_limite
                        ? 'Este empate cruza el límite de ganadores o de accesitarios: sin desempatar no se puede generar el acta.'
                        : 'Estas postulaciones tienen el mismo puntaje y condición; el comité puede fijar su orden.'}
                </AlertDescription>
            </Alert>

            {empate.reclamo_fundado && (
                <p className="text-ayuda text-muted-foreground">
                    {empate.reclamo_fundado.numero} fundado: puedes corregir
                    este desempate.
                </p>
            )}

            <div className="grid gap-3 sm:grid-cols-2">
                {empate.postulaciones.map((postulacion) => (
                    <div key={postulacion.id} className="grid gap-1">
                        <Label htmlFor={`${id}-${postulacion.id}`}>
                            Prioridad de {postulacion.codigo}
                        </Label>
                        <select
                            id={`${id}-${postulacion.id}`}
                            name={`prioridades.${postulacion.id}`}
                            value={data.prioridades[postulacion.id]}
                            disabled={!puedeDesempatar}
                            onChange={(e) =>
                                setData('prioridades', {
                                    ...data.prioridades,
                                    [postulacion.id]: e.target.value,
                                })
                            }
                            className={CLASE_SELECT}
                        >
                            {empate.postulaciones.map((_, indice) => (
                                <option key={indice} value={indice + 1}>
                                    {indice + 1}
                                </option>
                            ))}
                        </select>
                    </div>
                ))}
            </div>

            <div className="grid gap-1">
                <Label htmlFor={`${id}-justificacion`}>
                    Justificación del desempate
                </Label>
                <textarea
                    id={`${id}-justificacion`}
                    name="justificacion"
                    rows={3}
                    maxLength={1000}
                    required
                    value={data.justificacion}
                    disabled={!puedeDesempatar}
                    onChange={(e) => setData('justificacion', e.target.value)}
                    className={CLASE_AREA_DE_TEXTO}
                    aria-invalid={errores.justificacion ? true : undefined}
                    aria-describedby={`${id}-ayuda ${id}-error`}
                />
                <p
                    id={`${id}-ayuda`}
                    className="text-ayuda text-muted-foreground"
                >
                    Obligatoria; queda impresa en el acta. Máximo 1 000
                    caracteres.
                </p>
                <InputError
                    id={`${id}-error`}
                    role="alert"
                    message={errores.justificacion}
                />
            </div>

            <InputError
                role="alert"
                message={
                    mensajeDeOrden ??
                    errores.plazo ??
                    errores.bloqueo ??
                    errores.reclamo_id
                }
            />

            <Button
                type="submit"
                disabled={!puedeDesempatar || processing}
                className="w-fit"
            >
                {processing && <Spinner />}
                Guardar desempate
            </Button>
            {!puedeDesempatar && (
                <p className="text-ayuda text-muted-foreground">
                    Solo los miembros vigentes del comité desempatan, mientras
                    los finales no estén publicados.
                </p>
            )}
        </form>
    );
}

/**
 * Resultados finales (FR-014 a FR-019): por puesto, el puntaje total, las bonificaciones, el final,
 * el orden de mérito y la condición; los empates sin resolver con su formulario y «Concluir».
 * Los puntajes llegan en centésimas enteras y aquí solo se formatean.
 */
export default function Finales({
    convocatoria,
    avance,
    pesos,
    puestos,
    empates,
    desierto,
    bloqueo,
    puede_desempatar: puedeDesempatar,
    conclusion,
    es_rrhh: esRrhh,
}: Props) {
    const slug = usePage().props.municipalidadSlug ?? '';
    const argumentos = { municipalidad: slug, convocatoria: convocatoria.id };

    setLayoutProps({
        breadcrumbs: [
            { title: 'Selección', href: seleccion(slug) },
            { title: convocatoria.codigo, href: panel(argumentos) },
            { title: 'Resultados finales', href: index(argumentos) },
        ],
    });

    return (
        <>
            <Head title={`Resultados finales · ${convocatoria.codigo}`} />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="grid justify-items-start gap-2">
                    <h1 className="text-titulo-pagina font-bold">
                        Resultados finales
                    </h1>
                    <p className="font-mono font-semibold break-words">
                        {convocatoria.codigo}
                    </p>
                    <p className="text-ayuda text-muted-foreground">
                        {avance.registradas} de {avance.total}{' '}
                        {avance.total === 1
                            ? 'entrevista registrada'
                            : 'entrevistas registradas'}
                    </p>
                    <p className="text-ayuda text-muted-foreground">
                        Pesos: evaluación curricular {pesos.curricular} %,
                        entrevista personal {pesos.entrevista} %.
                    </p>
                </header>

                <AvisoDeVersionCambiada titulo="Los resultados cambiaron mientras la tenías abierta" />

                {bloqueo && (
                    <Alert variant="warning" role="note">
                        <AlertTitle>
                            Todavía no se calculan los finales
                        </AlertTitle>
                        <AlertDescription>{bloqueo}</AlertDescription>
                    </Alert>
                )}

                {desierto && (
                    <Alert variant="warning" role="note">
                        <AlertTitle>Ningún puesto tiene ganador</AlertTitle>
                        <AlertDescription>
                            Al concluir, la convocatoria quedará desierta.
                        </AlertDescription>
                    </Alert>
                )}

                {puestos.map((puesto) => {
                    const delPuesto = empates.filter(
                        (empate) => empate.puesto_id === puesto.id,
                    );

                    return (
                        <section
                            key={puesto.id}
                            aria-labelledby={`puesto-${puesto.id}`}
                            className="grid gap-3"
                        >
                            <h2
                                id={`puesto-${puesto.id}`}
                                className="text-titulo-tarjeta font-semibold"
                            >
                                {puesto.cargo} · {puesto.plazas}{' '}
                                {puesto.plazas === 1 ? 'plaza' : 'plazas'}
                            </h2>

                            {puesto.desierto && (
                                <p className="font-semibold">
                                    Puesto desierto: ninguna postulación resultó
                                    ganadora.
                                </p>
                            )}

                            {puesto.resultados.length === 0 ? (
                                !bloqueo && (
                                    <p className="rounded-xl border border-border bg-card p-5 text-muted-foreground">
                                        Este puesto no tiene postulaciones
                                        enviadas.
                                    </p>
                                )
                            ) : (
                                <div className="overflow-x-auto rounded-xl border border-border bg-card">
                                    <table className="w-full min-w-[52rem] text-left text-cuerpo">
                                        <caption className="sr-only">
                                            Resultados finales de {puesto.cargo}
                                        </caption>
                                        <thead className="bg-muted text-etiqueta">
                                            <tr>
                                                <th scope="col" className="p-3">
                                                    Orden
                                                </th>
                                                <th scope="col" className="p-3">
                                                    Postulante
                                                </th>
                                                <th scope="col" className="p-3">
                                                    Curricular (
                                                    {pesos.curricular} %)
                                                </th>
                                                <th scope="col" className="p-3">
                                                    Entrevista (
                                                    {pesos.entrevista} %)
                                                </th>
                                                <th scope="col" className="p-3">
                                                    Total
                                                </th>
                                                <th scope="col" className="p-3">
                                                    Bonificaciones
                                                </th>
                                                <th scope="col" className="p-3">
                                                    Final
                                                </th>
                                                <th scope="col" className="p-3">
                                                    Condición
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {puesto.resultados.map((fila) => (
                                                <tr
                                                    key={fila.postulacion_id}
                                                    className="border-t border-border align-top"
                                                >
                                                    <td className="p-3 font-semibold">
                                                        {fila.orden_merito ??
                                                            '—'}
                                                    </td>
                                                    <td className="p-3 break-words">
                                                        {fila.nombres}
                                                        <span className="block font-mono text-ayuda text-muted-foreground">
                                                            {fila.codigo}
                                                        </span>
                                                    </td>
                                                    <td className="p-3 whitespace-nowrap">
                                                        {puntaje(
                                                            fila.curricular,
                                                        )}
                                                    </td>
                                                    <td className="p-3 whitespace-nowrap">
                                                        {puntaje(
                                                            fila.entrevista,
                                                        )}
                                                    </td>
                                                    <td className="p-3 whitespace-nowrap">
                                                        {puntaje(fila.total)}
                                                    </td>
                                                    <td className="p-3">
                                                        {bonificaciones(fila)}
                                                    </td>
                                                    <td className="p-3 font-semibold whitespace-nowrap">
                                                        {puntaje(fila.final)}
                                                    </td>
                                                    <td className="p-3 font-semibold">
                                                        {
                                                            fila.condicion_etiqueta
                                                        }
                                                        {fila.reclamo_fundado && (
                                                            <span className="block text-ayuda font-normal text-muted-foreground">
                                                                {
                                                                    fila
                                                                        .reclamo_fundado
                                                                        .numero
                                                                }{' '}
                                                                fundado: puedes
                                                                corregir esta
                                                                evaluación.
                                                            </span>
                                                        )}
                                                        {fila.empatado && (
                                                            <span className="block text-ayuda font-normal text-muted-foreground">
                                                                Empate sin
                                                                resolver
                                                            </span>
                                                        )}
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}

                            {delPuesto.map((empate) => (
                                <Desempate
                                    key={empate.postulaciones
                                        .map((p) => p.id)
                                        .join('-')}
                                    empate={empate}
                                    argumentos={argumentos}
                                    puedeDesempatar={puedeDesempatar}
                                />
                            ))}
                        </section>
                    );
                })}

                {esRrhh && (
                    <section
                        aria-labelledby="concluir"
                        className="grid gap-3 rounded-xl border border-border bg-card p-5"
                    >
                        <h2
                            id="concluir"
                            className="text-titulo-tarjeta font-semibold"
                        >
                            Conclusión de la convocatoria
                        </h2>
                        <Concluir
                            argumentos={argumentos}
                            version={convocatoria.version}
                            puede={conclusion.puede}
                            motivo={conclusion.motivo}
                        />
                    </section>
                )}
            </div>
        </>
    );
}
