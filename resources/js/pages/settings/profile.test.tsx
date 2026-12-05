import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import Profile from '@/pages/settings/profile';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
    setLayoutProps: () => undefined,
    usePage: () => ({
        props: {
            auth: {
                user: {
                    name: 'Rosa Huamán',
                    email: 'rosa@huamanga.gob.pe',
                    email_verified_at: '2026-12-01T00:00:00Z',
                    rol: 'rrhh',
                },
            },
        },
    }),
}));

const html = renderToStaticMarkup(<Profile mustVerifyEmail={false} />);

test('no ofrece eliminar la cuenta e indica cómo darse de baja (T461)', () => {
    expect(html).not.toContain('Eliminar cuenta');
    expect(html).not.toContain('delete-user-button');
    expect(html).toContain(
        'Para dar de baja la cuenta, es necesario pedir a un administrador su desactivación.',
    );
});
