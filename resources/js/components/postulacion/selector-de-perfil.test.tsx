import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import SelectorDePerfil from '@/components/postulacion/selector-de-perfil';

// T450: «Agregar…» abre el formulario en la misma pestaña, con el regreso a esta convocatoria.

test('los enlaces para agregar llevan el regreso y no abren otra pestaña', () => {
    const html = renderToStaticMarkup(
        <SelectorDePerfil
            id="requisito-7"
            convocatoria={41}
            formaciones={[]}
            experiencias={[]}
            elegidas={{ formaciones: [], experiencias: [] }}
        />,
    );

    expect(html).toContain('href="/postulante/formaciones/create?regreso=41"');
    expect(html).toContain('href="/postulante/experiencias/create?regreso=41"');
    expect(html).toContain('Agregar una formación');
    expect(html).toContain('Agregar una experiencia');
    expect(html).not.toContain('target="_blank"');
    expect(html).not.toContain('otra pestaña');
});
