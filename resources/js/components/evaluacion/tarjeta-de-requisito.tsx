import { useId } from 'react';
import InputError from '@/components/input-error';
import { CLASE_AREA_DE_TEXTO } from '@/components/municipalidad-formulario';
import { ListaDeSustentosEnviados } from '@/components/postulacion/requisitos-enviados';
import { Label } from '@/components/ui/label';
import type { RequisitoParaEvaluar, ValorDeMarca } from '@/types/evaluacion';

type Props = {
    requisito: RequisitoParaEvaluar;
    valor: ValorDeMarca;
    /** Error del servidor o del formulario para este requisito. */
    error?: string;
    alCambiar: (valor: ValorDeMarca) => void;
    /** Dirección temporal de cada sustento (se abre en otra pestaña). */
    url: (sustento: number) => string;
    deshabilitado?: boolean;
};

const CLASE_OPCION =
    'flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-input px-3 py-2 has-[:checked]:border-primary has-[:checked]:bg-accent has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring';

/**
 * Un requisito de la postulación para el comité (FR-005, FR-006, FR-040): su texto, la declaración
 * del postulante, las entradas copiadas y los sustentos, y debajo «Cumple / No cumple». Al elegir
 * «No cumple» aparece la observación y pasa a ser obligatoria. Todo texto libre se muestra como
 * texto plano; el error se anuncia y queda ligado al campo.
 */
export default function TarjetaDeRequisito({
    requisito,
    valor,
    error,
    alCambiar,
    url,
    deshabilitado = false,
}: Props) {
    const id = useId();
    const entradas = [...requisito.formaciones, ...requisito.experiencias];
    const noCumple = valor.cumple === false;

    return (
        <li className="grid gap-4 rounded-xl border border-border bg-card p-5">
            <div className="grid gap-1">
                <p className="text-ayuda text-muted-foreground">
                    {requisito.grupo_etiqueta}
                </p>
                <h3 className="font-semibold break-words">{requisito.texto}</h3>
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

            <fieldset className="grid gap-2" disabled={deshabilitado}>
                <legend className="mb-1 font-semibold">
                    ¿Cumple este requisito?
                </legend>
                <div className="grid gap-2 sm:grid-cols-2">
                    {[
                        { etiqueta: 'Cumple', cumple: true },
                        { etiqueta: 'No cumple', cumple: false },
                    ].map((opcion) => (
                        <label key={opcion.etiqueta} className={CLASE_OPCION}>
                            <input
                                type="radio"
                                name={`cumple-${id}`}
                                checked={valor.cumple === opcion.cumple}
                                onChange={() =>
                                    alCambiar({
                                        ...valor,
                                        cumple: opcion.cumple,
                                    })
                                }
                                className="size-4 accent-primary"
                            />
                            {opcion.etiqueta}
                        </label>
                    ))}
                </div>
            </fieldset>

            {noCumple && (
                <div className="grid gap-2">
                    <Label htmlFor={`${id}-observacion`}>
                        Observación (obligatoria)
                    </Label>
                    <textarea
                        id={`${id}-observacion`}
                        value={valor.observacion}
                        onChange={(evento) =>
                            alCambiar({
                                ...valor,
                                observacion: evento.target.value,
                            })
                        }
                        maxLength={1000}
                        rows={3}
                        required
                        aria-required="true"
                        aria-invalid={error ? true : undefined}
                        aria-describedby={`${id}-error`}
                        disabled={deshabilitado}
                        className={CLASE_AREA_DE_TEXTO}
                    />
                </div>
            )}

            <div id={`${id}-error`} aria-live="polite">
                <InputError message={error} />
            </div>
        </li>
    );
}
