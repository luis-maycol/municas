import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import EliminarPlan from '@/components/eliminar-plan';

const accion = { action: '/admin/planes/3', method: 'post' } as const;

test('un plan en uso muestra el motivo visible y lo enlaza al botón deshabilitado', () => {
    const html = renderToStaticMarkup(
        <EliminarPlan
            plan={{ id: 3, nombre: 'Provincial', municipalidades: 2 }}
            accion={accion}
        />,
    );

    expect(html).toContain('disabled=""');
    expect(html).toContain('aria-describedby="plan-3-en-uso"');
    expect(html).toMatch(
        /<p id="plan-3-en-uso"(?![^>]*sr-only)[^>]*>En uso por 2 municipalidades: solo puede ocultarse\.<\/p>/,
    );
});

test('con una sola municipalidad el motivo va en singular', () => {
    const html = renderToStaticMarkup(
        <EliminarPlan
            plan={{ id: 3, nombre: 'Provincial', municipalidades: 1 }}
            accion={accion}
        />,
    );

    expect(html).toContain('En uso por 1 municipalidad: solo puede ocultarse.');
});

test('un plan sin uso no muestra motivo y abre el diálogo', () => {
    const html = renderToStaticMarkup(
        <EliminarPlan
            plan={{ id: 3, nombre: 'Provincial', municipalidades: 0 }}
            accion={accion}
        />,
    );

    expect(html).not.toContain('En uso por');
    expect(html).not.toContain('disabled=""');
    expect(html).toContain('aria-haspopup="dialog"');
});
