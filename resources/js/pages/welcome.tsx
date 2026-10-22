import { Head, Link } from '@inertiajs/react';
import { login, register } from '@/routes';

export default function Welcome() {
    return (
        <>
            <Head title="MuniCAS" />
            <main className="flex min-h-screen flex-col items-center justify-center gap-6 bg-background p-6 text-center text-foreground">
                <h1 className="text-3xl font-semibold">MuniCAS</h1>
                <p className="max-w-md text-muted-foreground">
                    Convocatorias CAS de tu municipalidad, sin papel y desde
                    cualquier dispositivo.
                </p>
                <nav className="flex flex-col gap-3 sm:flex-row">
                    <Link
                        href={login()}
                        className="rounded-md bg-primary px-5 py-2 text-sm font-medium text-primary-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        Iniciar sesión
                    </Link>
                    <Link
                        href={register()}
                        className="rounded-md border border-input px-5 py-2 text-sm font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        Crear cuenta de postulante
                    </Link>
                </nav>
            </main>
        </>
    );
}
