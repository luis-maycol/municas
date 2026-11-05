import { expect, test } from 'vite-plus/test';
import fuente from '@/pages/auth/login.tsx?raw';

test('el inicio de sesión avisa en trato neutro que el personal municipal entra por invitación', () => {
    expect(fuente).toContain('El personal municipal entra por invitación');
});

test('la llave de acceso y el formulario van en la misma tarjeta blanca, la llave arriba', () => {
    expect(fuente).toMatch(
        /<div className="[^"]*rounded-xl border bg-card[^"]*">\s*<PasskeyVerify fondo="tarjeta" \/>\s*<Form/,
    );
});
