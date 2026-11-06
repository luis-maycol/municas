import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import LlamadaFinal from '@/components/landing/llamada-final';

function llamadaFinal(): string {
    return renderToStaticMarkup(
        <LlamadaFinal
            correoContacto="ventas@municas.pe"
            marca="marca-cifrada"
            politicaVersion="2026-11"
            conservacionMeses={12}
        />,
    );
}

test('la llamada final ofrece el formulario de demo en lugar del mailto', () => {
    const html = llamadaFinal();

    expect(html).toContain('id="demo"');
    expect(html).toMatch(/<form[^>]*action="\/demo"[^>]*method="post"/);
    expect(html).not.toContain('subject=');
    expect(html).toContain('Enviar solicitud');
});

test('cada campo del formulario de demo tiene su etiqueta visible', () => {
    const html = llamadaFinal();

    for (const [id, etiqueta] of [
        ['demo-nombre', 'Nombre y apellidos'],
        ['demo-cargo', 'Cargo'],
        ['demo-municipalidad_declarada', 'Municipalidad'],
        ['demo-correo', 'Correo'],
        ['demo-celular', 'Celular (opcional)'],
        ['demo-mensaje', '¿Qué necesitas?'],
    ]) {
        expect(html).toContain(`for="${id}">${etiqueta}</label>`);
        expect(html).toContain(`id="${id}"`);
    }
});

test('la trampa anti-spam queda fuera del orden de tabulación y oculta a lectores de pantalla', () => {
    const html = llamadaFinal();
    const trampa = html.match(
        /<div aria-hidden="true"[^>]*>(?:(?!<\/div>).)*<\/div>/s,
    )?.[0];

    expect(trampa).toBeDefined();
    expect(trampa).toContain('name="sitio_web"');
    expect(trampa).toContain('tabindex="-1"');
    expect(trampa).toContain('autoComplete="off"');
    expect(html).toContain(
        '<input type="hidden" name="marca" value="marca-cifrada"/>',
    );
});

test('avisa del plazo de conservación y del correo para pedir la eliminación antes', () => {
    const html = llamadaFinal();

    expect(html).toContain('Guardamos tus datos de contacto 12');
    expect(html).toMatch(
        /<a href="mailto:ventas@municas\.pe"[^>]*>ventas@municas\.pe<\/a>/,
    );
    expect(html).toContain('2026-11');
});
