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

/** Clases del primer elemento cuyo `class` contiene la clase dada. */
const clasesCon = (html: string, clase: string): string[] =>
    [...html.matchAll(/class="([^"]*)"/g)]
        .map((m) => m[1].split(' '))
        .find((clases) => clases.includes(clase)) ?? [];

/** Clases del elemento más cercano que abre antes del texto dado. */
const clasesDe = (html: string, texto: string): string[] =>
    (
        [...html.slice(0, html.indexOf(texto)).matchAll(/class="([^"]*)"/g)].at(
            -1,
        )?.[1] ?? ''
    ).split(' ');

test('el panel de marca va primero (cabecera en celular, columna izquierda desde lg) y hay un solo h1', () => {
    const html = dibujar();

    expect(html.match(/<h1[\s>]/g)).toHaveLength(1);
    expect(html).toContain('Iniciar sesión</h1>');
    expect(html.indexOf('<aside')).toBeLessThan(
        html.indexOf('data-prueba="formulario"'),
    );
    expect(clasesCon(html, 'lg:flex-row')).toContain('flex-col');
});

test('el panel usa el verde de la marca con degradados y cuadrícula de app.css, y el logo sobre oscuro', () => {
    const html = dibujar();
    const panel = html.slice(html.indexOf('<aside'), html.indexOf('</aside>'));

    expect(panel).toMatch(/<aside[^>]*class="[^"]*\bfondo-panel-marca\b/);
    expect(panel).toMatch(/<aside[^>]*class="[^"]*\btext-primary-foreground\b/);
    expect(panel).toMatch(
        /<div[^>]*aria-hidden="true"[^>]*class="[^"]*\bcuadricula-panel-marca\b/,
    );
    expect(panel).toMatch(EMBLEMA);
    expect(panel).toContain('text-logo-dorado-claro">CAS');
});

test('el emblema de fondo es una marca de agua decorativa', () => {
    const html = dibujar();
    const marca = html.match(/<img[^>]*opacity-\[0\.04\][^>]*>/)?.[0] ?? '';

    expect(marca).toContain('alt=""');
    expect(marca).toContain('aria-hidden="true"');
    expect(marca).toContain('pointer-events-none');
});

test('etiqueta, titular con «al resultado» en cursiva dorada, bajada, beneficios en tarjetas y pie', () => {
    const html = dibujar();

    expect(html).toContain('Contratación CAS · D. Leg. 1057');
    expect(clasesDe(html, 'al resultado')).toEqual(
        expect.arrayContaining([
            'font-acento',
            'italic',
            'text-logo-dorado-claro',
        ]),
    );
    expect(html).toContain(
        'Una plataforma para que cada municipalidad publique, reciba expedientes y evalúe con trazabilidad.',
    );
    expect(html.match(/<li[\s>]/g)).toHaveLength(3);
    expect(html).toContain('<b');
    expect(html).toContain('Postulantes</b>');
    expect(html).toContain('Personal municipal</b>');
    expect(html).toContain('Auditoría</b>');
    expect(
        html.match(/<svg[^>]*aria-hidden="true"/g)?.length,
    ).toBeGreaterThanOrEqual(3);
    expect(html).toContain('Ley 29733 · Datos personales');
    expect(html).toContain('WCAG 2.1 AA');
});

test('en celular el panel muestra solo logo, etiqueta y titular; el texto va a la izquierda', () => {
    const html = dibujar();
    const panel = html.slice(html.indexOf('<aside'), html.indexOf('</aside>'));

    expect(
        clasesDe(html, 'Una plataforma para que cada municipalidad'),
    ).toEqual(expect.arrayContaining(['hidden', 'lg:block']));
    expect(html.match(/<ul[^>]*class="([^"]*)"/)?.[1].split(' ')).toEqual(
        expect.arrayContaining(['hidden', 'lg:grid']),
    );
    expect(clasesCon(html, 'flex-wrap')).toEqual(
        expect.arrayContaining(['hidden', 'lg:flex']),
    );
    expect(html.indexOf('flex-wrap')).toBeLessThan(html.indexOf('Ley 29733'));
    expect(clasesDe(html, 'Contratación CAS · D. Leg. 1057')).not.toContain(
        'hidden',
    );
    expect(panel).not.toContain('text-center');
});

test('el formulario va en una tarjeta con sombra que lleva el título y la descripción; el pie va fuera', () => {
    const html = renderToStaticMarkup(
        <AuthDosColumnasLayout
            title="Iniciar sesión"
            description="Correo electrónico y contraseña de la cuenta"
            pie={<p data-prueba="pie">Debajo</p>}
        >
            <form data-prueba="formulario" />
        </AuthDosColumnasLayout>,
    );
    const tarjeta = clasesCon(html, 'shadow-tarjeta-acceso');
    const inicio = html.indexOf('shadow-tarjeta-acceso');

    expect(tarjeta).toEqual(
        expect.arrayContaining(['rounded-2xl', 'border', 'bg-card']),
    );
    expect(html.indexOf('<h1')).toBeGreaterThan(inicio);
    expect(html.indexOf('data-prueba="formulario"')).toBeGreaterThan(
        html.indexOf('</h1>'),
    );
    expect(html.indexOf('data-prueba="pie"')).toBeGreaterThan(
        html.indexOf('data-prueba="formulario"'),
    );
    expect(html).not.toContain('text-saludo');
});

test('el saludo opcional va sobre el título en Instrument Serif con el salvia de la marca a 24 px', () => {
    const html = renderToStaticMarkup(
        <AuthDosColumnasLayout title="Iniciar sesión" saludo="Hola de nuevo">
            <form />
        </AuthDosColumnasLayout>,
    );

    expect(clasesDe(html, 'Hola de nuevo')).toEqual(
        expect.arrayContaining([
            'font-acento',
            'italic',
            'text-saludo',
            'text-logo-cas',
        ]),
    );
    expect(html.indexOf('Hola de nuevo')).toBeLessThan(html.indexOf('<h1'));
});

test('el layout no escribe colores literales e importa solo la cursiva de Instrument Serif', () => {
    expect(fuente).not.toMatch(/#[0-9a-f]{3,8}\b/i);
    expect(fuente).not.toMatch(/rgba?\(/);
    expect(fuente).toContain(
        "import '@fontsource/instrument-serif/400-italic.css';",
    );
});
