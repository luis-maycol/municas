import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import CuentaRegresiva from '@/components/portal/cuenta-regresiva';

// Rojo esperado hasta T337: resources/js/components/portal/cuenta-regresiva.tsx (FR-032, R-71).
// Sin DOM en Vitest, se prueba el marcado del servidor; el avance en el tiempo lo prueba
// resources/js/lib/cuenta-regresiva.test.ts con temporizadores falsos.

test('el servidor pinta el tiempo restante calculado con la hora del servidor', () => {
    const html = renderToStaticMarkup(
        <CuentaRegresiva
            horaServidor="2026-12-10T05:00:00.000Z"
            objetivo="2026-12-12T08:04:05.000Z"
            modo="cierre"
        />,
    );

    expect(html).toContain('Cierre de la postulación');
    expect(html).toMatch(
        />02<[\s\S]*días[\s\S]*>03<[\s\S]*horas[\s\S]*>04<[\s\S]*min[\s\S]*>05<[\s\S]*s/,
    );
});

test('los dígitos van ocultos a los lectores de pantalla y hay una región aria-live aparte', () => {
    const html = renderToStaticMarkup(
        <CuentaRegresiva
            horaServidor="2026-12-10T05:00:00.000Z"
            objetivo="2026-12-12T08:04:05.000Z"
            modo="cierre"
        />,
    );

    expect(html).toMatch(/<[a-z]+[^>]*aria-hidden="true"[^>]*>[\s\S]*>02</);
    expect(html).toMatch(/aria-live="polite"/);
    expect(html).toMatch(/aria-atomic="true"/);
});

test('con la hora del servidor ya pasada el cierre, muestra «Postulación cerrada» sin dígitos', () => {
    const html = renderToStaticMarkup(
        <CuentaRegresiva
            horaServidor="2026-12-11T05:00:01.000Z"
            objetivo="2026-12-11T05:00:00.000Z"
            modo="cierre"
        />,
    );

    expect(html).toContain('Postulación cerrada');
    expect(html).not.toContain('aria-hidden="true"');
});

test('antes del inicio cuenta hasta la apertura y al llegar a cero dice «Postulación abierta»', () => {
    const antes = renderToStaticMarkup(
        <CuentaRegresiva
            horaServidor="2026-12-01T13:00:00.000Z"
            objetivo="2026-12-01T13:30:00.000Z"
            modo="inicio"
        />,
    );
    const despues = renderToStaticMarkup(
        <CuentaRegresiva
            horaServidor="2026-12-01T13:30:00.000Z"
            objetivo="2026-12-01T13:30:00.000Z"
            modo="inicio"
        />,
    );

    expect(antes).toContain('Inicio de la postulación');
    expect(antes).toMatch(/>30<[\s\S]*min/);
    expect(despues).toContain('Postulación abierta');
});
