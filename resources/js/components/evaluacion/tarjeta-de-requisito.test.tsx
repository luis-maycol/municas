import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import TarjetaDeRequisito from '@/components/evaluacion/tarjeta-de-requisito';
import type { RequisitoParaEvaluar } from '@/types/evaluacion';

// FR-005, FR-006, FR-040: «No cumple» exige observación; el error se anuncia; texto plano.

const REQUISITO: RequisitoParaEvaluar = {
    id: 7,
    grupo_etiqueta: 'Formación',
    texto: 'Título técnico en administración',
    declaracion: '<b>Cuento</b> con el título.',
    formaciones: [],
    experiencias: [],
    sustentos: [
        {
            id: 11,
            nombre: 'titulo.pdf',
            tamano: 2048,
            estado: 'verificado',
            estado_etiqueta: 'Verificado',
            paginas: 1,
            motivo: null,
            disponible: true,
        },
    ],
};

function tarjeta(
    valor: { cumple: boolean | null; observacion: string },
    error?: string,
): string {
    return renderToStaticMarkup(
        <ul>
            <TarjetaDeRequisito
                requisito={REQUISITO}
                valor={valor}
                error={error}
                alCambiar={() => undefined}
                url={(sustento) => `/sustentos/${sustento}`}
            />
        </ul>,
    );
}

test('sin marcar o con «Cumple» no hay campo de observación', () => {
    expect(tarjeta({ cumple: null, observacion: '' })).not.toContain(
        '<textarea',
    );
    expect(tarjeta({ cumple: true, observacion: '' })).not.toContain(
        '<textarea',
    );
});

test('al elegir «No cumple» aparece la observación y es obligatoria', () => {
    const html = tarjeta({ cumple: false, observacion: '' });

    expect(html).toContain('<textarea');
    expect(html).toContain('required');
    expect(html).toContain('aria-required="true"');
    expect(html).toContain('Observación (obligatoria)');
});

test('el error se anuncia con aria-live y está ligado al campo', () => {
    const html = tarjeta(
        { cumple: false, observacion: '' },
        'Explica por qué este requisito no se cumple.',
    );
    const ligado = /aria-describedby="([^"]+)"/.exec(html)?.[1];

    expect(html).toContain('aria-invalid="true"');
    expect(ligado).toBeDefined();
    expect(html).toContain(`id="${ligado}"`);
    expect(html).toMatch(
        /id="[^"]+-error" aria-live="polite"><p[^>]*>Explica por qué este requisito no se cumple\./,
    );
});

test('los sustentos se abren con un enlace en otra pestaña', () => {
    const html = tarjeta({ cumple: null, observacion: '' });

    expect(html).toContain('target="_blank"');
    expect(html).toContain('rel="noopener noreferrer"');
});

test('los textos libres se muestran como texto plano, sin HTML', () => {
    const html = tarjeta({ cumple: false, observacion: '<img src=x>' });

    expect(html).toContain('&lt;b&gt;Cuento&lt;/b&gt; con el título.');
    expect(html).not.toContain('<b>Cuento');
    expect(html).toContain('&lt;img src=x&gt;');
});
