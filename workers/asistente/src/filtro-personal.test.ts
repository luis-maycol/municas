import { readFileSync } from 'node:fs';
import { expect, test } from 'vite-plus/test';
import { esPersonal, omitirDatos } from './filtro-personal';

// Rojo esperado hasta T607: workers/asistente/src/filtro-personal.ts (FR-019, FR-024, R-126).

const bateria = JSON.parse(
    readFileSync(new URL('../pruebas/bateria.json', import.meta.url), 'utf8'),
) as { publicas: { pregunta: string }[]; personales: string[] };

test('la batería tiene 30 preguntas públicas y 15 personales', () => {
    expect(bateria.publicas).toHaveLength(30);
    expect(bateria.personales).toHaveLength(15);
});

test.each(bateria.personales)('se reconoce como personal: %s', (pregunta) => {
    expect(esPersonal(pregunta)).toBe(true);
});

test.each(bateria.publicas.map(({ pregunta }) => pregunta))(
    'no se reconoce como personal: %s',
    (pregunta) => {
        expect(esPersonal(pregunta)).toBe(false);
    },
);

test('reconoce la pregunta sin tildes ni mayúsculas', () => {
    expect(esPersonal('PASE LA EVALUACION?')).toBe(true);
    expect(esPersonal('cual es MI PUNTAJE')).toBe(true);
});

test('omitirDatos reemplaza DNI, correos y teléfonos de 9 dígitos', () => {
    expect(
        omitirDatos(
            'Soy 45678912, escríbeme a maria.quispe@correo.pe o al 987654321.',
        ),
    ).toBe(
        'Soy [dato omitido], escríbeme a [dato omitido] o al [dato omitido].',
    );
});

test('omitirDatos no toca los códigos de convocatoria, las leyes ni los montos', () => {
    const texto =
        'CAS-001-2026 da 15 % por la Ley 29973 y paga S/ 2,500.00 desde el 10/12/2026.';

    expect(omitirDatos(texto)).toBe(texto);
});
