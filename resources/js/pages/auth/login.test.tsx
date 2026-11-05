import { expect, test } from 'vite-plus/test';
import fuente from '@/pages/auth/login.tsx?raw';

test('el inicio de sesión avisa en trato neutro que el personal municipal entra por invitación', () => {
    expect(fuente).toContain('El personal municipal entra por invitación');
});

test('el formulario de correo y contraseña va en una tarjeta blanca con borde', () => {
    expect(fuente).toMatch(
        /<div className="[^"]*rounded-xl border bg-card[^"]*">\s*<Form/,
    );
});
