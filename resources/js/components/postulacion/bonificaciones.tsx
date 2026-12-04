import { Form } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import SustentosDelDestino from '@/components/postulacion/sustentos-del-destino';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Spinner } from '@/components/ui/spinner';
import { BONIFICACIONES } from '@/lib/bonificaciones';
import type { TipoDeBonificacion } from '@/lib/bonificaciones';
import { update } from '@/routes/postulacion/bonificaciones';
import type {
    LimitesDelExpediente,
    RutaDeLaConvocatoria,
    SustentoDelBorrador,
} from '@/types/postulacion';

/**
 * Bonificaciones de ley del paso «Expediente» (FR-018): solo las activas en la convocatoria, todas
 * opcionales. Primero se marcan y se guardan; cada una guardada muestra su subida de sustento.
 * Desmarcar y guardar quita sus archivos. Sin bonificaciones activas no aparece.
 */
export default function Bonificaciones({
    ruta,
    activas,
    marcadas,
    revision,
    sustentos,
    limites,
    editable,
}: {
    ruta: RutaDeLaConvocatoria;
    activas: Record<TipoDeBonificacion, boolean>;
    /** Las guardadas en el borrador. */
    marcadas: string[];
    revision: number;
    sustentos: SustentoDelBorrador[];
    limites: LimitesDelExpediente;
    editable: boolean;
}) {
    const [elegidas, setElegidas] = useState(marcadas);
    const ofrecidas = BONIFICACIONES.filter(({ tipo }) => activas[tipo]);

    if (ofrecidas.length === 0) {
        return null;
    }

    return (
        <section
            aria-labelledby="titulo-bonificaciones"
            className="grid gap-5 rounded-xl border border-border bg-card p-5 sm:p-6"
        >
            <header className="grid gap-1">
                <h3
                    id="titulo-bonificaciones"
                    className="text-etiqueta font-semibold"
                >
                    Bonificaciones de ley (opcional)
                </h3>
                <p className="text-ayuda text-muted-foreground">
                    Marca solo las que te correspondan y guarda; después adjunta
                    el sustento de cada una. Si no te corresponde ninguna,
                    continúa sin marcar.
                </p>
            </header>

            <Form
                {...update.form(ruta)}
                options={{ preserveScroll: true }}
                className="grid gap-5"
            >
                {({ processing, errors }) => (
                    <>
                        <input type="hidden" name="revision" value={revision} />
                        {elegidas.map((tipo) => (
                            <input
                                key={tipo}
                                type="hidden"
                                name="bonificaciones[]"
                                value={tipo}
                            />
                        ))}

                        {ofrecidas.map(({ tipo, etiqueta, explicacion }) => {
                            const id = `bonificacion-${tipo}`;
                            const marcada = elegidas.includes(tipo);
                            const conArchivos = sustentos.some(
                                (sustento) => sustento.bonificacion === tipo,
                            );

                            return (
                                <div key={tipo} className="flex gap-3">
                                    <Checkbox
                                        id={id}
                                        checked={marcada}
                                        disabled={!editable}
                                        onCheckedChange={(valor) =>
                                            setElegidas((actuales) =>
                                                valor === true
                                                    ? [...actuales, tipo]
                                                    : actuales.filter(
                                                          (otra) =>
                                                              otra !== tipo,
                                                      ),
                                            )
                                        }
                                        aria-describedby={`${id}-explicacion`}
                                        className="mt-0.5 size-5"
                                    />
                                    <div className="grid gap-1">
                                        <label
                                            htmlFor={id}
                                            className="text-cuerpo leading-snug font-semibold"
                                        >
                                            {etiqueta}
                                        </label>
                                        <p
                                            id={`${id}-explicacion`}
                                            className="text-ayuda text-muted-foreground"
                                        >
                                            {explicacion}
                                        </p>
                                        {!marcada && conArchivos && (
                                            <p
                                                role="status"
                                                className="text-ayuda text-destructive"
                                            >
                                                Al guardar se quitarán sus
                                                archivos de tu expediente.
                                            </p>
                                        )}
                                    </div>
                                </div>
                            );
                        })}

                        <InputError
                            role="alert"
                            message={
                                errors['bonificaciones.0'] ??
                                errors['bonificaciones.1']
                            }
                        />

                        <div>
                            <Button
                                type="submit"
                                disabled={processing || !editable}
                            >
                                {processing && <Spinner />}
                                Guardar bonificaciones
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            {ofrecidas
                .filter(({ tipo }) => marcadas.includes(tipo))
                .map(({ tipo, etiqueta }) => (
                    <section
                        key={tipo}
                        aria-labelledby={`sustento-${tipo}`}
                        className="grid gap-3 border-t border-border pt-4"
                    >
                        <h4
                            id={`sustento-${tipo}`}
                            className="text-etiqueta font-semibold"
                        >
                            Sustento: {etiqueta}
                        </h4>
                        <SustentosDelDestino
                            ruta={ruta}
                            destino={{ bonificacion: tipo }}
                            sustentos={sustentos.filter(
                                (sustento) => sustento.bonificacion === tipo,
                            )}
                            limites={limites}
                            editable={editable}
                            etiqueta={`Adjuntar el sustento de «${etiqueta}» en PDF`}
                            sinSustentos="Aún no adjuntaste el sustento de esta bonificación."
                        />
                    </section>
                ))}
        </section>
    );
}
