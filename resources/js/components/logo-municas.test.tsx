import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import AppLogo from '@/components/app-logo';
import LogoMuniCAS from '@/components/logo-municas';

const SIMPLIFICADO = /<img[^>]*src="\/favicon\.svg"[^>]*width="64"/;
const EMBLEMA = /<img[^>]*src="[^"]*logo-municas-simbolo[^"]*"[^>]*width="690"/;

test('la variante completa trata el símbolo como decorativo y nombra MuniCAS una sola vez', () => {
    const html = renderToStaticMarkup(<LogoMuniCAS />);

    expect(html).toContain('alt=""');
    expect(html).toContain('<span class="sr-only">MuniCAS</span>');
    expect(html).toContain(
        '<span aria-hidden="true"><span class="text-logo-muni">Muni</span><span class="text-logo-cas">CAS</span></span>',
    );
});

test('la variante solo símbolo lleva MuniCAS como texto alternativo', () => {
    const html = renderToStaticMarkup(<LogoMuniCAS variante="simbolo" />);

    expect(html).toContain('alt="MuniCAS"');
    expect(html).not.toContain('Muni</span>');
});

test.each([
    ['menu', 'size-9', SIMPLIFICADO],
    ['cabecera', 'size-10', SIMPLIFICADO],
    ['grande', 'size-16', EMBLEMA],
] as const)(
    'con tamaño %s (%s) se usa el símbolo que corresponde a la regla de 48 px',
    (tamano, clase, simbolo) => {
        const html = renderToStaticMarkup(<LogoMuniCAS tamano={tamano} />);

        expect(html).toMatch(simbolo);
        expect(html).toMatch(new RegExp(`<img[^>]*class="[^"]*\\b${clase}\\b`));
        expect(html.match(/<img/g)).toHaveLength(1);
    },
);

test('en el menú lateral, abierto o contraído, se usa el símbolo simplificado y el nombre mide 20 px', () => {
    const html = renderToStaticMarkup(<AppLogo />);

    expect(html).toMatch(SIMPLIFICADO);
    expect(html).not.toMatch(EMBLEMA);
    expect(html).toMatch(
        /<img[^>]*class="[^"]*\bsize-9\b[^"]*group-data-\[collapsible=icon\]:size-8/,
    );
    expect(html).toMatch(
        /class="[^"]*text-\[20px\][^"]*group-data-\[collapsible=icon\]:sr-only/,
    );
});
