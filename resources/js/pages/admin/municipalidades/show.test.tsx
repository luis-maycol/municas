import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import DetalleDeMunicipalidad from '@/pages/admin/municipalidades/show';

// <Head> necesita el gestor de cabecera de la app de Inertia, que no existe en esta prueba.
vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
}));

const html = renderToStaticMarkup(
    <DetalleDeMunicipalidad
        municipalidad={{
            id: 1,
            razon_social: 'Municipalidad Provincial de Huamanga',
            ruc: '20143623042',
            ubigeo: '050101',
            tipo: 'provincial',
            tipo_etiqueta: 'Provincial',
            slug: 'huamanga',
            estado: 'activa',
            estado_etiqueta: 'Activa',
            logo_url: null,
            plan_id: 3,
            plan: 'Provincial',
            plan_visible: true,
            periodo: 'anual',
            periodo_etiqueta: 'Anual',
            precio_pactado_centimos: 1190000,
        }}
        administrador={null}
        puedeReemitir={false}
        cuentasRrhh={[]}
        metricas={{
            usuarios: 3,
            usuarios_activos: 3,
            invitaciones_pendientes: 0,
            convocatorias_activas: 1,
            almacenamiento_bytes: 0,
            plan: {
                nombre: 'Provincial',
                max_usuarios: 50,
                max_convocatorias_activas: 15,
                max_almacenamiento_mb: 20480,
            },
        }}
    />,
);

/**
 * Secciones (por el id de su título) de la columna cuyo atributo `data-columna` se indica,
 * en orden de aparición.
 */
function seccionesDe(columna: string): string[] {
    const inicio = html.indexOf(`data-columna="${columna}"`);
    const fin = html.indexOf('data-columna=', inicio + 1);
    const tramo = html.slice(inicio, fin === -1 ? undefined : fin);

    return [...tramo.matchAll(/aria-labelledby="([^"]+)"/g)].map(
        ([, id]) => id,
    );
}

test('desde 1280 px el detalle va en dos columnas; debajo, en una', () => {
    expect(html).toMatch(/class="[^"]*\bgrid\b[^"]*\bxl:grid-cols-2\b[^"]*"/);
    expect(html).not.toMatch(
        /\b(sm|md|lg):grid-cols-2\b[^"]*"[^>]*data-columna/,
    );
});

test('a la izquierda, la entidad y el plan contratado; a la derecha, uso, estado y RRHH', () => {
    expect(seccionesDe('entidad')).toEqual([
        'datos-titulo',
        'plan-titulo',
        'identificador-titulo',
    ]);
    expect(seccionesDe('operacion')).toEqual([
        'consumo-titulo',
        'estado-titulo',
        'administrador-titulo',
        'cuentas-rrhh-titulo',
    ]);
});

test('el plan contratado tiene su propia sección', () => {
    expect(html).toContain('id="plan-titulo"');
    expect(html).toContain('>Plan contratado</h2>');
});
