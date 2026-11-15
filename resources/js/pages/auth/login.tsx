import { Form, Head, usePage } from '@inertiajs/react';
import { LockKeyhole } from 'lucide-react';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';
import PasskeyVerify from '@/components/passkey-verify';

type Props = {
    status?: string;
    canResetPassword: boolean;
    registroAbierto: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    return (
        <>
            <Head title="Iniciar sesión" />

            {status && (
                <Alert variant="warning" role="status">
                    <AlertDescription className="text-warning">
                        {status}
                    </AlertDescription>
                </Alert>
            )}

            <div>
                <PasskeyVerify fondo="tarjeta" />
                <Form
                    {...store.form()}
                    resetOnSuccess={['password']}
                    className="flex flex-col gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-6">
                                <div className="grid gap-2">
                                    <Label htmlFor="email">
                                        Correo electrónico
                                    </Label>
                                    <Input
                                        id="email"
                                        type="email"
                                        name="email"
                                        required
                                        autoFocus
                                        tabIndex={1}
                                        autoComplete="email"
                                        placeholder="correo@ejemplo.pe"
                                        className="h-12"
                                    />
                                    <InputError message={errors.email} />
                                </div>

                                <div className="grid gap-2">
                                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <Label htmlFor="password">
                                            Contraseña
                                        </Label>
                                        {canResetPassword && (
                                            <TextLink
                                                href={request()}
                                                className="ml-auto text-celda"
                                                tabIndex={5}
                                            >
                                                Olvidé mi contraseña
                                            </TextLink>
                                        )}
                                    </div>
                                    <PasswordInput
                                        id="password"
                                        name="password"
                                        required
                                        tabIndex={2}
                                        autoComplete="current-password"
                                        placeholder="Contraseña"
                                        className="h-12"
                                    />
                                    <InputError message={errors.password} />
                                </div>

                                <div className="flex items-center space-x-3">
                                    <Checkbox
                                        id="remember"
                                        name="remember"
                                        tabIndex={3}
                                    />
                                    <Label htmlFor="remember">Recordarme</Label>
                                </div>

                                <Button
                                    type="submit"
                                    className="mt-2 h-12 w-full shadow-boton-primario"
                                    tabIndex={4}
                                    disabled={processing}
                                    data-test="login-button"
                                >
                                    {processing && <Spinner />}
                                    Iniciar sesión
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>

            <p className="text-center text-ayuda text-balance text-muted-foreground">
                <LockKeyhole
                    aria-hidden="true"
                    className="mr-1.5 inline size-3.5 align-[-0.125em]"
                />
                Conexión cifrada · el personal confirma con doble factor
            </p>
        </>
    );
}

/**
 * Bajo la tarjeta: registro del postulante y aviso para el personal. Con el registro cerrado
 * no se ofrece «Crear cuenta» (spec 003, FR-038a).
 */
function PieDelLogin() {
    const { registroAbierto } = usePage<Props>().props;

    return (
        <div className="flex flex-col gap-2 text-center">
            {registroAbierto && (
                <p className="text-cuerpo text-muted-foreground">
                    ¿Sin cuenta de postulante?{' '}
                    <TextLink href={register()} tabIndex={5}>
                        Crear cuenta
                    </TextLink>
                </p>
            )}
            <p className="text-ayuda text-muted-foreground">
                El personal municipal entra por invitación.
            </p>
        </div>
    );
}

Login.layout = {
    title: 'Iniciar sesión',
    description: 'Correo electrónico y contraseña de la cuenta',
    saludo: 'Hola de nuevo',
    pie: <PieDelLogin />,
};
