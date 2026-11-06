import { createInertiaApp } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { Toaster } from '@/components/ui/sonner';
import { cargarLayoutDePagina, layoutDePagina } from '@/lib/layout-de-pagina';

const appName = import.meta.env.VITE_APP_NAME || 'MuniCAS';

/** Cada página es un chunk aparte; las pruebas de Vitest junto a las páginas no entran al build. */
const paginas = import.meta.glob<{ default: ComponentType }>([
    './pages/**/*.tsx',
    '!./pages/**/*.test.tsx',
]);

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: async (name, page) => {
        const cargarPagina = paginas[`./pages/${name}.tsx`];

        if (cargarPagina === undefined) {
            throw new Error(`Página no encontrada: ${name}`);
        }

        const [modulo] = await Promise.all([
            cargarPagina(),
            cargarLayoutDePagina(name, page),
        ]);

        return modulo.default;
    },
    layout: (name, page) => layoutDePagina(name, page),
    strictMode: true,
    withApp(app) {
        return (
            <>
                {app}
                <Toaster />
            </>
        );
    },
    progress: {
        color: '#4B5563',
    },
});
