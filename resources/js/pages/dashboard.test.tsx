import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import Dashboard from '@/pages/dashboard';

const pagina = vi.hoisted(() => ({ rol: 'evaluador' }));

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
    usePage: () => ({
        props: {
            auth: { user: { rol: pagina.rol } },
            municipalidadSlug: 'huamanga',
        },
    }),
}));

test('el evaluador tiene el enlace a selección', () => {
    pagina.rol = 'evaluador';
    const html = renderToStaticMarkup(<Dashboard />);

    expect(html).toContain('href="/huamanga/seleccion"');
    expect(html).toContain('Ver mis convocatorias');
});

test('los demás roles no lo ven en el inicio', () => {
    pagina.rol = 'rrhh';

    expect(renderToStaticMarkup(<Dashboard />)).not.toContain('seleccion');
});
