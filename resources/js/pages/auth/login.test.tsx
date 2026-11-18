import { expect, test } from 'vite-plus/test';
import fuente from '@/pages/auth/login.tsx?raw';

test('el inicio de sesión avisa en trato neutro que el personal municipal entra por invitación', () => {
    expect(fuente).toContain('El personal municipal entra por invitación');
});

test('la llave de acceso va dentro de la tarjeta del layout, arriba del formulario', () => {
    expect(fuente).toMatch(/<PasskeyVerify fondo="tarjeta" \/>\s*<Form/);
    expect(fuente).not.toContain('rounded-xl border bg-card');
});

test('el login agrega el saludo, campos y botón de 48 px, sombra en el botón y la línea de conexión cifrada', () => {
    expect(fuente).toContain("saludo: 'Hola de nuevo'");
    expect(fuente.match(/className="h-12"/g)).toHaveLength(2);
    expect(fuente).toMatch(/data-test="login-button"/);
    expect(fuente).toMatch(
        /className="[^"]*\bh-12\b[^"]*\bshadow-boton-primario\b/,
    );
    expect(fuente).toContain(
        'Conexión cifrada · el personal confirma con doble factor',
    );
    expect(fuente).toContain('pie: <PieDelLogin />');
});

test('«Crear cuenta» solo aparece con el registro de postulantes abierto', () => {
    expect(fuente).toMatch(
        /\{registroAbierto && \(\s*<p[^>]*>\s*¿Sin cuenta de postulante\?/,
    );
});
