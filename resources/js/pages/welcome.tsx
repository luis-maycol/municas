import { Head, Link } from '@inertiajs/react';
import LogoMuniCAS from '@/components/logo-municas';
import { login, register } from '@/routes';

export default function Welcome() {
    return (
        <>
            <Head title="MuniCAS" />
            <main className="flex min-h-screen flex-col items-center justify-center gap-6 bg-background p-6 text-center text-foreground">
                <h1>
                    <LogoMuniCAS tamano="grande" />
                </h1>
                <p className="max-w-md text-muted-foreground">
                    Convocatorias CAS municipales, sin papel y desde cualquier
                    dispositivo.
                </p>
                <nav className="flex flex-col gap-3 sm:flex-row">
                    <Link
                        href={login()}
                        className="inline-flex min-h-11 items-center rounded-lg bg-primary px-5 text-etiqueta font-semibold text-primary-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        Iniciar sesión
                    </Link>
                    <Link
                        href={register()}
                        className="inline-flex min-h-11 items-center rounded-lg border border-input px-5 text-etiqueta font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        Crear cuenta de postulante
                    </Link>
                </nav>
            </main>
        </>
    );
}
