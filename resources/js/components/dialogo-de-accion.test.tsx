import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import DialogoDeAccion from '@/components/dialogo-de-accion';

const accion = { action: '/acciones', method: 'post' } as const;

test('con un motivo, el disparador queda deshabilitado y lo anuncia', () => {
    const html = renderToStaticMarkup(
        <DialogoDeAccion
            disparador="Desactivar"
            titulo="¿Desactivar?"
            descripcion="Perderá el acceso."
            accion={accion}
            etiquetaConfirmar="Desactivar"
            motivoDeshabilitado="motivo-solo-lectura"
        />,
    );

    expect(html).toContain('disabled=""');
    expect(html).toContain('aria-describedby="motivo-solo-lectura"');
    expect(html).not.toContain('aria-haspopup="dialog"');
});

test('sin motivo, el disparador abre el diálogo', () => {
    const html = renderToStaticMarkup(
        <DialogoDeAccion
            disparador="Desactivar"
            titulo="¿Desactivar?"
            descripcion="Perderá el acceso."
            accion={accion}
            etiquetaConfirmar="Desactivar"
        />,
    );

    expect(html).not.toContain('disabled=""');
    expect(html).toContain('aria-haspopup="dialog"');
});
