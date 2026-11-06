import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import { FormularioDePlan } from '@/components/plan-formulario';
import type { DatosDePlan } from '@/components/plan-formulario';

const accion = { action: '/admin/planes/3', method: 'post' } as const;

const leido: DatosDePlan = {
    id: 3,
    nombre: 'Provincial',
    descripcion: 'Provinciales y distritales grandes.',
    max_convocatorias_activas: 15,
    max_usuarios: 50,
    max_almacenamiento_mb: 20480,
    precio_mensual_centimos: 119000,
    precio_trimestral_centimos: 339000,
    precio_anual_centimos: 1190000,
    visible: true,
    recomendado: false,
    orden: 3,
    version: 1,
};

const AVISO = 'Otra persona cambió este plan mientras lo editabas.';

test('si las props traen una versión más nueva, avisa y sigue enviando la versión leída', () => {
    const html = renderToStaticMarkup(
        <FormularioDePlan
            accion={accion}
            plan={leido}
            planActual={{
                ...leido,
                precio_mensual_centimos: 120000,
                version: 2,
            }}
            etiquetaDelBoton="Guardar cambios"
            alRecargar={() => {}}
        />,
    );

    expect(html).toContain(AVISO);
    expect(html).toContain('role="alert"');
    expect(html).toMatch(/name="version" value="1"/);
    expect(html).toContain('value="1190.00"');
});

test('con la misma versión no muestra el aviso', () => {
    const html = renderToStaticMarkup(
        <FormularioDePlan
            accion={accion}
            plan={leido}
            planActual={leido}
            etiquetaDelBoton="Guardar cambios"
            alRecargar={() => {}}
        />,
    );

    expect(html).not.toContain(AVISO);
    expect(html).toMatch(/name="version" value="1"/);
});
