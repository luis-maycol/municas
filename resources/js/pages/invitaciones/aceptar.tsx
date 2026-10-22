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
    invitacion: { nombre: string; email: string } | null;
    error: string | null;
};

export default function AceptarInvitacion({ token, invitacion, error }: Props) {
    return (
        <>
            <Head title="Activar cuenta" />

            {invitacion === null ? (
                <Alert className="border-destructive bg-card text-destructive">
                    <CircleAlert aria-hidden="true" />
                    <AlertDescription className="text-destructive">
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
                                <Alert className="border-destructive bg-card text-destructive">
                                    <CircleAlert aria-hidden="true" />
                                    <AlertDescription className="text-destructive">
                                        {errors.invitacion}
                                    </AlertDescription>
                                </Alert>
                            )}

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
                                    className="text-sm text-muted-foreground"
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

                            <p className="text-sm text-muted-foreground">
                                Este enlace se puede usar una sola vez. Si no lo
                                solicitaste, ignora el mensaje.
                            </p>
                        </>
                    )}
                </Form>
            )}
        </>
    );
}

AceptarInvitacion.layout = {
    title: 'Activa tu cuenta',
    description:
        'Te invitaron a unirte al equipo de selección de una municipalidad.',
};
