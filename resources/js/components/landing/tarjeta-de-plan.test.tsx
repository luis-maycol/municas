import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vite-plus/test';
import TarjetaDePlan, {
    formatearAlmacenamiento,
} from '@/components/landing/tarjeta-de-plan';
import type { PlanPublico } from '@/types';

const estandar: PlanPublico = {
    id: 2,
    nombre: 'Estándar',
    descripcion: 'Distritales con varias áreas que convocan.',
    recomendado: true,
    max_usuarios: 15,
    max_convocatorias_activas: 5,
    max_almacenamiento_mb: 5120,
    precios: {
        mensual: { centimos: 59000, ahorro_porcentaje: null },
        trimestral: { centimos: 168000, ahorro_porcentaje: 5 },
        anual: { centimos: 590000, ahorro_porcentaje: 16 },
    },
};

test('en anual muestra el precio de la BD con formato corto, IGV y el ahorro calculado', () => {
    const html = renderToStaticMarkup(
        <TarjetaDePlan plan={estandar} periodo="anual" />,
    );

    expect(html).toContain('S/ 5,900');
    expect(html).toContain('al año');
    expect(html).toContain('incluye IGV');
    expect(html).toContain('Ahorras 16 % frente al pago mensual');
});

test('en mensual no muestra ahorro', () => {
    const html = renderToStaticMarkup(
        <TarjetaDePlan plan={estandar} periodo="mensual" />,
    );

    expect(html).toContain('S/ 590');
    expect(html).toContain('al mes');
    expect(html).not.toContain('frente al pago mensual');
});

test('el recomendado se marca con texto y los límites se leen completos', () => {
    const html = renderToStaticMarkup(
        <TarjetaDePlan plan={estandar} periodo="trimestral" />,
    );
    const comun = renderToStaticMarkup(
        <TarjetaDePlan
            plan={{ ...estandar, recomendado: false }}
            periodo="trimestral"
        />,
    );

    expect(html).toContain('Recomendado');
    expect(comun).not.toContain('Recomendado');
    expect(html).toContain('por trimestre');
    expect(html).toContain('Hasta 15 usuarios de personal');
    expect(html).toContain('Hasta 5 convocatorias activas');
    expect(html).toContain('5 GB para expedientes');
});

test('el almacenamiento se expresa en GB exactos o en MB', () => {
    expect(formatearAlmacenamiento(1024)).toBe('1 GB');
    expect(formatearAlmacenamiento(20480)).toBe('20 GB');
    expect(formatearAlmacenamiento(1500)).toBe('1500 MB');
});

test('sin forma de pedir la demo la tarjeta no ofrece «Solicitar este plan»', () => {
    const conDemo = renderToStaticMarkup(
        <TarjetaDePlan plan={estandar} periodo="anual" />,
    );
    const sinDemo = renderToStaticMarkup(
        <TarjetaDePlan plan={estandar} periodo="anual" conDemo={false} />,
    );

    expect(conDemo).toContain('href="#demo"');
    expect(sinDemo).not.toContain('Solicitar este plan');
    expect(sinDemo).not.toContain('#demo');
});

test('con trato neutro (panel) el ahorro no tutea', () => {
    const html = renderToStaticMarkup(
        <TarjetaDePlan
            plan={estandar}
            periodo="anual"
            conDemo={false}
            tratoNeutro
        />,
    );

    expect(html).toContain('Ahorro de 16 % frente al pago mensual');
    expect(html).not.toContain('Ahorras');
    expect(html).not.toContain('Solicitar este plan');
});
