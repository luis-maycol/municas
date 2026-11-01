import { Form, Head } from '@inertiajs/react';
import { CircleAlert } from 'lucide-react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/invitaciones';

type Props = {
    token: string;
    invitacion: {
        nombre: string;
        email: string;
        rol: string;
        razon_social: string | null;
    } | null;
    error: string | null;
};

export default function AceptarInvitacion({ token, invitacion, error }: Props) {
    return (
        <>
            <Head title="Activar cuenta" />

            {invitacion === null ? (
                <Alert variant="destructive">
                    <CircleAlert aria-hidden="true" />
                    <AlertDescription>
                        {error ?? 'Invitación inválida, usada o vencida.'}
                    </AlertDescription>
                </Alert>
            ) : (
                <Form
                    {...store.form(token)}
                    resetOnSuccess={['password', 'password_confirmation']}
                    className="flex flex-col gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            {errors.invitacion && (
                                <Alert variant="destructive">
                                    <CircleAlert aria-hidden="true" />
                                    <AlertDescription>
                                        {errors.invitacion}
                                    </AlertDescription>
                                </Alert>
                            )}

                            <dl className="grid gap-1 rounded-lg border border-border bg-card p-4 text-celda">
                                {invitacion.razon_social && (
                                    <div className="flex flex-wrap gap-x-2">
                                        <dt className="text-muted-foreground">
                                            Municipalidad
                                        </dt>
                                        <dd className="font-medium">
                                            {invitacion.razon_social}
                                        </dd>
                                    </div>
                                )}
                                <div className="flex flex-wrap gap-x-2">
                                    <dt className="text-muted-foreground">
                                        Rol
                                    </dt>
                                    <dd className="font-medium">
                                        {invitacion.rol}
                                    </dd>
                                </div>
                            </dl>

                            <div className="grid gap-2">
                                <Label htmlFor="correo">
                                    Correo (definido en la invitación)
                                </Label>
                                <Input
                                    id="correo"
                                    type="email"
                                    value={invitacion.email}
                                    readOnly
                                    className="bg-muted text-muted-foreground"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="nombre">Nombre completo</Label>
                                <Input
                                    id="nombre"
                                    value={invitacion.nombre}
                                    readOnly
                                    className="bg-muted text-muted-foreground"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">Contraseña</Label>
                                <PasswordInput
                                    id="password"
                                    name="password"
                                    autoComplete="new-password"
                                    autoFocus
                                    required
                                    minLength={12}
                                    aria-invalid={
                                        errors.password ? true : undefined
                                    }
                                    aria-describedby={
                                        errors.password
                                            ? 'password-error'
                                            : 'password-ayuda'
                                    }
                                />
                                <p
                                    id="password-ayuda"
                                    className="text-ayuda text-muted-foreground"
                                >
                                    Mínimo 12 caracteres. Después deberás
                                    activar la verificación en dos pasos.
                                </p>
                                <InputError
                                    id="password-error"
                                    role="alert"
                                    message={errors.password}
                                    className="text-destructive"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">
                                    Confirmar contraseña
                                </Label>
                                <PasswordInput
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    autoComplete="new-password"
                                    required
                                    minLength={12}
                                    aria-invalid={
                                        errors.password_confirmation
                                            ? true
                                            : undefined
                                    }
                                    aria-describedby={
                                        errors.password_confirmation
                                            ? 'password-confirmation-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="password-confirmation-error"
                                    role="alert"
                                    message={errors.password_confirmation}
                                    className="text-destructive"
                                />
                            </div>

                            <Button
                                type="submit"
                                className="w-full"
                                disabled={processing}
                            >
                                {processing && <Spinner />}
                                Activar cuenta
                            </Button>

                            <p className="text-ayuda text-muted-foreground">
                                Este enlace se puede usar una sola vez. Si la
                                invitación no se esperaba, el mensaje se puede
                                ignorar.
                            </p>
                        </>
                    )}
                </Form>
            )}
        </>
    );
}

AceptarInvitacion.layout = {
    title: 'Activar cuenta',
    description: 'Invitación al equipo de selección de una municipalidad.',
};
