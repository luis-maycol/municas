import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import BotonAsistente from '@/components/portal/asistente/boton-asistente';

// Rojo esperado hasta T613: boton-asistente.tsx (FR-015, FR-026, R-128). Sin DOM en Vitest se
// prueba el marcado del servidor: el botón se pinta solo después de montar en el navegador, así
// que el HTML del SSR no cambia con el asistente encendido ni apagado.

test('encendido, el HTML del servidor no incluye el botón', () => {
    expect(
        renderToStaticMarkup(
            <BotonAsistente
                asistente={{
                    url: '/asistente/preguntar',
                    municipalidad: 'munipampa',
                    convocatoria: 101,
                }}
            />,
        ),
    ).toBe('');
});

test.each([null, ''])('con la URL %j no se pinta nada', (url) => {
    expect(
        renderToStaticMarkup(
            <BotonAsistente
                asistente={{ url, municipalidad: null, convocatoria: null }}
            />,
        ),
    ).toBe('');
});
