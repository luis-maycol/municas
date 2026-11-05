import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import AuthDosColumnasLayout from '@/layouts/auth/auth-dos-columnas-layout';
import fuente from '@/layouts/auth/auth-dos-columnas-layout.tsx?raw';

const EMBLEMA = /<img[^>]*src="[^"]*logo-municas-simbolo[^"]*"[^>]*width="690"/;

const dibujar = () =>
    renderToStaticMarkup(
        <AuthDosColumnasLayout
            title="Iniciar sesión"
            description="Correo electrónico y contraseña de la cuenta"
        >
            <form data-prueba="formulario" />
        </AuthDosColumnasLayout>,
    );

test('el formulario va antes que el panel de marca, con un solo h1', () => {
    const html = dibujar();

    expect(html.match(/<h1[\s>]/g)).toHaveLength(1);
    expect(html).toContain('Iniciar sesión</h1>');
    expect(html).toContain('Correo electrónico y contraseña de la cuenta');
    expect(html.indexOf('data-prueba="formulario"')).toBeLessThan(
        html.indexOf('<aside'),
    );
});

test('el panel de marca usa el verde de la marca con texto blanco y el logo con el emblema', () => {
    const html = dibujar();
    const panel = html.slice(html.indexOf('<aside'));

    expect(panel).toMatch(/<aside[^>]*class="[^"]*bg-primary[^"]*"/);
    expect(panel).toMatch(/<aside[^>]*class="[^"]*text-primary-foreground/);
    expect(panel).toMatch(EMBLEMA);
    expect(panel).toContain('<span class="sr-only">MuniCAS</span>');
});

test('los beneficios están en texto y en celular el panel queda en una franja', () => {
    const html = dibujar();
    const beneficios = html.match(/<ul[^>]*class="([^"]*)"/);

    expect(html).toContain(
        'Postulantes: una sola cuenta para todas las municipalidades.',
    );
    expect(html).toContain('Contratación Administrativa de Servicios');
    expect(html.match(/<li[\s>]/g)).toHaveLength(3);
    expect(beneficios?.[1]).toContain('hidden');
    expect(beneficios?.[1]).toContain('lg:flex');
});

test('el layout no escribe colores literales e importa solo la cursiva de Instrument Serif', () => {
    expect(fuente).not.toMatch(/#[0-9a-f]{3,8}\b/i);
    expect(fuente).toContain(
        "import '@fontsource/instrument-serif/400-italic.css';",
    );
});
