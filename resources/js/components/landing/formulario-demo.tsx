import { Form } from '@inertiajs/react';
import type { HttpExceptionResponse } from '@inertiajs/core';
import { useState } from 'react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { politicaPrivacidad } from '@/routes';
import { store } from '@/routes/demo';

type Props = {
    marca: string;
    politicaVersion: string;
    conservacionMeses: number;
    correoContacto: string;
};

type Descripcion = {
    'aria-describedby'?: string;
    'aria-invalid'?: true;
};

const CAMPOS = [
    'nombre',
    'cargo',
    'municipalidad_declarada',
    'correo',
    'celular',
    'mensaje',
    'acepta_politica',
] as const;

const CLASE_AREA_DE_TEXTO =
    'flex min-h-28 w-full rounded-lg border border-input bg-background px-3 py-2.5 text-cuerpo outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 aria-invalid:border-destructive';

/**
 * Etiqueta visible, ayuda y error asociados al control; el error se anuncia al aparecer.
 */
function Campo({
    id,
    etiqueta,
    ayuda,
    error,
    className,
    children,
}: {
    id: string;
    etiqueta: string;
    ayuda?: string;
    error?: string;
    className?: string;
    children: (descripcion: Descripcion) => ReactNode;
}) {
    const descripcion = [ayuda && `${id}-ayuda`, error && `${id}-error`]
        .filter(Boolean)
        .join(' ');

    return (
        <div className={`grid content-start gap-1.5 ${className ?? ''}`}>
            <Label htmlFor={id}>{etiqueta}</Label>
            {children({
                'aria-describedby': descripcion || undefined,
                'aria-invalid': error ? true : undefined,
            })}
            {ayuda && (
                <p
                    id={`${id}-ayuda`}
                    className="text-ayuda text-muted-foreground"
                >
                    {ayuda}
                </p>
            )}
            <div aria-live="polite">
                <InputError id={`${id}-error`} message={error} />
            </div>
        </div>
    );
}

function enfocarPrimerError(errores: Record<string, string>): void {
    const primero = CAMPOS.find((campo) => campo in errores);

    if (primero) {
        document.getElementById(`demo-${primero}`)?.focus();
    }
}

/**
 * Mensaje del 429 del limitador `demo` (FR-018), con los minutos de espera.
 */
function mensajeDelLimite(respuesta: HttpExceptionResponse): string {
    const datos = respuesta.data;

    if (typeof datos === 'object' && typeof datos.message === 'string') {
        return datos.message;
    }

    if (typeof datos === 'string') {
        try {
            const json: unknown = JSON.parse(datos);

            if (
                typeof json === 'object' &&
                json !== null &&
                'message' in json &&
                typeof json.message === 'string'
            ) {
                return json.message;
            }
        } catch {
            // Sin JSON: se usa el texto general.
        }
    }

    return 'Se alcanzó el límite de solicitudes por hora. Espera unos minutos para enviar otra.';
}

/**
 * Formulario público de solicitud de demo (FR-017, FR-019, FR-022b). El anti-spam no usa
 * servicios de terceros: un campo trampa fuera de pantalla y oculto a lectores de pantalla,
 * y la marca firmada de la hora de carga que envía el servidor.
 */
export default function FormularioDemo({
    marca,
    politicaVersion,
    conservacionMeses,
    correoContacto,
}: Props) {
    const [limite, setLimite] = useState<string | null>(null);

    return (
        <Form
            {...store.form()}
            options={{ preserveScroll: true }}
            resetOnSuccess
            disableWhileProcessing
            onStart={() => setLimite(null)}
            onError={enfocarPrimerError}
            onHttpException={(respuesta) => {
                if (respuesta.status !== 429) {
                    return;
                }

                setLimite(mensajeDelLimite(respuesta));

                return false;
            }}
            className="grid gap-5 rounded-xl border border-border bg-card p-5 text-left text-foreground sm:p-8"
        >
            {({ processing, errors }) => (
                <>
                    <h3 className="text-titulo-tarjeta font-semibold">
                        Solicita tu demostración
                    </h3>

                    <div aria-live="polite">
                        {limite && (
                            <Alert variant="warning" role="alert">
                                <AlertDescription>{limite}</AlertDescription>
                            </Alert>
                        )}
                    </div>

                    <div className="grid gap-x-5 gap-y-[18px] sm:grid-cols-2">
                        <Campo
                            id="demo-nombre"
                            etiqueta="Nombre y apellidos"
                            error={errors.nombre}
                        >
                            {(descripcion) => (
                                <Input
                                    id="demo-nombre"
                                    name="nombre"
                                    required
                                    maxLength={150}
                                    autoComplete="name"
                                    {...descripcion}
                                />
                            )}
                        </Campo>

                        <Campo
                            id="demo-cargo"
                            etiqueta="Cargo"
                            error={errors.cargo}
                        >
                            {(descripcion) => (
                                <Input
                                    id="demo-cargo"
                                    name="cargo"
                                    required
                                    maxLength={100}
                                    autoComplete="organization-title"
                                    {...descripcion}
                                />
                            )}
                        </Campo>

                        <Campo
                            id="demo-municipalidad_declarada"
                            etiqueta="Municipalidad"
                            className="sm:col-span-2"
                            error={errors.municipalidad_declarada}
                        >
                            {(descripcion) => (
                                <Input
                                    id="demo-municipalidad_declarada"
                                    name="municipalidad_declarada"
                                    required
                                    maxLength={200}
                                    autoComplete="organization"
                                    {...descripcion}
                                />
                            )}
                        </Campo>

                        <Campo
                            id="demo-correo"
                            etiqueta="Correo"
                            ayuda="Te responderemos a este correo."
                            error={errors.correo}
                        >
                            {(descripcion) => (
                                <Input
                                    id="demo-correo"
                                    name="correo"
                                    type="email"
                                    required
                                    maxLength={255}
                                    autoComplete="email"
                                    {...descripcion}
                                />
                            )}
                        </Campo>

                        <Campo
                            id="demo-celular"
                            etiqueta="Celular (opcional)"
                            ayuda="9 dígitos, empieza con 9."
                            error={errors.celular}
                        >
                            {(descripcion) => (
                                <Input
                                    id="demo-celular"
                                    name="celular"
                                    type="text"
                                    inputMode="numeric"
                                    maxLength={9}
                                    autoComplete="tel-national"
                                    className="font-mono tracking-wide"
                                    {...descripcion}
                                />
                            )}
                        </Campo>

                        <Campo
                            id="demo-mensaje"
                            etiqueta="¿Qué necesitas?"
                            ayuda="Por ejemplo, cuántas convocatorias publican al año."
                            className="sm:col-span-2"
                            error={errors.mensaje}
                        >
                            {(descripcion) => (
                                <textarea
                                    id="demo-mensaje"
                                    name="mensaje"
                                    required
                                    maxLength={2000}
                                    rows={4}
                                    className={CLASE_AREA_DE_TEXTO}
                                    {...descripcion}
                                />
                            )}
                        </Campo>
                    </div>

                    {/* Trampa anti-spam: fuera de pantalla, fuera del orden de tabulación y oculta a lectores de pantalla. */}
                    <div
                        aria-hidden="true"
                        className="absolute -left-[10000px] h-px w-px overflow-hidden"
                    >
                        <label htmlFor="demo-sitio_web">Sitio web</label>
                        <input
                            id="demo-sitio_web"
                            name="sitio_web"
                            type="text"
                            tabIndex={-1}
                            autoComplete="off"
                            defaultValue=""
                        />
                    </div>
                    <input type="hidden" name="marca" value={marca} />

                    <div className="rounded-lg border border-border bg-background p-4">
                        <div className="flex items-start gap-3">
                            <Checkbox
                                id="demo-acepta_politica"
                                name="acepta_politica"
                                value="1"
                                aria-required="true"
                                className="mt-0.5 size-5"
                                aria-describedby={[
                                    'demo-conservacion',
                                    errors.acepta_politica &&
                                        'demo-acepta_politica-error',
                                ]
                                    .filter(Boolean)
                                    .join(' ')}
                                aria-invalid={
                                    errors.acepta_politica ? true : undefined
                                }
                            />
                            <Label
                                htmlFor="demo-acepta_politica"
                                className="block text-cuerpo font-normal"
                            >
                                Acepto la{' '}
                                <a
                                    href={politicaPrivacidad.url()}
                                    target="_blank"
                                    rel="noopener"
                                    className="font-semibold text-primary underline underline-offset-4 focus-visible:rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                                >
                                    política de privacidad
                                    <span className="sr-only">
                                        {' '}
                                        (se abre en una pestaña nueva)
                                    </span>
                                </a>{' '}
                                (versión{' '}
                                <span className="font-mono">
                                    {politicaVersion}
                                </span>
                                ) y el uso de mis datos para responder a esta
                                solicitud.
                            </Label>
                        </div>
                        <p
                            id="demo-conservacion"
                            className="mt-2 text-ayuda text-muted-foreground"
                        >
                            Guardamos tus datos de contacto {conservacionMeses}{' '}
                            meses y luego se borran automáticamente. Si quieres
                            que los borremos antes, escríbenos a{' '}
                            <a
                                href={`mailto:${correoContacto}`}
                                className="font-semibold break-all text-primary underline underline-offset-4 focus-visible:rounded-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                            >
                                {correoContacto}
                            </a>
                            .
                        </p>
                        <div aria-live="polite" className="mt-2">
                            <InputError
                                id="demo-acepta_politica-error"
                                message={errors.acepta_politica}
                            />
                        </div>
                    </div>

                    <div className="flex justify-end">
                        <Button
                            type="submit"
                            className="h-11 w-full rounded-full px-6 font-semibold sm:w-auto"
                        >
                            {processing && <Spinner />}
                            Enviar solicitud
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
