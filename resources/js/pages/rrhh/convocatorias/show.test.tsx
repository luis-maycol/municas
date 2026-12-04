import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test, vi } from 'vite-plus/test';
import DetalleDeConvocatoria from '@/pages/rrhh/convocatorias/show';
import type { ConvocatoriaDelPanel } from '@/types/convocatorias';

const pagina = vi.hoisted(() => ({
    errors: {} as Record<string, string>,
}));

// <Head> y setLayoutProps necesitan la app de Inertia, que no existe en esta prueba.
vi.mock('@inertiajs/react', async (original) => ({
    ...(await original<typeof import('@inertiajs/react')>()),
    Head: () => null,
    setLayoutProps: () => undefined,
    usePage: () => ({
        props: {
            municipalidadSlug: 'huamanga',
            municipalidadEstado: 'activa',
            errors: pagina.errors,
        },
    }),
}));

const FALTANTE = 'Faltan las bases en PDF verificadas.';

function detalle(estado: 'borrador' | 'publicada'): string {
    pagina.errors = { 'faltantes.0': FALTANTE };
    const convocatoria: ConvocatoriaDelPanel = {
        id: 7,
        codigo: 'CAS 001-2026',
        objeto: 'Objeto',
        version: 3,
        estado,
        estado_efectivo: estado,
        estado_etiqueta: estado === 'borrador' ? 'Borrador' : 'Publicada',
        bonificacion_discapacidad: false,
        bonificacion_ffaa: false,
        publicada_en: null,
        postulacion_inicio_en: null,
        postulacion_cierre_en: null,
        afectada_por_suspension: false,
        puestos: [],
    };

    return renderToStaticMarkup(
        <DetalleDeConvocatoria
            convocatoria={convocatoria}
            edicion={estado === 'borrador' ? 'libre' : 'con_fe_de_erratas'}
            grupos={[]}
            cargos={[]}
            cronograma={{}}
            evaluacion={{ curricular: null, entrevista: null }}
            comite={[]}
            personal={[]}
            documentos={[]}
            comunicados={[]}
            faltantes_para_publicar={estado === 'borrador' ? [FALTANTE] : []}
            prorroga={{ disponible: false, reapertura: false }}
            documento_max_bytes={52428800}
            hora_servidor="2026-11-30T15:00:00.000Z"
        />,
    );
}

test('al rechazar la publicación de un borrador incompleto, el aviso dice que aún no se puede publicar', () => {
    const html = detalle('borrador');

    expect(html).toContain('No se publicó');
    expect(html).toContain('Aún no se puede publicar. Falta:');
    expect(html).toContain(FALTANTE);
    expect(html).not.toContain(
        'La convocatoria publicada debe seguir completa',
    );
});

test('en una convocatoria publicada, el aviso sigue diciendo que debe seguir completa', () => {
    const html = detalle('publicada');

    expect(html).toContain('El cambio no se guardó');
    expect(html).toContain('La convocatoria publicada debe seguir completa:');
});

test('la pestaña «Postulaciones» aparece solo fuera del borrador', () => {
    expect(detalle('publicada')).toContain('id="pestana-postulaciones"');
    expect(detalle('borrador')).not.toContain('id="pestana-postulaciones"');
});
