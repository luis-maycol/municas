import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import AvisoDocumentoPublico from '@/components/convocatorias/aviso-documento-publico';

test('el aviso dice que el documento será público y pide no incluir datos personales', () => {
    const html = renderToStaticMarkup(<AvisoDocumentoPublico />);

    expect(html).toContain(
        'Este documento será público en el portal. No incluyas datos personales.',
    );
    expect(html).toContain('role="note"');
    expect(html).toMatch(/<svg[^>]*aria-hidden="true"/);
});
