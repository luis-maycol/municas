import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import AuthDosColumnasLayout from '@/layouts/auth/auth-dos-columnas-layout';
import PostulanteLayout from '@/layouts/postulante-layout';
import PublicoLayout from '@/layouts/publico-layout';
import SettingsLayout from '@/layouts/settings/layout';
import PostulanteConfiguracionLayout from '@/layouts/settings/postulante-configuracion-layout';

/** El inicio de sesión y su continuación usan las dos columnas (FR-037, R-30, R-34). */
const PANTALLAS_DE_DOS_COLUMNAS = [
    'auth/login',
    'auth/two-factor-challenge',
    'auth/forgot-password',
    'auth/reset-password',
];

type CuentaCompartida = { auth?: { user?: { rol?: string } | null } };

/**
 * Layout persistente de cada página Inertia. La configuración de la cuenta (`settings/*`)
 * depende del tipo de cuenta: el postulante la ve en su área (barra superior «Mi perfil ·
 * Contraseña y seguridad»), nunca con el menú lateral del panel.
 */
export function layoutDePagina(nombre: string, pagina?: { props: object }) {
    const cuenta = pagina?.props as CuentaCompartida | undefined;
    const esPostulante = cuenta?.auth?.user?.rol === 'postulante';

    switch (true) {
        case nombre === 'landing':
        case nombre.startsWith('errors/'):
            return null;
        case PANTALLAS_DE_DOS_COLUMNAS.includes(nombre):
            return AuthDosColumnasLayout;
        case nombre === 'auth/register':
        case nombre.startsWith('legal/'):
            return PublicoLayout;
        case nombre.startsWith('auth/'):
        case nombre.startsWith('invitaciones/'):
            return AuthLayout;
        case nombre.startsWith('postulante/'):
            return PostulanteLayout;
        case nombre.startsWith('settings/'):
            return esPostulante
                ? [PostulanteLayout, PostulanteConfiguracionLayout]
                : [AppLayout, SettingsLayout];
        default:
            return AppLayout;
    }
}
