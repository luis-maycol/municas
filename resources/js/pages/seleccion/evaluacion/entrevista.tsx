import { Head, setLayoutProps, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useId } from 'react';
import AvisoDeVersionCambiada from '@/components/evaluacion/aviso-de-version-cambiada';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    aCentesimas,
    CRITERIOS,
    decidirEstado,
    formatearPuntaje,
    sumarCriterios,
} from '@/lib/puntajes-de-entrevista';
import type { ClaveDeCriterio } from '@/lib/puntajes-de-entrevista';
import { index as seleccion } from '@/routes/seleccion';
import { index as panel } from '@/routes/seleccion/evaluacion';
import { index, update } from '@/routes/seleccion/entrevista';
import type {
    AptoParaEntrevista,
    PropsDeLaEntrevista as Props,
} from '@/types/evaluacion';

type Datos = {
    version: number;
    no_se_presento: boolean;
    criterios: Record<ClaveDeCriterio, string>;
};

const ETIQUETAS_DE_ESTADO = {
    aprobada: 'Aprobada',
    desaprobada: 'Desaprobada',
} as const;

function datosIniciales(apto: AptoParaEntrevista): Datos {
    const texto = (clave: ClaveDeCriterio) => {
        const valor = apto.criterios[clave];

        return valor === null ? '' : formatearPuntaje(valor);
    };

    return {
        version: apto.version,
        no_se_presento: apto.estado_entrevista === 'no_se_presento',
        criterios: {
            experiencia: texto('experiencia'),
            conocimiento: texto('conocimiento'),
            cultura: texto('cultura'),
            razonamiento: texto('razonamiento'),
        },
    };
}

/**
 * Tarjeta de un apto: los cuatro criterios con su máximo visible, la suma y el estado que se
 * calculan al escribir (con las mismas reglas que el servidor) y «No se presentó».
 */
function TarjetaDeApto({
    apto,
    maximos,
    minimo,
    argumentos,
    puedeEvaluar,
    motivo,
}: {
    apto: AptoParaEntrevista;
    maximos: Props['maximos'];
    minimo: number;
    argumentos: { municipalidad: string; convocatoria: number };
    puedeEvaluar: boolean;
    motivo: string | null;
}) {
    const id = useId();
    const { data, setData, errors, processing, transform, submit } =
        useForm<Datos>(datosIniciales(apto));
    const errores: Record<string, string | undefined> = errors;
    const suma = data.no_se_presento ? null : sumarCriterios(data.criterios);
    const estado = data.no_se_presento
        ? 'No se presentó'
        : suma === null
          ? 'Pendiente'
          : ETIQUETAS_DE_ESTADO[decidirEstado(suma, minimo)];

    transform((datos) => ({
        ...(apto.reclamo_fundado
            ? { reclamo_id: apto.reclamo_fundado.id }
            : {}),
        version: datos.version,
        no_se_presento: datos.no_se_presento,
        ...(datos.no_se_presento ? {} : { criterios: datos.criterios }),
    }));

    function guardar(evento: FormEvent) {
        evento.preventDefault();
        submit(update({ ...argumentos, postulacion: apto.id }), {
            preserveScroll: true,
        });
    }

    return (
        <li className="min-w-0 rounded-xl border border-border bg-card p-4">
            <form onSubmit={guardar} noValidate className="grid gap-4">
                <div className="grid gap-1">
                    <p className="font-mono font-semibold">{apto.codigo}</p>
                    <p className="font-semibold break-words">{apto.nombres}</p>
                </div>

                {apto.reclamo_fundado && puedeEvaluar && (
                    <p className="text-ayuda font-semibold">
                        {apto.reclamo_fundado.numero} fundado: puedes corregir
                        esta evaluación.
                    </p>
                )}

                {(errores.plazo ?? errores.bloqueo ?? errores.reclamo_id) && (
                    <Alert variant="warning" role="alert">
                        <AlertTitle>No se puede registrar ahora</AlertTitle>
                        <AlertDescription>
                            {errores.plazo ??
                                errores.bloqueo ??
                                errores.reclamo_id}
                        </AlertDescription>
                    </Alert>
                )}

                <label className="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-input px-3 py-2 has-[:checked]:border-primary has-[:checked]:bg-accent has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring">
                    <input
                        type="checkbox"
                        name="no_se_presento"
                        checked={data.no_se_presento}
                        disabled={!puedeEvaluar}
                        onChange={(evento) =>
                            setData('no_se_presento', evento.target.checked)
                        }
                    />
                    No se presentó
                </label>

                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    {CRITERIOS.map(({ clave, etiqueta }) => {
                        const campo = `${id}-${clave}`;
                        const error = errores[`criterios.${clave}`];
                        const valor = aCentesimas(data.criterios[clave]);
                        const invalido =
                            error !== undefined ||
                            (data.criterios[clave] !== '' &&
                                (valor === null || valor > maximos[clave]));

                        return (
                            <div
                                key={clave}
                                className="grid content-start gap-1"
                            >
                                <Label htmlFor={campo}>{etiqueta}</Label>
                                <Input
                                    id={campo}
                                    name={`criterios.${clave}`}
                                    inputMode="decimal"
                                    autoComplete="off"
                                    value={data.criterios[clave]}
                                    disabled={
                                        !puedeEvaluar || data.no_se_presento
                                    }
                                    aria-invalid={invalido}
                                    aria-describedby={`${campo}-ayuda`}
                                    onChange={(evento) =>
                                        setData('criterios', {
                                            ...data.criterios,
                                            [clave]: evento.target.value,
                                        })
                                    }
                                />
                                <p
                                    id={`${campo}-ayuda`}
                                    role={error ? 'alert' : undefined}
                                    className={
                                        invalido
                                            ? 'text-ayuda text-destructive'
                                            : 'text-ayuda text-muted-foreground'
                                    }
                                >
                                    {error ??
                                        `Máximo ${formatearPuntaje(maximos[clave])}`}
                                </p>
                            </div>
                        );
                    })}
                </div>

                <p role="status" className="font-semibold">
                    Suma: {suma === null ? '—' : formatearPuntaje(suma)}
                    {' · '}
                    {estado}
                    <span className="font-normal text-muted-foreground">
                        {' '}
                        (mínimo {formatearPuntaje(minimo)})
                    </span>
                </p>

                <div className="grid justify-items-start gap-1">
                    <Button
                        type="submit"
                        className="h-11"
                        disabled={!puedeEvaluar || processing}
                        aria-describedby={
                            !puedeEvaluar && motivo ? `${id}-motivo` : undefined
                        }
                    >
                        Guardar entrevista
                    </Button>
                    {!puedeEvaluar && motivo && (
                        <p
                            id={`${id}-motivo`}
                            className="text-ayuda text-muted-foreground"
                        >
                            {motivo}
                        </p>
                    )}
                </div>
            </form>
        </li>
    );
}

/**
 * Entrevista de los aptos (FR-010 a FR-013): una tarjeta por apto, agrupada por puesto, que en
 * el celular queda en una columna. El `bloqueo` deshabilita el guardado y explica por qué.
 */
export default function Entrevista({
    convocatoria,
    minimo,
    maximos,
    avance,
    puestos,
    bloqueo,
    puede_evaluar: puedeEvaluar,
    corregible_por_reclamo: corregiblePorReclamo,
}: Props) {
    const slug = usePage().props.municipalidadSlug ?? '';
    const argumentos = { municipalidad: slug, convocatoria: convocatoria.id };
    const motivo =
        bloqueo ??
        (puedeEvaluar
            ? null
            : 'Solo los miembros vigentes del comité registran la entrevista.');

    setLayoutProps({
        breadcrumbs: [
            { title: 'Selección', href: seleccion(slug) },
            { title: convocatoria.codigo, href: panel(argumentos) },
            { title: 'Entrevista', href: index(argumentos) },
        ],
    });

    return (
        <>
            <Head title={`Entrevista · ${convocatoria.codigo}`} />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="grid justify-items-start gap-2">
                    <h1 className="text-titulo-pagina font-bold">
                        Entrevista personal
                    </h1>
                    <p className="font-mono font-semibold break-words">
                        {convocatoria.codigo}
                    </p>
                    <p role="status" className="font-semibold">
                        {avance.registradas} de {avance.total}{' '}
                        {avance.total === 1
                            ? 'entrevista registrada'
                            : 'entrevistas registradas'}
                    </p>
                    <p className="text-ayuda text-muted-foreground">
                        Cada criterio vale lo mismo; aprueba quien llega al
                        mínimo de {formatearPuntaje(minimo)} puntos.
                    </p>
                </header>

                <AvisoDeVersionCambiada titulo="La entrevista cambió mientras la tenías abierta" />

                {bloqueo && (
                    <Alert variant="warning" role="note">
                        <AlertTitle>Todavía no se puede registrar</AlertTitle>
                        <AlertDescription>{bloqueo}</AlertDescription>
                    </Alert>
                )}

                {puestos.map((puesto) => (
                    <section
                        key={puesto.id}
                        aria-labelledby={`puesto-${puesto.id}`}
                        className="grid gap-3"
                    >
                        <h2
                            id={`puesto-${puesto.id}`}
                            className="text-titulo-tarjeta font-semibold"
                        >
                            {puesto.cargo}
                        </h2>
                        {puesto.aptos.length === 0 ? (
                            <p className="rounded-xl border border-border bg-card p-5 text-muted-foreground">
                                Este puesto no tiene postulaciones aptas.
                            </p>
                        ) : (
                            <ul className="grid gap-3">
                                {puesto.aptos.map((apto) => (
                                    <TarjetaDeApto
                                        key={`${apto.id}-${apto.version}`}
                                        apto={apto}
                                        maximos={maximos}
                                        minimo={minimo}
                                        argumentos={argumentos}
                                        puedeEvaluar={
                                            puedeEvaluar ||
                                            (corregiblePorReclamo &&
                                                apto.reclamo_fundado !== null)
                                        }
                                        motivo={motivo}
                                    />
                                ))}
                            </ul>
                        )}
                    </section>
                ))}
            </div>
        </>
    );
}
