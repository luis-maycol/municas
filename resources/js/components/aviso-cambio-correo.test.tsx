import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import AvisoCambioCorreo from '@/components/aviso-cambio-correo';

test('el correo pendiente va en línea con el texto, sin salto antes de «. Abre…»', () => {
    const html = renderToStaticMarkup(
        <AvisoCambioCorreo
            id="email-pendiente"
            emailPendiente="nuevo@correo.pe"
        />,
    );

    // AlertDescription es una rejilla: cada hijo directo ocupa su propia fila.
    expect(html).toMatch(
        /<p[^>]*>Pediste cambiar tu correo a <strong>nuevo@correo\.pe<\/strong>\. Abre el enlace/,
    );
});
