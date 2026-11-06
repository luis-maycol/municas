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

/** Clases del primer elemento cuyo `class` contiene la clase dada. */
const clasesCon = (html: string, clase: string): string[] =>
    [...html.matchAll(/class="([^"]*)"/g)]
        .map((m) => m[1].split(' '))
        .find((clases) => clases.includes(clase)) ?? [];

test('la variante sobre-oscuro centra el emblema en un círculo blanco con doble aro dorado y el nombre debajo', () => {
    const html = renderToStaticMarkup(<LogoMuniCAS variante="sobre-oscuro" />);

    expect(html).toMatch(EMBLEMA);
    expect(html).not.toMatch(SIMPLIFICADO);
    expect(clasesCon(html, 'flex-col')).toContain('items-center');
    expect(clasesCon(html, 'size-[76px]')).toEqual(
        expect.arrayContaining([
            'lg:size-[104px]',
            'rounded-full',
            'bg-card',
            'shadow-aro-dorado',
        ]),
    );
    expect(clasesCon(html, 'size-16')).toContain('lg:size-[88px]');
    expect(clasesCon(html, 'text-[30px]')).toContain('lg:text-[40px]');
    expect(html).toContain('<span class="sr-only">MuniCAS</span>');
    expect(html).toContain(
        '<span aria-hidden="true"><span class="text-primary-foreground">Muni</span><span class="text-logo-dorado-claro">CAS</span></span>',
    );
    expect(html).not.toContain('text-logo-muni');
});
