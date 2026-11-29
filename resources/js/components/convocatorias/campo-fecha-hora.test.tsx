import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import CampoFechaHora, {
    unirFechaYHora,
} from '@/components/convocatorias/campo-fecha-hora';

test('al elegir solo la fecha, el inicio queda a las 00:00 y el fin a las 23:59', () => {
    expect(unirFechaYHora('2026-12-14', '', false)).toBe('2026-12-14T00:00');
    expect(unirFechaYHora('2026-12-14', '', true)).toBe('2026-12-14T23:59');
    expect(unirFechaYHora('2026-12-14', '08:30', true)).toBe(
        '2026-12-14T08:30',
    );
    expect(unirFechaYHora('', '23:59', true)).toBe('');
});

test('una etapa sin fecha muestra la hora por defecto y no envía valor', () => {
    const inicio = renderToStaticMarkup(
        <CampoFechaHora
            id="resultados_finales_en"
            name="resultados_finales_en"
            valor={null}
            etiqueta="Resultados finales"
            invalido={false}
        />,
    );
    const fin = renderToStaticMarkup(
        <CampoFechaHora
            id="postulacion_cierre_en"
            name="postulacion_cierre_en"
            valor={null}
            etiqueta="Postulación, Cierre"
            esFin
            invalido={false}
        />,
    );

    expect(inicio).toMatch(/type="time"[^>]*value="00:00"/);
    expect(inicio).toMatch(
        /type="hidden" name="resultados_finales_en" value=""/,
    );
    expect(fin).toMatch(/type="time"[^>]*value="23:59"/);
});

test('una etapa guardada conserva su fecha y su hora', () => {
    const html = renderToStaticMarkup(
        <CampoFechaHora
            id="difusion_inicio_en"
            name="difusion_inicio_en"
            valor="2026-12-01T08:15"
            etiqueta="Difusión, Inicio"
            invalido={false}
        />,
    );

    expect(html).toMatch(/type="date"[^>]*value="2026-12-01"/);
    expect(html).toMatch(/type="time"[^>]*value="08:15"/);
    expect(html).toContain('value="2026-12-01T08:15"');
});
