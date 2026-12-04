import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import PostulacionesDeSeleccion from '@/pages/seleccion/postulaciones/index';
import type { PropsDeLaLista } from '@/types/seleccion';

vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
    setLayoutProps: () => undefined,
    usePage: () => ({ props: { municipalidadSlug: 'huamanga' } }),
}));

const BASE = '/huamanga/seleccion/convocatorias/9/postulaciones';
const NOTA =
    'Si abres el archivo en Excel, importa la columna DNI como texto para conservar el cero inicial';

const props: PropsDeLaLista = {
    convocatoria: {
        id: 9,
        codigo: 'CAS 006-2026',
        estado_efectivo: 'cerrada',
        estado_etiqueta: 'Cerrada',
        postulacion_cierre_en: '2026-12-15T05:00:00.000000Z',
    },
    cerrada: true,
    conteo: {
        puestos: [{ id: 3, cargo: 'Chofer', enviadas: 1 }],
        total: 1,
        retiradas: 2,
    },
    postulaciones: {
        data: [
            {
                id: 41,
                codigo: 'ABCDE-12345',
                dni: '04567891',
                nombres: 'Ana Quispe',
                puesto: 'Chofer',
                ultimo_envio_en: '2026-12-15T04:59:58.000000Z',
                numero: 2,
                bonificaciones: ['ffaa'],
                sustentos: {
                    total: 3,
                    verificados: 2,
                    en_verificacion: 0,
                    rechazados: 1,
                },
            },
        ],
        total: 1,
        current_page: 1,
        last_page: 1,
        prev_page_url: null,
        next_page_url: null,
    },
    filtros: { puesto: null, buscar: '' },
};

function pagina(cambios: Partial<PropsDeLaLista> = {}): string {
    return renderToStaticMarkup(
        <PostulacionesDeSeleccion {...props} {...cambios} />,
    );
}

test('antes del cierre solo se ve el conteo, sin tabla, filtros ni exportación', () => {
    const html = pagina({ cerrada: false, postulaciones: null });

    expect(html).toContain('Los expedientes se muestran desde el cierre');
    expect(html).toContain('Chofer');
    expect(html).toContain('Retiradas');
    expect(html).not.toContain('Exportar');
    expect(html).not.toContain('Buscar');
    expect(html).not.toContain('Ana Quispe');
});

test('después del cierre hay tabla con encabezados, tarjetas y enlace al expediente', () => {
    const html = pagina();

    expect(html).toContain('<caption');
    expect(html).toContain('scope="col"');
    expect(html).toContain('scope="row"');
    expect(html).toContain('lg:hidden');
    expect(html).toContain('04567891');
    expect(html).toContain('Ana Quispe');
    expect(html).toContain('14/12/2026 23:59:58');
    expect(html).toContain('Licenciado de las Fuerzas Armadas');
    expect(html).toContain('2 verificados, 0 en verificación, 1 rechazado');
    expect(html).toContain(`href="${BASE}/41"`);
});

test('los filtros tienen etiqueta y conservan lo elegido', () => {
    const html = pagina({ filtros: { puesto: 3, buscar: 'quispe' } });

    expect(html).toContain('for="filtro-puesto"');
    expect(html).toContain('for="filtro-buscar"');
    expect(html).toContain('Buscar por DNI o nombre');
    expect(html).toContain('value="quispe"');
    expect(html).toMatch(/<option value="3" selected="">/);
    expect(html).toContain('Quitar filtros');
});

test('el botón Exportar lleva la nota del DNI y respeta el filtro de puesto', () => {
    const html = pagina({ filtros: { puesto: 3, buscar: '' } });

    expect(html).toContain(`href="${BASE}/exportacion?puesto=3"`);
    expect(html).toContain('Exportar');
    expect(html).toContain(NOTA);
    expect(html).toContain('aria-describedby="nota-de-exportacion"');
});

test('sin coincidencias, el estado vacío menciona la búsqueda', () => {
    const html = pagina({
        filtros: { puesto: null, buscar: 'zzz' },
        postulaciones: { ...props.postulaciones!, data: [], total: 0 },
    });

    expect(html).toContain('Ninguna postulación coincide con los filtros');
});
