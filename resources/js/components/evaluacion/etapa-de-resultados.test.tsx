import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import EtapaDeResultados, {
    pasosDeLaEtapa,
} from '@/components/evaluacion/etapa-de-resultados';
import type { EtapaDelPanel } from '@/types/evaluacion';

// FR-016 a FR-024: avance de la etapa, botones deshabilitados con su motivo y errores anunciados.

const ARGUMENTOS = { municipalidad: 'huamanga', convocatoria: 9 };

const BASE: EtapaDelPanel = {
    etapa: 'curricular',
    etiqueta: 'Evaluación curricular',
    avance: { total: 2, evaluadas: 2, por_puesto: [] },
    ventana: { inicio: null, fin: null, abierta: true, motivo: null },
    puede: {
        evaluar: true,
        generar_acta: true,
        subir_escaneo: false,
        publicar: false,
    },
    motivos: {
        generar_acta: null,
        subir_escaneo: 'Primero genera el acta.',
        publicar:
            'Falta el acta firmada: falta subir el escaneo y esperar su verificación.',
    },
    acta: null,
    publicacion_vigente: null,
    reclamos: { presentados: 0, fundados_sin_publicar: 0 },
    plazo_sugerido: null,
};

function dibujar(etapa: EtapaDelPanel, esRrhh = true): string {
    return renderToStaticMarkup(
        <EtapaDeResultados
            etapa={etapa}
            argumentos={ARGUMENTOS}
            maximoBytes={20971520}
            esRrhh={esRrhh}
        />,
    );
}

test('lista los cinco pasos, de la evaluación al plazo de reclamos', () => {
    expect(pasosDeLaEtapa(BASE).map((paso) => paso.clave)).toEqual([
        'evaluacion',
        'acta',
        'escaneo',
        'publicacion',
        'reclamos',
    ]);
    expect(pasosDeLaEtapa(BASE)[0]).toMatchObject({
        hecho: true,
        detalle: '2 de 2 evaluadas',
    });
});

test('sin acta ofrece «Generar acta» y no el escaneo; publicar queda deshabilitado con su motivo', () => {
    const html = dibujar(BASE);

    expect(html).toContain('Generar acta');
    expect(html).not.toContain('type="file"');
    expect(html).toMatch(
        /<button[^>]*disabled=""[^>]*>[^<]*(<[^>]*>)*Publicar resultados/,
    );
    expect(html).toContain('Falta el acta firmada');
});

test('con el acta vigente y el PDF listo muestra la descarga con su enlace de Wayfinder y el escaneo', () => {
    const html = dibujar({
        ...BASE,
        puede: { ...BASE.puede, subir_escaneo: true },
        motivos: { ...BASE.motivos, subir_escaneo: null },
        acta: {
            id: 5,
            numero: 1,
            vigente: true,
            pdf_listo: true,
            escaneo: null,
        },
    });

    expect(html).toContain(
        'href="/huamanga/seleccion/convocatorias/9/actas/5"',
    );
    expect(html).toContain('Descargar acta N.° 1');
    expect(html).toContain('type="file"');
    expect(html).toContain('Subir escaneo');
});

test('un escaneo rechazado se anuncia con su motivo y un escaneo verificado habilita publicar', () => {
    const rechazado = dibujar({
        ...BASE,
        acta: {
            id: 5,
            numero: 1,
            vigente: true,
            pdf_listo: true,
            escaneo: {
                id: 8,
                estado: 'rechazado',
                sha256: null,
                motivo: 'No es un PDF válido.',
            },
        },
    });
    const verificado = dibujar({
        ...BASE,
        puede: { ...BASE.puede, publicar: true },
        motivos: { ...BASE.motivos, publicar: null },
        acta: {
            id: 5,
            numero: 1,
            vigente: true,
            pdf_listo: true,
            escaneo: {
                id: 8,
                estado: 'verificado',
                sha256: 'abc',
                motivo: null,
            },
        },
    });

    expect(rechazado).toContain('role="alert"');
    expect(rechazado).toContain('No es un PDF válido.');
    expect(verificado).not.toMatch(
        /<button[^>]*disabled=""[^>]*>[^<]*(<[^>]*>)*Publicar resultados/,
    );
    expect(verificado).toContain('Reemplazar escaneo');
});

test('el comité sin rol de RRHH solo descarga el acta', () => {
    const html = dibujar(
        {
            ...BASE,
            acta: {
                id: 5,
                numero: 1,
                vigente: true,
                pdf_listo: true,
                escaneo: null,
            },
        },
        false,
    );

    expect(html).toContain('Descargar acta en PDF');
    expect(html).not.toContain('Generar acta');
    expect(html).not.toContain('Publicar resultados');
});

test('tras publicar, el paso de reclamos muestra el plazo en hora de Lima', () => {
    const pasos = pasosDeLaEtapa({
        ...BASE,
        publicacion_vigente: {
            numero: 1,
            publicada_en: '2026-12-10T15:00:00Z',
            reclamos_inicio_en: '2026-12-11T13:00:00Z',
            reclamos_fin_en: '2026-12-11T17:00:00Z',
        },
    });

    expect(pasos[3].hecho).toBe(true);
    expect(pasos[4].detalle).toBe(
        'desde el 11/12/2026 08:00 hasta las 11:59:59 del 11/12/2026',
    );
});

test('los finales piden el plazo de reclamos en hora de Lima con la propuesta del día siguiente; la curricular no', () => {
    const finales = dibujar({
        ...BASE,
        etapa: 'finales',
        etiqueta: 'Resultados finales',
        plazo_sugerido: { inicio: '2026-12-09T08:00', fin: '2026-12-09T11:59' },
    });

    expect(finales).toContain('Plazo de reclamos (hora de Lima)');
    expect(finales).toContain('type="datetime-local"');
    expect(finales).toContain('name="reclamos_inicio"');
    expect(finales).toContain('value="2026-12-09T08:00"');
    expect(finales).toContain('value="2026-12-09T11:59"');
    expect(finales).toContain('<label');
    expect(dibujar(BASE)).not.toContain('datetime-local');
});

test('muestra cuántos reclamos hay por resolver y por publicar, con el enlace a la bandeja', () => {
    const html = dibujar({
        ...BASE,
        reclamos: { presentados: 2, fundados_sin_publicar: 1 },
    });

    expect(html).toContain('2 por resolver');
    expect(html).toContain('1 fundado con corrección sin publicar');
    expect(html).toContain(
        'href="/huamanga/seleccion/convocatorias/9/reclamos"',
    );
    expect(dibujar(BASE)).toContain('ninguno por resolver');
});
