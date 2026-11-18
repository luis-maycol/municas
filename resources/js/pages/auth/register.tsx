import { Form, Head } from '@inertiajs/react';
import type { ComponentProps, ReactNode } from 'react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { politicaPrivacidad } from '@/routes';
import { store } from '@/routes/register';

type Props = {
    passwordRules: string;
    politicaVersion: string;
    avisoDatosFicticios: boolean;
};

type CampoProps = {
    id: string;
    etiqueta: string;
    ayuda?: string;
    error?: string;
    children: (descripcion: {
        'aria-describedby'?: string;
        'aria-invalid'?: true;
    }) => ReactNode;
};

/**
 * Etiqueta visible, ayuda y error asociados al control con `aria-describedby`; el error se
 * anuncia al aparecer (WCAG 2.1 AA, docs/design.md).
 */
function Campo({ id, etiqueta, ayuda, error, children }: CampoProps) {
    const descripcion = [ayuda && `${id}-ayuda`, error && `${id}-error`]
        .filter(Boolean)
        .join(' ');

    return (
        <div className="grid content-start gap-1.5">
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

function CampoNumerico(props: ComponentProps<typeof Input>) {
    return (
        <Input
            type="text"
            inputMode="numeric"
            className="font-mono tracking-wide"
            {...props}
        />
    );
}

/**
 * Lleva el foco al primer campo con error, en el orden del formulario, para quien usa
 * teclado o lector de pantalla.
 */
function enfocarPrimerError(errores: Record<string, string>): void {
    const primero = [
        'dni',
        'fecha_nacimiento',
        'nombres',
        'celular',
        'email',
        'password',
        'password_confirmation',
        'acepta_politica',
    ].find((campo) => campo in errores);

    if (primero) {
        document.getElementById(primero)?.focus();
    }
}

export default function Register({
    passwordRules,
    politicaVersion,
    avisoDatosFicticios,
}: Props) {
    return (
        <>
            <Head title="Crear cuenta" />

            <h1 className="mb-2 text-titulo-pagina font-bold tracking-tight">
                Crea tu cuenta de postulante
            </h1>
            <p className="mb-7 max-w-[560px] text-cuerpo text-muted-foreground">
                Con una sola cuenta puedes postular a convocatorias de cualquier
                municipalidad. Tus datos personales se registran una vez.
            </p>

            {avisoDatosFicticios && (
                <Alert variant="warning" role="note" className="mb-7">
                    <AlertDescription>
                        Registro abierto solo para una demostración: usa solo
                        datos ficticios, no los tuyos ni los de otra persona.
                    </AlertDescription>
                </Alert>
            )}

            <Form
                {...store.form()}
                resetOnSuccess={['password', 'password_confirmation']}
                onError={enfocarPrimerError}
                disableWhileProcessing
                className="rounded-xl border border-border bg-card p-5 sm:p-8"
            >
                {({ processing, errors }) => (
                    <>
                        <h2 className="mb-1 text-titulo-tarjeta font-semibold">
                            Datos personales
                        </h2>
                        <p className="mb-5 text-ayuda text-muted-foreground">
                            El DNI, los nombres y la fecha de nacimiento no se
                            podrán modificar desde tu perfil. Verifica que
                            coincidan con tu documento.
                        </p>

                        <div className="grid gap-x-5 gap-y-[18px] sm:grid-cols-2">
                            <Campo
                                id="dni"
                                etiqueta="DNI"
                                ayuda="8 dígitos."
                                error={errors.dni}
                            >
                                {(descripcion) => (
                                    <CampoNumerico
                                        id="dni"
                                        name="dni"
                                        required
                                        autoFocus
                                        maxLength={8}
                                        autoComplete="off"
                                        {...descripcion}
                                    />
                                )}
                            </Campo>

                            <Campo
                                id="fecha_nacimiento"
                                etiqueta="Fecha de nacimiento"
                                ayuda="Debes tener entre 18 y 100 años."
                                error={errors.fecha_nacimiento}
                            >
                                {(descripcion) => (
                                    <Input
                                        id="fecha_nacimiento"
                                        name="fecha_nacimiento"
                                        type="date"
                                        required
                                        autoComplete="bday"
                                        {...descripcion}
                                    />
                                )}
                            </Campo>

                            <div className="sm:col-span-2">
                                <Campo
                                    id="nombres"
                                    etiqueta="Nombres y apellidos"
                                    error={errors.nombres}
                                >
                                    {(descripcion) => (
                                        <Input
                                            id="nombres"
                                            name="nombres"
                                            type="text"
                                            required
                                            maxLength={150}
                                            autoComplete="name"
                                            {...descripcion}
                                        />
                                    )}
                                </Campo>
                            </div>

                            <Campo
                                id="celular"
                                etiqueta="Celular"
                                ayuda="9 dígitos, empieza con 9."
                                error={errors.celular}
                            >
                                {(descripcion) => (
                                    <CampoNumerico
                                        id="celular"
                                        name="celular"
                                        required
                                        maxLength={9}
                                        autoComplete="tel-national"
                                        {...descripcion}
                                    />
                                )}
                            </Campo>

                            <Campo
                                id="email"
                                etiqueta="Correo electrónico"
                                ayuda="Te enviaremos un enlace para verificarlo."
                                error={errors.email}
                            >
                                {(descripcion) => (
                                    <Input
                                        id="email"
                                        name="email"
                                        type="email"
                                        required
                                        autoComplete="email"
                                        {...descripcion}
                                    />
                                )}
                            </Campo>
                        </div>

                        <hr className="my-6 border-border" />

                        <h2 className="mb-4 text-titulo-tarjeta font-semibold">
                            Acceso
                        </h2>

                        <div className="grid gap-x-5 gap-y-[18px] sm:grid-cols-2">
                            <Campo
                                id="password"
                                etiqueta="Contraseña"
                                ayuda="Mínimo 12 caracteres."
                                error={errors.password}
                            >
                                {(descripcion) => (
                                    <PasswordInput
                                        id="password"
                                        name="password"
                                        required
                                        autoComplete="new-password"
                                        passwordrules={passwordRules}
                                        {...descripcion}
                                    />
                                )}
                            </Campo>

                            <Campo
                                id="password_confirmation"
                                etiqueta="Confirmar contraseña"
                                error={errors.password_confirmation}
                            >
                                {(descripcion) => (
                                    <PasswordInput
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        required
                                        autoComplete="new-password"
                                        passwordrules={passwordRules}
                                        {...descripcion}
                                    />
                                )}
                            </Campo>
                        </div>

                        <div className="mt-7 mb-6 rounded-lg border border-border bg-background p-4">
                            <div className="flex items-start gap-3">
                                <Checkbox
                                    id="acepta_politica"
                                    name="acepta_politica"
                                    value="1"
                                    aria-required="true"
                                    className="mt-0.5 size-5"
                                    aria-describedby={
                                        errors.acepta_politica
                                            ? 'acepta_politica-error'
                                            : undefined
                                    }
                                    aria-invalid={
                                        errors.acepta_politica
                                            ? true
                                            : undefined
                                    }
                                />
                                <Label
                                    htmlFor="acepta_politica"
                                    className="block text-cuerpo font-normal"
                                >
                                    He leído y acepto la{' '}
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
                                    ) y autorizo el tratamiento de mis datos
                                    personales para gestionar mis postulaciones.{' '}
                                    <span className="text-muted-foreground">
                                        Sin esta aceptación no se puede crear la
                                        cuenta.
                                    </span>
                                </Label>
                            </div>
                            <div aria-live="polite" className="mt-2">
                                <InputError
                                    id="acepta_politica-error"
                                    message={errors.acepta_politica}
                                />
                            </div>
                        </div>

                        <div className="flex justify-end">
                            <Button
                                type="submit"
                                className="w-full font-semibold sm:w-auto"
                                data-test="register-user-button"
                            >
                                {processing && <Spinner />}
                                Crear cuenta
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}
