import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import AuthDosColumnasLayout from '@/layouts/auth/auth-dos-columnas-layout';
import PostulanteLayout from '@/layouts/postulante-layout';
import PublicoLayout from '@/layouts/publico-layout';
import SettingsLayout from '@/layouts/settings/layout';
import PostulanteConfiguracionLayout from '@/layouts/settings/postulante-configuracion-layout';
import { layoutDePagina } from '@/lib/layout-de-pagina';

const paginaDe = (rol: string) => ({ props: { auth: { user: { rol } } } });

test('el postulante ve la configuración de la cuenta en su área, sin el layout del panel', () => {
    for (const nombre of ['settings/security', 'settings/profile']) {
        const layout = layoutDePagina(nombre, paginaDe('postulante'));

        expect(layout).toEqual([
            PostulanteLayout,
            PostulanteConfiguracionLayout,
        ]);
        expect(layout).not.toContain(AppLayout);
        expect(layout).not.toContain(SettingsLayout);
    }
});

test('el personal sigue viendo la configuración dentro del panel', () => {
    for (const rol of ['super_admin', 'rrhh', 'evaluador']) {
        expect(layoutDePagina('settings/security', paginaDe(rol))).toEqual([
            AppLayout,
            SettingsLayout,
        ]);
    }
});

test('las páginas del postulante y la landing conservan su layout', () => {
    expect(
        layoutDePagina('postulante/perfil/index', paginaDe('postulante')),
    ).toBe(PostulanteLayout);
    expect(layoutDePagina('landing')).toBeNull();
    expect(layoutDePagina('admin/planes/index', paginaDe('super_admin'))).toBe(
        AppLayout,
    );
});

test('la configuración del postulante no dibuja el menú lateral del panel', () => {
    const html = renderToStaticMarkup(
        <PostulanteConfiguracionLayout>
            <p>Contenido</p>
        </PostulanteConfiguracionLayout>,
    );

    expect(html).toContain('Contraseña y seguridad');
    expect(html).not.toContain('data-sidebar');
    expect(html).not.toContain('data-slot="sidebar');
});

test('el inicio de sesión usa el layout de dos columnas y el resto del acceso conserva el suyo', () => {
    expect(layoutDePagina('auth/login')).toBe(AuthDosColumnasLayout);

    for (const nombre of [
        'auth/forgot-password',
        'auth/reset-password',
        'auth/two-factor-challenge',
        'auth/confirm-password',
        'auth/verify-email',
    ]) {
        expect(layoutDePagina(nombre)).toBe(AuthLayout);
    }

    expect(layoutDePagina('auth/register')).toBe(PublicoLayout);
});
