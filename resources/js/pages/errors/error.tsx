import { Head } from '@inertiajs/react';
import PaginaDeError from '@/components/pagina-de-error';
import type { DatosDePaginaDeError } from '@/components/pagina-de-error';

/**
 * 403, 419, 429, 500 y 503 con el diseño de MuniCAS (`App\Http\Responses\PaginaDeError`).
 */
export default function ErrorGeneral({
    paginaDeError,
}: {
    paginaDeError: DatosDePaginaDeError;
}) {
    return (
        <>
            <Head title={paginaDeError.titulo} />
            <PaginaDeError paginaDeError={paginaDeError} />
        </>
    );
}
