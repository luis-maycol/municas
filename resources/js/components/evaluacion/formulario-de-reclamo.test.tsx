import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import FormularioDeReclamo from '@/components/evaluacion/formulario-de-reclamo';

// T547 (FR-029, FR-030): contador de 3 000, error de plazo anunciado, deshabilitado fuera de
// plazo o sin derecho a reclamar, y decidido con la hora del servidor.

const errores = vi.hoisted(() => ({ actuales: {} as Record<string, string> }));

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    useForm: (inicial: Record<string, string>) => ({
        data: inicial,
        setData: () => undefined,
        post: () => undefined,
        transform: () => undefined,
        processing: false,
        errors: errores.actuales,
    }),
}));

const PLAZO = { inicio: '2026-12-11T13:00:00Z', fin: '2026-12-11T17:00:00Z' };

function pintar(
    cambios: Partial<Parameters<typeof FormularioDeReclamo>[0]> = {},
): string {
    errores.actuales = {};

    return renderToStaticMarkup(
        <FormularioDeReclamo
            municipalidad="huamanga"
            convocatoria={9}
            publicacionId={5}
            horaServidor="2026-12-11T14:00:00Z"
            plazo={PLAZO}
            puedeReclamar
            {...cambios}
        />,
    );
}

test('abierto: el campo está activo, con contador y el límite de 3 000 caracteres', () => {
    const html = pintar();

    expect(html).toContain('maxLength="3000"');
    expect(html).toContain('3000 caracteres restantes');
    expect(html).toContain('Puedes reclamar hasta las 11:59:59 del 11/12/2026');
    expect(html).not.toMatch(/<textarea[^>]*disabled/);
});

test('se deshabilita si el resultado no admite reclamo', () => {
    expect(pintar({ puedeReclamar: false })).toMatch(/<textarea[^>]*disabled/);
});

test('se deshabilita antes de abrir y después de cerrar según la hora del servidor, no la del dispositivo', () => {
    expect(pintar({ horaServidor: '2026-12-11T12:59:59Z' })).toMatch(
        /<textarea[^>]*disabled/,
    );
    expect(pintar({ horaServidor: '2026-12-11T17:00:00Z' })).toMatch(
        /<textarea[^>]*disabled/,
    );
});

test('el error de plazo del servidor se anuncia con la hora de Lima que trae', () => {
    errores.actuales = {
        plazo: 'Los reclamos se recibieron hasta las 11:59:59 del 11/12/2026.',
    };
    const html = renderToStaticMarkup(
        <FormularioDeReclamo
            municipalidad="huamanga"
            convocatoria={9}
            publicacionId={5}
            horaServidor="2026-12-11T14:00:00Z"
            plazo={PLAZO}
            puedeReclamar
        />,
    );

    expect(html).toContain('role="alert"');
    expect(html).toContain(
        'Los reclamos se recibieron hasta las 11:59:59 del 11/12/2026.',
    );
});
