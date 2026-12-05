import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import EliminacionesDeCuenta from '@/pages/admin/eliminaciones/index';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
    setLayoutProps: () => undefined,
}));

const MOTIVO =
    'No se puede aprobar: tiene postulaciones enviadas en convocatorias abiertas.';

function pagina(bloqueo: string | null): string {
    return renderToStaticMarkup(
        <EliminacionesDeCuenta
            solicitudes={{
                data: [
                    {
                        id: 1,
                        motivo: null,
                        postulante: { dni: '45678912', nombres: 'Ana Quispe' },
                        solicitada_en: null,
                        bloqueo,
                    },
                ],
                total: 1,
                prev_page_url: null,
                next_page_url: null,
            }}
        />,
    );
}

test('una solicitud bloqueada muestra el motivo', () => {
    expect(pagina(MOTIVO)).toContain(MOTIVO);
    expect(pagina(null)).not.toContain(MOTIVO);
});
