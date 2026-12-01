import { Form, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { PASOS } from '@/lib/pasos-del-asistente';
import type { Faltante } from '@/lib/pasos-del-asistente';
import { show } from '@/routes/postulacion';
import { store as enviar } from '@/routes/postulacion/envios';
import type {
    PerfilDelAsistente,
    PostulacionDelAsistente,
    PuestoDelAsistente,
    RutaDeLaConvocatoria,
} from '@/types/postulacion';

const ETIQUETAS = Object.fromEntries(
    PASOS.map(({ paso, etiqueta }) => [paso, etiqueta]),
);

/**
 * Paso «Revisión» (FR-012, FR-019, FR-038): resumen de lo que se enviará y lista de lo que falta,
 * cada cosa con un enlace al paso donde se corrige. El envío manda la revisión revisada y lo que
 * el postulante marcó en «Declaraciones», con la huella que se le mostró; el servidor la compara
 * con la vigente (R-89). La hora la pone la base de datos (R-84).
 */
export default function PasoRevision({
    ruta,
    postulacion,
    puesto,
    perfil,
    faltantes,
    puedePostular,
}: {
    ruta: RutaDeLaConvocatoria;
    postulacion: PostulacionDelAsistente;
    puesto: PuestoDelAsistente | undefined;
    perfil: PerfilDelAsistente;
    faltantes: Faltante[];
    puedePostular: boolean;
}) {
    const completa = faltantes.length === 0;
    const declaraciones = postulacion.borrador.declaraciones;
    const consentimiento = declaraciones.some(
        ({ tipo }) => tipo === 'consentimiento_datos',
    );

    return (
        <div className="grid gap-5">
            <dl className="grid gap-4 rounded-xl border border-border bg-card p-5 sm:grid-cols-2">
                <div className="grid gap-0.5">
                    <dt className="text-ayuda text-muted-foreground">Puesto</dt>
                    <dd className="text-cuerpo font-semibold">
                        {puesto?.cargo ?? 'Sin elegir'}
                    </dd>
                </div>
                <div className="grid gap-0.5">
                    <dt className="text-ayuda text-muted-foreground">
                        Postulante
                    </dt>
                    <dd className="text-cuerpo font-semibold">
                        {perfil.nombres ?? 'Sin registrar'}
                    </dd>
                </div>
            </dl>

            <section aria-labelledby="faltantes" className="grid gap-2">
                <h3 id="faltantes" className="text-etiqueta font-semibold">
                    {completa
                        ? 'Tu postulación está completa'
                        : `Te falta completar ${faltantes.length === 1 ? '1 punto' : `${faltantes.length} puntos`}`}
                </h3>
                {completa ? (
                    <p className="text-cuerpo text-muted-foreground">
                        Revisa que todo esté bien antes de enviarla.
                    </p>
                ) : (
                    <ul className="grid gap-2">
                        {faltantes.map((faltante, indice) => (
                            <li
                                key={indice}
                                className="flex flex-wrap items-baseline justify-between gap-2 rounded-lg border border-border bg-card px-4 py-3 text-cuerpo"
                            >
                                <span>{faltante.mensaje}</span>
                                <Link
                                    href={show(ruta, {
                                        query: { paso: faltante.paso },
                                    })}
                                    className="font-semibold text-primary underline underline-offset-4"
                                >
                                    Ir a {ETIQUETAS[faltante.paso]}
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <Form {...enviar.form(ruta)} className="grid gap-3">
                {({ processing }) => (
                    <>
                        <input
                            type="hidden"
                            name="revision"
                            value={postulacion.revision}
                        />
                        {declaraciones.map((declaracion, indice) => (
                            <div
                                key={`${declaracion.tipo}:${declaracion.referencia}`}
                                hidden
                            >
                                <input
                                    type="hidden"
                                    name={`aceptaciones[${indice}][tipo]`}
                                    value={declaracion.tipo}
                                />
                                <input
                                    type="hidden"
                                    name={`aceptaciones[${indice}][referencia]`}
                                    value={declaracion.referencia}
                                />
                                <input
                                    type="hidden"
                                    name={`aceptaciones[${indice}][sha256]`}
                                    value={declaracion.sha256}
                                />
                            </div>
                        ))}
                        <input
                            type="hidden"
                            name="consentimiento"
                            value={consentimiento ? '1' : '0'}
                        />
                        <p className="text-ayuda text-muted-foreground">
                            Al enviar, la hora del envío la registra el
                            servidor. Hasta el cierre podrás corregir y volver a
                            enviar.
                        </p>
                        <div>
                            <Button
                                type="submit"
                                size="lg"
                                disabled={
                                    processing || !completa || !puedePostular
                                }
                            >
                                {processing && <Spinner />}
                                Enviar postulación
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </div>
    );
}
