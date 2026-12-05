import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import PostulacionesDeLaConvocatoria from '@/components/convocatorias/postulaciones-de-la-convocatoria';

test('la pestaña enlaza a las postulaciones de esa convocatoria', () => {
    const html = renderToStaticMarkup(
        <PostulacionesDeLaConvocatoria slug="huamanga" convocatoriaId={9} />,
    );

    expect(html).toContain(
        'href="/huamanga/seleccion/convocatorias/9/postulaciones"',
    );
    expect(html).toContain('Ver postulaciones');
});
