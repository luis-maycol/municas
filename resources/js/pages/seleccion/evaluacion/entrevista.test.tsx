import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import Entrevista from '@/pages/seleccion/evaluacion/entrevista';
import type { PropsDeLaEntrevista } from '@/types/evaluacion';

// R-116, FR-040: tarjetas de aptos con cuatro campos y su máximo visible, suma y estado, el
// bloqueo que deshabilita el guardado y la casilla «No se presentó».

// Errores de la página: sobreviven al remonte de la tarjeta que provoca la recarga (FR-039).
let erroresDePagina: Record<string, string> = {};

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
    setLayoutProps: () => undefined,
    usePage: () => ({
        props: { municipalidadSlug: 'huamanga', errors: erroresDePagina },
    }),
}));

const BASE: PropsDeLaEntrevista = {
    convocatoria: {
        id: 9,
        codigo: 'CAS 006-2026',
        estado_efectivo: 'en_evaluacion',
    },
    maximo: 5000,
    minimo: 3000,
    maximos: {
        experiencia: 1250,
        conocimiento: 1250,
        cultura: 1250,
        razonamiento: 1250,
    },
    avance: { registradas: 1, total: 2 },
    puestos: [
        {
            id: 3,
            cargo: 'Chofer',
            aptos: [
                {
                    id: 41,
                    codigo: 'ABCDE-12345',
                    nombres: 'Ana Quispe',
                    version: 2,
                    estado_entrevista: 'aprobada',
                    estado_etiqueta: 'Aprobada',
                    criterios: {
                        experiencia: 1000,
                        conocimiento: 800,
                        cultura: 700,
                        razonamiento: 600,
                    },
                    suma: 3100,
                    reclamo_fundado: null,
                },
                {
                    id: 42,
                    codigo: 'FGHIJ-67890',
                    nombres: 'Luis Rojas',
                    version: 1,
                    estado_entrevista: 'pendiente',
                    estado_etiqueta: 'Pendiente',
                    criterios: {
                        experiencia: null,
                        conocimiento: null,
                        cultura: null,
                        razonamiento: null,
                    },
                    suma: null,
                    reclamo_fundado: null,
                },
            ],
        },
    ],
    bloqueo: null,
    puede_evaluar: true,
    corregible_por_reclamo: false,
};

test('cada apto trae sus cuatro campos con el máximo visible y su puntaje guardado', () => {
    const html = renderToStaticMarkup(<Entrevista {...BASE} />);

    expect(html).toContain('ABCDE-12345');
    expect(html).toContain('Ana Quispe');
    expect(html).toContain('1 de 2 entrevistas registradas');

    for (const nombre of [
        'criterios.experiencia',
        'criterios.conocimiento',
        'criterios.cultura',
        'criterios.razonamiento',
    ]) {
        expect(html).toContain(`name="${nombre}"`);
    }

    expect(html).toContain('Máximo 12,50');
    expect(html).toContain('value="10,00"');
    expect(html).toContain('value="6,00"');
    expect(html).toContain('<label');
    expect(html).toContain('Conocimiento del puesto');
});

test('muestra la suma y el estado calculados con el mínimo, y «Pendiente» sin puntajes', () => {
    const html = renderToStaticMarkup(<Entrevista {...BASE} />);

    expect(html).toContain('31,00');
    expect(html).toContain('Aprobada');
    expect(html).toContain('mínimo 30,00');
    expect(html).toContain('Pendiente');
});

test('el bloqueo deshabilita el guardado y los campos, y muestra su motivo', () => {
    const motivo = 'Hay 1 reclamo sin resolver de la evaluación curricular.';
    const html = renderToStaticMarkup(
        <Entrevista {...BASE} bloqueo={motivo} puede_evaluar={false} />,
    );

    expect(html).toContain(motivo);
    expect(html).toContain('Todavía no se puede registrar');
    expect(html).toMatch(/<button[^>]*disabled=""[^>]*>Guardar entrevista/);
    expect(html).toMatch(
        /<input[^>]*disabled=""[^>]*name="criterios.experiencia"/,
    );
});

test('trae la casilla «No se presentó» y la marca si ya se registró así', () => {
    const noSePresento = {
        ...BASE,
        puestos: [
            {
                ...BASE.puestos[0],
                aptos: [
                    {
                        ...BASE.puestos[0].aptos[1],
                        estado_entrevista: 'no_se_presento' as const,
                    },
                ],
            },
        ],
    };
    const html = renderToStaticMarkup(<Entrevista {...noSePresento} />);

    expect(html).toContain('name="no_se_presento"');
    expect(html).toContain('No se presentó');
    expect(html).toMatch(/name="no_se_presento"[^>]*checked=""/);
});

test('avisa de forma persistente cuando otro miembro guardó antes la entrevista', () => {
    const mensaje =
        'Otro miembro del comité guardó cambios en esta evaluación mientras estaba abierta. Recargamos la ficha con lo último guardado; conviene revisarla y volver a marcar si hace falta.';

    erroresDePagina = {};
    expect(renderToStaticMarkup(<Entrevista {...BASE} />)).not.toContain(
        'La entrevista cambió',
    );

    erroresDePagina = { version: mensaje };
    const html = renderToStaticMarkup(<Entrevista {...BASE} />);
    erroresDePagina = {};

    expect(html).toContain(mensaje);
    expect(html).toContain('La entrevista cambió mientras estaba abierta');
    expect(html).toContain('role="alert"');
});

test('con la ventana cerrada, un reclamo fundado habilita corregir solo a quien lo presentó', () => {
    const [primero, segundo] = BASE.puestos[0].aptos;
    const html = renderToStaticMarkup(
        <Entrevista
            {...BASE}
            puede_evaluar={false}
            corregible_por_reclamo
            puestos={[
                {
                    ...BASE.puestos[0],
                    aptos: [
                        {
                            ...primero,
                            reclamo_fundado: {
                                id: 7,
                                numero: 'Reclamo N.° 000007',
                            },
                        },
                        segundo,
                    ],
                },
            ]}
        />,
    );

    expect(html).toContain('Reclamo N.° 000007 fundado');
    // La tarjeta del reclamo queda activa; la otra sigue deshabilitada.
    const campos =
        html.match(/<input[^>]*name="criterios.experiencia"[^>]*>/g) ?? [];

    expect(campos).toHaveLength(2);
    expect(
        campos.filter((campo) => campo.includes('disabled=""')),
    ).toHaveLength(1);
});
