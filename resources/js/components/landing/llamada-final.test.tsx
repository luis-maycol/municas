import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import LlamadaFinal from '@/components/landing/llamada-final';

test('la llamada final ofrece la demo por correo y muestra el correo como enlace mailto', () => {
    const html = renderToStaticMarkup(
        <LlamadaFinal correoContacto="ventas@municas.pe" />,
    );

    expect(html).toContain('id="demo"');
    expect(html).toContain(
        'href="mailto:ventas@municas.pe?subject=Demostraci%C3%B3n%20de%20MuniCAS"',
    );
    expect(html).toContain('Agendar demostración');
    expect(html).toMatch(
        /<a href="mailto:ventas@municas\.pe"[^>]*>ventas@municas\.pe<\/a>/,
    );
});
