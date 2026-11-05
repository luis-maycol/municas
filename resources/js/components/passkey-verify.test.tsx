import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';

vi.mock('@laravel/passkeys/react', () => ({
    usePasskeyVerify: () => ({
        verify: () => {},
        isLoading: false,
        error: null,
        isSupported: true,
    }),
}));

const { default: PasskeyVerify } = await import('@/components/passkey-verify');

test('por defecto el separador se pinta con el fondo de la página (confirmar contraseña)', () => {
    const html = renderToStaticMarkup(<PasskeyVerify />);

    expect(html).toContain('bg-background px-2');
    expect(html).not.toContain('bg-card px-2');
});

test('la variante de tarjeta pinta el separador con el fondo de la tarjeta', () => {
    const html = renderToStaticMarkup(<PasskeyVerify fondo="tarjeta" />);

    expect(html).toContain('bg-card px-2');
    expect(html).not.toContain('bg-background px-2');
});
