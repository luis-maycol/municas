import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import AvisoDeRetiro from '@/components/postulacion/aviso-de-retiro';

test('retirada y en plazo: avisa que hoy no se evalúa y que puede volver a enviarla, con rol de alerta', () => {
    const html = renderToStaticMarkup(
        <AvisoDeRetiro estado="retirada" enPlazo paso="revision" />,
    );

    expect(html).toContain('role="alert"');
    expect(html).toContain(
        'Retiraste tu postulación. Hoy no se está evaluando. Puedes volver a enviarla hasta el cierre.',
    );
});

test('retirada después del cierre: dice que la convocatoria ya cerró y no se toma en cuenta', () => {
    const html = renderToStaticMarkup(
        <AvisoDeRetiro estado="retirada" enPlazo={false} paso="datos" />,
    );

    expect(html).toContain('role="alert"');
    expect(html).toContain(
        'Retiraste tu postulación y la convocatoria ya cerró; no se tomará en cuenta.',
    );
    expect(html).not.toContain('Puedes volver a enviarla');
});

test('con otro estado no muestra nada', () => {
    expect(
        renderToStaticMarkup(
            <AvisoDeRetiro estado="enviada" enPlazo paso="revision" />,
        ),
    ).toBe('');
    expect(
        renderToStaticMarkup(
            <AvisoDeRetiro estado="borrador" enPlazo paso="datos" />,
        ),
    ).toBe('');
});

test('en Confirmación no se repite: lo dice el recuadro del paso', () => {
    for (const enPlazo of [true, false]) {
        expect(
            renderToStaticMarkup(
                <AvisoDeRetiro
                    estado="retirada"
                    enPlazo={enPlazo}
                    paso="confirmacion"
                />,
            ),
        ).toBe('');
    }
});

test('se muestra en los pasos 1 a 5', () => {
    for (const paso of [
        'puesto',
        'datos',
        'declaraciones',
        'expediente',
        'revision',
    ] as const) {
        expect(
            renderToStaticMarkup(
                <AvisoDeRetiro estado="retirada" enPlazo paso={paso} />,
            ),
        ).toContain('role="alert"');
    }
});
