import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import RegistroCerrado from '@/pages/auth/registro-cerrado';
import { home, login } from '@/routes';

// <Head> necesita el gestor de cabecera de la app de Inertia, que no existe en esta prueba.
vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
}));

test('el registro cerrado avisa que abrirá pronto, en tuteo y con enlaces a la portada y al inicio de sesión', () => {
    const html = renderToStaticMarkup(<RegistroCerrado />);

    expect(RegistroCerrado.layout.title).toBe(
        'El registro de postulantes abrirá pronto',
    );
    expect(html).toContain('Todavía no puedes crear tu cuenta de postulante.');
    expect(html).toContain(`href="${home().url}"`);
    expect(html).toContain(`href="${login().url}"`);
    expect(html).not.toContain('Crear cuenta');
});
