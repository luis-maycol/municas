import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import PaginaDeError from '@/components/pagina-de-error';
import type { DatosDePaginaDeError } from '@/components/pagina-de-error';
import { dashboard, home } from '@/routes';
import { show as perfilDelPostulante } from '@/routes/postulante/perfil';

function pagina(inicio: DatosDePaginaDeError['inicio']): string {
    return renderToStaticMarkup(
        <PaginaDeError
            paginaDeError={{
                codigo: 403,
                titulo: 'Acceso denegado',
                explicacion:
                    'Esta sección no está disponible para la cuenta actual.',
                inicio,
            }}
        />,
    );
}

/** Destino del botón «Volver al inicio» (el logo siempre lleva a la portada). */
function destinoDeVolver(html: string): string | undefined {
    return html.match(/<a[^>]*href="([^"]*)"[^>]*>Volver al inicio<\/a>/)?.[1];
}

test('muestra el código, un solo h1 con el título y la explicación', () => {
    const html = pagina(null);

    expect(html).toContain('Error 403');
    expect(html.match(/<h1/g)).toHaveLength(1);
    expect(html).toContain('>Acceso denegado</h1>');
    expect(html).toContain(
        'Esta sección no está disponible para la cuenta actual.',
    );
});

test('«Volver al inicio» lleva a la portada sin sesión y al inicio de cada tipo de cuenta', () => {
    expect(destinoDeVolver(pagina(null))).toBe(home().url);
    expect(destinoDeVolver(pagina('postulante'))).toBe(
        perfilDelPostulante().url,
    );
    expect(destinoDeVolver(pagina('panel'))).toBe(dashboard().url);
});
