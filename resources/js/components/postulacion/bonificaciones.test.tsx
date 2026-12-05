import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import Bonificaciones from '@/components/postulacion/bonificaciones';

// FR-018: solo las activas en la convocatoria, opcionales, con su porcentaje y su sustento.

const PROPS = {
    ruta: ['carmen-alto', 41] as [string, number],
    marcadas: [] as string[],
    revision: 3,
    sustentos: [],
    limites: {
        archivo_bytes: 10_485_760,
        expediente_bytes: 52_428_800,
        archivos: 40,
        usado_bytes: 0,
        usados: 0,
    },
    editable: true,
};

test('sin bonificaciones activas la sección no aparece', () => {
    expect(
        renderToStaticMarkup(
            <Bonificaciones
                {...PROPS}
                activas={{ discapacidad: false, ffaa: false }}
            />,
        ),
    ).toBe('');
});

test('ofrece solo la activa, con su ley y porcentaje, y sin subida mientras no esté marcada', () => {
    const html = renderToStaticMarkup(
        <Bonificaciones
            {...PROPS}
            activas={{ discapacidad: false, ffaa: true }}
        />,
    );

    expect(html).toContain('Licenciado de las Fuerzas Armadas');
    expect(html).toContain('10 %');
    expect(html).toContain('Ley 29248');
    expect(html).not.toContain('Persona con discapacidad');
    expect(html).not.toContain('type="file"');
});

test('una marcada y guardada muestra su subida de sustento', () => {
    const html = renderToStaticMarkup(
        <Bonificaciones
            {...PROPS}
            marcadas={['discapacidad']}
            activas={{ discapacidad: true, ffaa: true }}
        />,
    );

    expect(html).toContain('15 %');
    expect(html).toContain('Ley 29973');
    expect(html.match(/type="file"/g)).toHaveLength(1);
});
