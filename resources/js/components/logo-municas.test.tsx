import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import AppLogo from '@/components/app-logo';
import LogoMuniCAS from '@/components/logo-municas';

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

test('en el menú lateral el emblema mide 36 px y el nombre 20 px; al contraerse queda solo favicon.svg', () => {
    const html = renderToStaticMarkup(<AppLogo />);

    expect(html).toMatch(
        /<img[^>]*width="690"[^>]*class="[^"]*\bh-9\b[^"]*group-data-\[collapsible=icon\]:hidden/,
    );
    expect(html).toMatch(
        /<img[^>]*src="\/favicon\.svg"[^>]*class="hidden size-8 [^"]*group-data-\[collapsible=icon\]:block"/,
    );
    expect(html).toMatch(
        /class="[^"]*text-\[20px\][^"]*group-data-\[collapsible=icon\]:sr-only/,
    );
});
