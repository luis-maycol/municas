import type { ReactNode } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import DialogoDeAccion from '@/components/dialogo-de-accion';

// El portal de Radix no se pinta en el servidor: se reemplaza el diálogo por contenedores
// simples para ver su contenido como si estuviera abierto.
vi.mock('@/components/ui/dialog', () => {
    const Pasa = ({ children }: { children?: ReactNode }) => <>{children}</>;

    return {
        Dialog: Pasa,
        DialogClose: Pasa,
        DialogContent: Pasa,
        DialogDescription: Pasa,
        DialogFooter: Pasa,
        DialogHeader: Pasa,
        DialogTitle: Pasa,
        DialogTrigger: Pasa,
    };
});

const accion = { action: '/publicar', method: 'post' } as const;

function botonConfirmar(confirmarDeshabilitado?: boolean): string {
    const html = renderToStaticMarkup(
        <DialogoDeAccion
            disparador="Publicar"
            titulo="¿Publicar?"
            descripcion="Aún no se puede publicar."
            accion={accion}
            etiquetaConfirmar="Publicar convocatoria"
            confirmarDeshabilitado={confirmarDeshabilitado}
        />,
    );

    return html.match(/<button[^>]*type="submit"[^>]*>/)?.[0] ?? '';
}

test('con faltantes, «Publicar convocatoria» queda deshabilitado dentro del diálogo', () => {
    expect(botonConfirmar(true)).toContain('disabled=""');
});

test('sin faltantes, el botón de confirmar está habilitado', () => {
    expect(botonConfirmar()).not.toBe('');
    expect(botonConfirmar()).not.toContain('disabled=""');
});
