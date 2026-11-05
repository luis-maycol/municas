import { Head } from '@inertiajs/react';
import PaginaDeError from '@/components/pagina-de-error';
import type { DatosDePaginaDeError } from '@/components/pagina-de-error';

/**
 * Misma página para un recurso inexistente y para uno de otra municipalidad (FR-015):
 * no revela cuál de los dos casos ocurrió.
 */
export default function NoEncontrado({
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
