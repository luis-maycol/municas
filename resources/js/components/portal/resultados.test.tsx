import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import Resultados from '@/components/portal/resultados';
import portal from '@/routes/portal';
import type { FiltrosDelPortal } from '@/types/portal';

const sinResultados = {
    data: [],
    current_page: 1,
    last_page: 1,
    per_page: 20,
    total: 0,
};

const sinFiltros: FiltrosDelPortal = {
    municipalidad: null,
    provincia: null,
    estado: null,
    cargo: null,
};

function pintar(filtros: FiltrosDelPortal): string {
    return renderToStaticMarkup(
        <Resultados
            convocatorias={sinResultados}
            filtros={filtros}
            rutaDe={(opciones) => portal.index(opciones)}
        />,
    );
}

test('sin filtros y sin resultados dice que todavía no hay convocatorias, sin «Ver todas»', () => {
    const html = pintar(sinFiltros);

    expect(html).toContain('Todavía no hay convocatorias publicadas.');
    expect(html).not.toContain(
        'No encontramos convocatorias con esos filtros.',
    );
    expect(html).not.toContain('Ver todas las convocatorias');
});

test('con filtros y sin resultados ofrece volver a ver todas', () => {
    const html = pintar({ ...sinFiltros, estado: 'en_postulacion' });

    expect(html).toContain('No encontramos convocatorias con esos filtros.');
    expect(html).toContain('Ver todas las convocatorias');
    expect(html).not.toContain('Todavía no hay convocatorias publicadas.');
});
