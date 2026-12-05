import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import { EliminarCuenta } from '@/pages/postulante/perfil/index';

const MOTIVO =
    'Tienes postulaciones enviadas en convocatorias abiertas. Retíralas o espera a que cierren para eliminar tu cuenta.';

test('bloqueada, muestra el motivo en lugar del botón', () => {
    const html = renderToStaticMarkup(
        <EliminarCuenta pendiente={false} bloqueo={MOTIVO} />,
    );

    expect(html).toContain(MOTIVO);
    expect(html).not.toContain('Solicitar eliminación');
});

test('sin bloqueo, ofrece solicitarla', () => {
    const html = renderToStaticMarkup(
        <EliminarCuenta pendiente={false} bloqueo={null} />,
    );

    expect(html).toContain('Solicitar eliminación');
});
