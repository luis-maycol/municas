import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';

/**
 * Misma página para un recurso inexistente y para uno de otra municipalidad (FR-015):
 * no revela cuál de los dos casos ocurrió.
 */
export default function NoEncontrado() {
    return (
        <>
            <Head title="Página no encontrada" />

            <main className="flex min-h-screen flex-col items-center justify-center gap-6 bg-background p-6 text-center text-foreground">
                <p className="text-ayuda font-medium text-muted-foreground">
                    Error 404
                </p>
                <h1 className="text-titulo-pagina font-bold">
                    No encontramos lo que busca
                </h1>
                <p className="max-w-md text-muted-foreground">
                    La página no existe o no está disponible para esta cuenta.
                    Conviene revisar la dirección o volver al inicio.
                </p>
                <Button asChild>
                    <Link href={home()}>Volver al inicio</Link>
                </Button>
            </main>
        </>
    );
}
