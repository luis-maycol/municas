import { Form } from '@inertiajs/react';
import { ExternalLink, Info } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Spinner } from '@/components/ui/spinner';
import type { DeclaracionMarcada } from '@/lib/pasos-del-asistente';
import { show as verDocumento } from '@/routes/portal/documentos';
import { update } from '@/routes/postulacion/declaraciones';
import type {
    FormatoDeLaConvocatoria,
    PostulacionDelAsistente,
    RutaDeLaConvocatoria,
    TextoLegalDelAsistente,
} from '@/types/postulacion';

type Casilla = DeclaracionMarcada & { titulo: string };

function claveDe({ tipo, referencia }: DeclaracionMarcada): string {
    return `${tipo}:${referencia}`;
}

/**
 * Una casilla con su etiqueta y, debajo, lo que se acepta: el texto completo o el enlace al
 * formato. La casilla describe su contenido con `aria-describedby`.
 */
function Declaracion({
    casilla,
    marcada,
    alCambiar,
    editable,
    error,
    children,
}: {
    casilla: Casilla;
    marcada: boolean;
    alCambiar: (marcada: boolean) => void;
    editable: boolean;
    error?: string;
    children: React.ReactNode;
}) {
    const id = `declaracion-${casilla.tipo}-${casilla.referencia}`;

    return (
        <article className="grid gap-3 rounded-xl border border-border bg-card p-5 sm:p-6">
            <h4 className="text-etiqueta font-semibold">{casilla.titulo}</h4>
            <div id={`${id}-contenido`}>{children}</div>
            <div className="flex items-start gap-3">
                <Checkbox
                    id={id}
                    checked={marcada}
                    onCheckedChange={(valor) => alCambiar(valor === true)}
                    disabled={!editable}
                    aria-describedby={`${id}-contenido${error ? ` ${id}-error` : ''}`}
                    aria-invalid={error ? true : undefined}
                    className="mt-0.5 size-5"
                />
                <label
                    htmlFor={id}
                    className="text-cuerpo leading-snug font-semibold"
                >
                    {casilla.tipo === 'consentimiento_datos'
                        ? 'Autorizo el tratamiento de mis datos personales'
                        : 'He leído y acepto esta declaración jurada'}
                </label>
            </div>
            <InputError id={`${id}-error`} role="alert" message={error} />
        </article>
    );
}

/**
 * Paso «Declaraciones» (FR-019, FR-020, FR-023, R-89): las cuatro declaraciones juradas de ley con
 * su texto completo, cada formato de la convocatoria con su enlace y, al final, el consentimiento
 * de datos. Ninguna casilla viene marcada por el sistema: solo se recuerdan las que el postulante
 * ya marcó, y solo si el texto no cambió desde entonces. Guardar solo marca el borrador; la
 * aceptación se registra al enviar.
 */
export default function PasoDeclaraciones({
    ruta,
    postulacion,
    textos,
    formatos,
    editable,
}: {
    ruta: RutaDeLaConvocatoria;
    postulacion: PostulacionDelAsistente;
    textos: TextoLegalDelAsistente[];
    formatos: FormatoDeLaConvocatoria[];
    editable: boolean;
}) {
    const leyes = textos.filter(({ tipo }) => tipo === 'declaracion_ley');
    const consentimientos = textos.filter(
        ({ tipo }) => tipo === 'consentimiento_datos',
    );
    const casillas: Casilla[] = [
        ...leyes.map(({ tipo, id, sha256, titulo }) => ({
            tipo,
            referencia: id,
            sha256,
            titulo,
        })),
        ...formatos.map(({ id, sha256, nombre }) => ({
            tipo: 'formato_convocatoria',
            referencia: id,
            sha256,
            titulo: nombre,
        })),
        ...consentimientos.map(({ tipo, id, sha256, titulo }) => ({
            tipo,
            referencia: id,
            sha256,
            titulo,
        })),
    ];
    const vigentes = new Set(
        postulacion.borrador.declaraciones
            .filter((marcada) =>
                casillas.some(
                    (casilla) =>
                        claveDe(casilla) === claveDe(marcada) &&
                        casilla.sha256 === marcada.sha256,
                ),
            )
            .map(claveDe),
    );
    const [marcadas, setMarcadas] = useState<Set<string>>(vigentes);
    const elegidas = casillas.filter((casilla) =>
        marcadas.has(claveDe(casilla)),
    );

    function cambiar(casilla: Casilla, marcada: boolean) {
        setMarcadas((anteriores) => {
            const siguientes = new Set(anteriores);

            if (marcada) {
                siguientes.add(claveDe(casilla));
            } else {
                siguientes.delete(claveDe(casilla));
            }

            return siguientes;
        });
    }

    const textoDe = (referencia: number) =>
        textos.find(({ id }) => id === referencia)?.contenido ?? '';

    return (
        <Form
            {...update.form(ruta)}
            options={{ preserveScroll: true }}
            className="grid gap-5"
        >
            {({ processing, errors }) => {
                const errorDe = (casilla: Casilla) => {
                    const indice = elegidas.findIndex(
                        (elegida) => claveDe(elegida) === claveDe(casilla),
                    );

                    return indice === -1
                        ? undefined
                        : (errors as Record<string, string | undefined>)[
                              `declaraciones.${indice}`
                          ];
                };
                const renderizar = (casilla: Casilla) => (
                    <Declaracion
                        key={claveDe(casilla)}
                        casilla={casilla}
                        marcada={marcadas.has(claveDe(casilla))}
                        alCambiar={(marcada) => cambiar(casilla, marcada)}
                        editable={editable}
                        error={errorDe(casilla)}
                    >
                        {casilla.tipo === 'formato_convocatoria' ? (
                            <p className="text-cuerpo text-muted-foreground">
                                Formato de declaración jurada de la
                                convocatoria.{' '}
                                <a
                                    href={verDocumento.url([
                                        ...ruta,
                                        casilla.referencia,
                                    ])}
                                    target="_blank"
                                    rel="noopener"
                                    className="inline-flex items-center gap-1 font-semibold text-primary underline underline-offset-4"
                                >
                                    Ver «{casilla.titulo}»
                                    <ExternalLink
                                        aria-hidden="true"
                                        className="size-4"
                                    />
                                    <span className="sr-only">
                                        (se abre en otra pestaña)
                                    </span>
                                </a>
                            </p>
                        ) : (
                            <div className="max-h-72 overflow-y-auto rounded-lg bg-muted p-4 text-cuerpo whitespace-pre-line">
                                {textoDe(casilla.referencia)}
                            </div>
                        )}
                    </Declaracion>
                );

                return (
                    <>
                        <Alert className="border-transparent bg-primary-soft text-primary">
                            <Info aria-hidden="true" />
                            <AlertTitle>
                                Tu aceptación tiene valor de declaración jurada
                            </AlertTitle>
                            <AlertDescription className="text-foreground">
                                Lee cada texto y marca su casilla. Al enviar tu
                                postulación, cada aceptación se registra con la
                                hora del servidor, tu dirección IP y la huella
                                del texto que aceptaste. Esta versión no usa la
                                firma digital oficial.
                            </AlertDescription>
                        </Alert>

                        <input
                            type="hidden"
                            name="revision"
                            value={postulacion.revision}
                        />
                        {elegidas.map((casilla, indice) => (
                            <div key={claveDe(casilla)} hidden>
                                <input
                                    type="hidden"
                                    name={`declaraciones[${indice}][tipo]`}
                                    value={casilla.tipo}
                                />
                                <input
                                    type="hidden"
                                    name={`declaraciones[${indice}][referencia]`}
                                    value={casilla.referencia}
                                />
                                <input
                                    type="hidden"
                                    name={`declaraciones[${indice}][sha256]`}
                                    value={casilla.sha256}
                                />
                            </div>
                        ))}

                        <section
                            aria-labelledby="declaraciones-de-ley"
                            className="grid gap-4"
                        >
                            <h3
                                id="declaraciones-de-ley"
                                className="text-etiqueta font-semibold"
                            >
                                Declaraciones juradas
                            </h3>
                            {casillas
                                .filter(
                                    ({ tipo }) =>
                                        tipo !== 'consentimiento_datos',
                                )
                                .map(renderizar)}
                        </section>

                        <section
                            aria-labelledby="consentimiento"
                            className="grid gap-4"
                        >
                            <h3
                                id="consentimiento"
                                className="text-etiqueta font-semibold"
                            >
                                Tratamiento de tus datos personales
                            </h3>
                            {casillas
                                .filter(
                                    ({ tipo }) =>
                                        tipo === 'consentimiento_datos',
                                )
                                .map(renderizar)}
                        </section>

                        <p className="text-ayuda text-muted-foreground">
                            Marcaste {elegidas.length} de {casillas.length}.
                            Todas son obligatorias para enviar tu postulación.
                        </p>
                        <div>
                            <Button
                                type="submit"
                                disabled={processing || !editable}
                            >
                                {processing && <Spinner />}
                                Guardar y continuar
                            </Button>
                        </div>
                    </>
                );
            }}
        </Form>
    );
}
