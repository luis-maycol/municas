import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import Seleccion from '@/pages/seleccion/index';
import type { ConvocatoriaDeSeleccion } from '@/types/seleccion';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
    setLayoutProps: () => undefined,
    usePage: () => ({ props: { municipalidadSlug: 'huamanga' } }),
}));

function convocatoria(enviadas: number | null): ConvocatoriaDeSeleccion {
    return {
        id: 9,
        codigo: 'CAS 006-2026',
        estado_efectivo: 'en_postulacion',
        estado_etiqueta: 'En postulación',
        postulacion_cierre_en: '2026-12-15T05:00:00.000000Z',
        postulaciones_enviadas: enviadas,
    };
}

function pagina(convocatorias: ConvocatoriaDeSeleccion[]): string {
    return renderToStaticMarkup(<Seleccion convocatorias={convocatorias} />);
}

test('cada convocatoria muestra el conteo, el cierre en Lima y el enlace a sus postulaciones', () => {
    const html = pagina([convocatoria(1)]);

    expect(html).toContain('CAS 006-2026');
    expect(html).toContain('1 postulación enviada');
    expect(html).toContain('14/12/2026 23:59:59');
    expect(html).toContain(
        'href="/huamanga/seleccion/convocatorias/9/postulaciones"',
    );
});

test('sin conteo permitido (evaluador antes del cierre) no hay enlace y se explica por qué', () => {
    const html = pagina([convocatoria(null)]);

    expect(html).toContain('Los expedientes se muestran desde el cierre');
    expect(html).not.toContain('/convocatorias/9/postulaciones');
    expect(html).not.toContain('enviada');
});

test('sin convocatorias hay un estado vacío', () => {
    expect(pagina([])).toContain('No hay convocatorias para mostrar');
});
