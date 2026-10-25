// Components
import { Form, Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <>
            <Head title="Verificación de correo electrónico" />

            {status === 'verification-link-sent' && (
                <Alert variant="warning" role="status" className="mb-4">
                    <AlertDescription className="text-warning">
                        Te enviamos un nuevo enlace de verificación al correo
                        electrónico que indicaste al registrarte.
                    </AlertDescription>
                </Alert>
            )}

            <Form {...send.form()} className="space-y-6 text-center">
                {({ processing }) => (
                    <>
                        <Button disabled={processing} variant="secondary">
                            {processing && <Spinner />}
                            Reenviar correo de verificación
                        </Button>

                        <TextLink
                            href={logout()}
                            className="mx-auto block text-sm"
                        >
                            Cerrar sesión
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Verificación de correo electrónico',
    description:
        'Verifica tu correo electrónico con el enlace que te acabamos de enviar.',
};
