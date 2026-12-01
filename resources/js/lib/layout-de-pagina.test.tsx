import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import AuthDosColumnasLayout from '@/layouts/auth/auth-dos-columnas-layout';
import PostulanteLayout from '@/layouts/postulante-layout';
import PublicoLayout, { PortalLayout } from '@/layouts/publico-layout';
import SettingsLayout from '@/layouts/settings/layout';
import PostulanteConfiguracionLayout from '@/layouts/settings/postulante-configuracion-layout';
import { cargarLayoutDePagina, layoutDePagina } from '@/lib/layout-de-pagina';

const paginaDe = (rol: string) => ({ props: { auth: { user: { rol } } } });

/** Igual que `resolve` en app.tsx: descarga los layouts y luego los entrega. */
async function layoutCargado(nombre: string, pagina?: { props: object }) {
    await cargarLayoutDePagina(nombre, pagina);

    return layoutDePagina(nombre, pagina);
}

test('el postulante ve la configuración de la cuenta en su área, sin el layout del panel', async () => {
    for (const nombre of ['settings/security', 'settings/profile']) {
        const layout = await layoutCargado(nombre, paginaDe('postulante'));

        expect(layout).toEqual([
            PostulanteLayout,
            PostulanteConfiguracionLayout,
        ]);
        expect(layout).not.toContain(AppLayout);
        expect(layout).not.toContain(SettingsLayout);
    }
});

test('el personal sigue viendo la configuración dentro del panel', async () => {
    for (const rol of ['super_admin', 'rrhh', 'evaluador']) {
        expect(await layoutCargado('settings/security', paginaDe(rol))).toEqual(
            [AppLayout, SettingsLayout],
        );
    }
});

test('las páginas del postulante y la landing conservan su layout', async () => {
    expect(
        await layoutCargado('postulante/perfil/index', paginaDe('postulante')),
    ).toBe(PostulanteLayout);
    expect(
        await layoutCargado('postulacion/asistente', paginaDe('postulante')),
    ).toBe(PostulanteLayout);
    expect(await layoutCargado('landing')).toBeNull();
    expect(
        await layoutCargado('admin/planes/index', paginaDe('super_admin')),
    ).toBe(AppLayout);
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
    async (nombre, layout) => {
        expect(await layoutCargado(nombre)).toBe(layout);
    },
);

/**
 * El bundle inicial (app.tsx y lo que importa de forma estática) no debe arrastrar los layouts
 * ni el proveedor de tooltips: la landing no usa el menú lateral del panel.
 */
test('los layouts y el proveedor de tooltips quedan fuera del bundle inicial', () => {
    const importsEstaticos = (archivo: string) =>
        [
            ...readFileSync(
                fileURLToPath(new URL(archivo, import.meta.url)),
                'utf8',
            ).matchAll(/^import\s[^;]*?from\s+'([^']+)'/gms),
        ].map((coincidencia) => coincidencia[1]);

    for (const archivo of ['../app.tsx', './layout-de-pagina.ts']) {
        const modulos = importsEstaticos(archivo);

        expect(modulos.length).toBeGreaterThan(0);
        expect(
            modulos.filter(
                (modulo) =>
                    modulo.startsWith('@/layouts/') ||
                    modulo === '@/components/ui/tooltip',
            ),
        ).toEqual([]);
    }
});

test('las páginas del portal usan el layout público con la barra y el pie de la landing', async () => {
    expect(await layoutCargado('portal/index')).toBe(PortalLayout);
    expect(await layoutCargado('portal/convocatoria', paginaDe('rrhh'))).toBe(
        PortalLayout,
    );
});
