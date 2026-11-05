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

/**
 * Layout de cada pantalla de acceso (R-30, R-34): el login y su continuación usan las
 * dos columnas; registro y confirmar contraseña conservan el suyo.
 */
const LAYOUT_DE_ACCESO = {
    'auth/login': AuthDosColumnasLayout,
    'auth/two-factor-challenge': AuthDosColumnasLayout,
    'auth/forgot-password': AuthDosColumnasLayout,
    'auth/reset-password': AuthDosColumnasLayout,
    'auth/confirm-password': AuthLayout,
    'auth/verify-email': AuthLayout,
    'auth/register': PublicoLayout,
};

test.each(Object.entries(LAYOUT_DE_ACCESO))(
    '%s usa el layout que le corresponde',
    (nombre, layout) => {
        expect(layoutDePagina(nombre)).toBe(layout);
    },
);
