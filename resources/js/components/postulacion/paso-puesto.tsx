import { Form, Link } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { formatearRemuneracion } from '@/lib/moneda';
import { show, store } from '@/routes/postulacion';
import { update as cambiarPuesto } from '@/routes/postulacion/puesto';
import type {
    PostulacionDelAsistente,
    PuestoDelAsistente,
    RutaDeLaConvocatoria,
} from '@/types/postulacion';

function DatosDelPuesto({ puesto }: { puesto: PuestoDelAsistente }) {
    return (
        <div className="grid gap-1">
            <span className="text-etiqueta font-semibold">{puesto.cargo}</span>
            <span className="text-ayuda text-muted-foreground">
                {puesto.unidad_organica} ·{' '}
                {puesto.plazas === 1 ? '1 plaza' : `${puesto.plazas} plazas`} ·{' '}
                {formatearRemuneracion(puesto.remuneracion_centimos)}
            </span>
            <ul className="mt-1 grid list-disc gap-0.5 pl-5 text-ayuda">
                {puesto.requisitos.map((requisito) => (
                    <li key={requisito.id}>
                        <span className="font-semibold">
                            {requisito.grupo_etiqueta}:
                        </span>{' '}
                        {requisito.descripcion}
                    </li>
                ))}
            </ul>
        </div>
    );
}

/**
 * Paso «Puesto» (FR-001, FR-006, FR-008a): elegir uno de los puestos de la convocatoria crea el
 * borrador. Una sola postulación por convocatoria: si ya existe, se muestra el puesto elegido y,
 * hasta el cierre, se puede cambiar: es una corrección y la ficha se rehace.
 */
export default function PasoPuesto({
    ruta,
    puestos,
    postulacion,
    puedePostular,
    editable,
}: {
    ruta: RutaDeLaConvocatoria;
    puestos: PuestoDelAsistente[];
    postulacion: PostulacionDelAsistente | null;
    puedePostular: boolean;
    /** La convocatoria sigue recibiendo cambios: se puede cambiar de puesto. */
    editable: boolean;
}) {
    const [elegido, elegir] = useState<number | null>(null);

    if (postulacion !== null && editable && puedePostular) {
        const actual = elegido ?? postulacion.puesto_id;

        return (
            <Form
                {...cambiarPuesto.form(ruta)}
                options={{ preserveScroll: true }}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <input
                            type="hidden"
                            name="revision"
                            value={postulacion.revision}
                        />
                        <fieldset
                            className="grid gap-3"
                            aria-describedby={
                                errors.puesto_id ? 'puesto-error' : undefined
                            }
                        >
                            <legend className="mb-2 text-cuerpo">
                                Postulas a este puesto. Hasta el cierre puedes
                                cambiarlo; sigue siendo la misma postulación.
                            </legend>
                            {puestos.map((puesto) => (
                                <label
                                    key={puesto.id}
                                    className="flex cursor-pointer gap-3 rounded-xl border border-border bg-card p-5 has-[:checked]:border-primary has-[:checked]:bg-primary-soft has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                                >
                                    <input
                                        type="radio"
                                        name="puesto_id"
                                        value={puesto.id}
                                        checked={actual === puesto.id}
                                        onChange={() => elegir(puesto.id)}
                                        className="mt-1 size-5 accent-primary"
                                    />
                                    <DatosDelPuesto puesto={puesto} />
                                </label>
                            ))}
                        </fieldset>
                        <InputError
                            id="puesto-error"
                            role="alert"
                            message={errors.puesto_id}
                        />
                        {actual !== postulacion.puesto_id && (
                            <Alert>
                                <TriangleAlert aria-hidden="true" />
                                <AlertTitle>
                                    Tu ficha se rehace al cambiar de puesto
                                </AlertTitle>
                                <AlertDescription>
                                    Se descartan tus respuestas y los sustentos
                                    de los requisitos del puesto actual. Se
                                    conservan los datos de tu perfil y tus
                                    declaraciones. Tu postulación enviada sigue
                                    vigente hasta que envíes la corrección.
                                </AlertDescription>
                            </Alert>
                        )}
                        <div className="flex flex-wrap gap-3">
                            <Button
                                type="submit"
                                disabled={
                                    processing ||
                                    actual === postulacion.puesto_id
                                }
                            >
                                {processing && <Spinner />}
                                Cambiar de puesto
                            </Button>
                            <Button asChild variant="outline">
                                <Link
                                    href={show(ruta, {
                                        query: { paso: 'datos' },
                                    })}
                                >
                                    Continuar sin cambiar
                                </Link>
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        );
    }

    if (postulacion !== null) {
        const delPuesto = puestos.find(
            (puesto) => puesto.id === postulacion.puesto_id,
        );

        return (
            <div className="grid gap-4">
                {delPuesto && (
                    <div className="rounded-xl border border-border bg-card p-5">
                        <DatosDelPuesto puesto={delPuesto} />
                    </div>
                )}
                <p className="text-cuerpo text-muted-foreground">
                    Postulas a este puesto. En una convocatoria solo puedes
                    tener una postulación.
                </p>
                <div>
                    <Button asChild>
                        <Link href={show(ruta, { query: { paso: 'datos' } })}>
                            Continuar
                        </Link>
                    </Button>
                </div>
            </div>
        );
    }

    return (
        <Form {...store.form(ruta)} className="grid gap-5">
            {({ processing, errors }) => (
                <>
                    <fieldset
                        className="grid gap-3"
                        aria-describedby={
                            errors.puesto_id ? 'puesto-error' : undefined
                        }
                    >
                        <legend className="mb-2 text-cuerpo">
                            Elige el puesto al que quieres postular. Solo puedes
                            postular a uno por convocatoria.
                        </legend>
                        {puestos.map((puesto, indice) => (
                            <label
                                key={puesto.id}
                                className="flex cursor-pointer gap-3 rounded-xl border border-border bg-card p-5 has-[:checked]:border-primary has-[:checked]:bg-primary-soft has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                            >
                                <input
                                    type="radio"
                                    name="puesto_id"
                                    value={puesto.id}
                                    required
                                    defaultChecked={
                                        puestos.length === 1 && indice === 0
                                    }
                                    className="mt-1 size-5 accent-primary"
                                />
                                <DatosDelPuesto puesto={puesto} />
                            </label>
                        ))}
                    </fieldset>
                    <InputError
                        id="puesto-error"
                        role="alert"
                        message={errors.puesto_id}
                    />
                    <div>
                        <Button
                            type="submit"
                            disabled={processing || !puedePostular}
                        >
                            {processing && <Spinner />}
                            Elegir este puesto y continuar
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
