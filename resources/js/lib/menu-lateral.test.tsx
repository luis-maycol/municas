import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import { AppShell } from '@/components/app-shell';
import { MenuPorSecciones } from '@/components/nav-main';
import { SidebarProvider } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';
import { seccionesDelMenu } from '@/lib/menu-lateral';
import type { SeccionDelMenu } from '@/lib/menu-lateral';
import { toUrl } from '@/lib/utils';

// AppShell lee `sidebarOpen` y el estado de la municipalidad de las props compartidas.
vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    usePage: () => ({
        props: { sidebarOpen: true, municipalidadEstado: 'activa' },
    }),
}));

function resumen(secciones: SeccionDelMenu[]) {
    return secciones.map(({ titulo, items }) => [
        titulo,
        items.map(({ title, href }) => [title, toUrl(href)]),
    ]);
}

test('el Súper Admin ve Plataforma, Solicitudes y Supervisión con las mismas rutas', () => {
    expect(resumen(seccionesDelMenu('super_admin', null))).toEqual([
        [
            'Plataforma',
            [
                ['Resumen', '/admin'],
                ['Municipalidades', '/admin/municipalidades'],
                ['Planes y precios', '/admin/planes'],
            ],
        ],
        [
            'Solicitudes',
            [
                ['Correcciones', '/admin/correcciones'],
                ['Eliminaciones', '/admin/eliminaciones'],
                ['Cambios de plan', '/admin/cambios-plan'],
                ['Solicitudes de demo', '/admin/demos'],
            ],
        ],
        [
            'Supervisión',
            [
                ['Métricas', '/admin/metricas'],
                ['Auditoría', '/admin/auditoria'],
            ],
        ],
    ]);
});

test('RRHH ve sus secciones dentro de su municipalidad', () => {
    expect(resumen(seccionesDelMenu('rrhh', 'huamanga'))).toEqual([
        [
            'Municipalidad',
            [
                ['Inicio', '/dashboard'],
                ['Mi plan', '/huamanga/rrhh/plan'],
            ],
        ],
        ['Procesos CAS', [['Convocatorias', '/huamanga/rrhh/convocatorias']]],
        ['Personal', [['Usuarios', '/huamanga/rrhh/usuarios']]],
        ['Supervisión', [['Auditoría', '/huamanga/rrhh/auditoria']]],
    ]);
});

test('el evaluador y el postulante conservan sus opciones', () => {
    expect(resumen(seccionesDelMenu('evaluador', 'huamanga'))).toEqual([
        ['Municipalidad', [['Inicio', '/dashboard']]],
    ]);
    expect(resumen(seccionesDelMenu('postulante', null))).toEqual([
        [
            'Mi cuenta',
            [
                ['Inicio', '/dashboard'],
                ['Mi perfil', '/postulante/perfil'],
                ['Mis postulaciones', '/postulante/postulaciones'],
            ],
        ],
    ]);
});

test('cada sección se dibuja con su título, ítems de 40 px, texto de 15 px e íconos de 18 px', () => {
    const html = renderToStaticMarkup(
        <TooltipProvider>
            <SidebarProvider>
                <MenuPorSecciones
                    secciones={seccionesDelMenu('super_admin', null)}
                    esActual={(href) => toUrl(href) === '/admin/planes'}
                />
            </SidebarProvider>
        </TooltipProvider>,
    );

    for (const titulo of ['Plataforma', 'Solicitudes', 'Supervisión']) {
        expect(html).toContain(`>${titulo}</div>`);
    }

    expect(html).toContain('min-h-11');
    expect(html).toContain('text-menu');
    expect(html).toContain('[&amp;&gt;svg]:size-5');
    expect(html).toMatch(
        /aria-current="page"[^>]*href="\/admin\/planes"|href="\/admin\/planes"[^>]*aria-current="page"/,
    );
    expect(html.match(/aria-current="page"/g)).toHaveLength(1);
});

test('el shell del panel trae su propio proveedor de tooltips', () => {
    // Sin TooltipProvider externo: app.tsx ya no lo pone, para no cargarlo en la landing.
    const html = renderToStaticMarkup(
        <AppShell>
            <MenuPorSecciones
                secciones={seccionesDelMenu('super_admin', null)}
                esActual={() => false}
            />
        </AppShell>,
    );

    expect(html).toContain('Planes y precios');
});
