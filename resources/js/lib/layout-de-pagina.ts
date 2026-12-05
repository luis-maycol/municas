import type { ComponentType, ReactNode } from 'react';

type Layout = ComponentType<{ children: ReactNode }>;

/**
 * Cada layout es un chunk aparte: la landing y las páginas de error no descargan el menú
 * lateral, los menús desplegables ni las rutas del panel.
 */
const CARGADORES = {
    app: () => import('@/layouts/app-layout'),
    auth: () => import('@/layouts/auth-layout'),
    authDosColumnas: () => import('@/layouts/auth/auth-dos-columnas-layout'),
    postulante: () => import('@/layouts/postulante-layout'),
    publico: () => import('@/layouts/publico-layout'),
    portal: () =>
        import('@/layouts/publico-layout').then((modulo) => ({
            default: modulo.PortalLayout,
        })),
    settings: () => import('@/layouts/settings/layout'),
    postulanteConfiguracion: () =>
        import('@/layouts/settings/postulante-configuracion-layout'),
} satisfies Record<string, () => Promise<{ default: Layout }>>;

type ClaveDeLayout = keyof typeof CARGADORES;

const cargados = new Map<ClaveDeLayout, Layout>();

/** El inicio de sesión y su continuación usan las dos columnas (FR-037, R-30, R-34). */
const PANTALLAS_DE_DOS_COLUMNAS = [
    'auth/login',
    'auth/two-factor-challenge',
    'auth/forgot-password',
    'auth/reset-password',
];

type CuentaCompartida = { auth?: { user?: { rol?: string } | null } };

/**
 * Layouts de cada página Inertia, de afuera hacia adentro. La configuración de la cuenta
 * (`settings/*`) depende del tipo de cuenta: el postulante la ve en su área (barra superior
 * «Mi perfil · Contraseña y seguridad»), nunca con el menú lateral del panel.
 */
function clavesDeLayout(
    nombre: string,
    pagina?: { props: object },
): ClaveDeLayout[] {
    const cuenta = pagina?.props as CuentaCompartida | undefined;
    const esPostulante = cuenta?.auth?.user?.rol === 'postulante';

    switch (true) {
        case nombre === 'landing':
        case nombre.startsWith('errors/'):
            return [];
        case PANTALLAS_DE_DOS_COLUMNAS.includes(nombre):
            return ['authDosColumnas'];
        case nombre === 'auth/register':
        case nombre.startsWith('legal/'):
            return ['publico'];
        case nombre.startsWith('portal/'):
            return ['portal'];
        case nombre.startsWith('auth/'):
        case nombre.startsWith('invitaciones/'):
            return ['auth'];
        case nombre.startsWith('postulante/'):
        case nombre.startsWith('postulacion/'):
            return ['postulante'];
        case nombre.startsWith('settings/'):
            return esPostulante
                ? ['postulante', 'postulanteConfiguracion']
                : ['app', 'settings'];
        default:
            return ['app'];
    }
}

/**
 * Descarga los layouts de la página. `resolve` de `createInertiaApp` lo espera junto con la
 * página, en paralelo, para que `layoutDePagina` los tenga listos al dibujar.
 */
export async function cargarLayoutDePagina(
    nombre: string,
    pagina?: { props: object },
): Promise<void> {
    await Promise.all(
        clavesDeLayout(nombre, pagina)
            .filter((clave) => !cargados.has(clave))
            .map(async (clave) => {
                cargados.set(clave, (await CARGADORES[clave]()).default);
            }),
    );
}

/** Layout persistente de cada página Inertia (ya descargado por `cargarLayoutDePagina`). */
export function layoutDePagina(
    nombre: string,
    pagina?: { props: object },
): Layout | Layout[] | null {
    const layouts = clavesDeLayout(nombre, pagina).map((clave) => {
        const layout = cargados.get(clave);

        if (layout === undefined) {
            throw new Error(
                `El layout «${clave}» de «${nombre}» no se cargó antes de dibujar la página.`,
            );
        }

        return layout;
    });

    if (layouts.length === 0) {
        return null;
    }

    return layouts.length === 1 ? layouts[0] : layouts;
}
