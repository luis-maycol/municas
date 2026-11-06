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

test('en la tarjeta el botón mide al menos 48 px y su texto puede pasar a dos líneas', () => {
    const html = renderToStaticMarkup(<PasskeyVerify fondo="tarjeta" />);
    const boton = html.match(/<button[^>]*class="([^"]*)"/)?.[1].split(' ');

    expect(boton).toEqual(
        expect.arrayContaining(['min-h-12', 'h-auto', 'whitespace-normal']),
    );
});

test('fuera de la tarjeta el botón conserva su alto', () => {
    const html = renderToStaticMarkup(<PasskeyVerify />);

    expect(html).not.toContain('min-h-12');
});
