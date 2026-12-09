import { expect, test } from 'vite-plus/test';
import { validar } from './validacion';

// Rojo esperado hasta T607: workers/asistente/src/validacion.ts (FR-023, R-126,
// contracts/asistente §2).

const valida = {
    pregunta: '¿Hasta cuándo puedo postular?',
    historial: [
        { rol: 'usuario', texto: 'Hola' },
        { rol: 'asistente', texto: 'Hola, ¿en qué te ayudo?' },
    ],
    municipalidad: 'munipampa',
    convocatoria: 101,
};

test('una petición válida devuelve la pregunta recortada y los demás campos tipados', () => {
    expect(validar({ ...valida, pregunta: '  ¿Hay plazas?  ' })).toEqual({
        ok: true,
        peticion: { ...valida, pregunta: '¿Hay plazas?' },
    });
});

test('sin historial, municipalidad ni convocatoria, quedan vacíos o nulos', () => {
    expect(validar({ pregunta: '¿Cómo creo mi cuenta?' })).toEqual({
        ok: true,
        peticion: {
            pregunta: '¿Cómo creo mi cuenta?',
            historial: [],
            municipalidad: null,
            convocatoria: null,
        },
    });
});

test.each([
    ['vacía', ''],
    ['de solo espacios', '   \n '],
    ['que no es texto', 42],
])('una pregunta %s es inválida', (_caso, pregunta) => {
    expect(validar({ ...valida, pregunta })).toMatchObject({
        ok: false,
        error: 'validacion',
    });
});

test('500 caracteres pasan y 501 se rechazan como «largo»', () => {
    expect(validar({ ...valida, pregunta: 'a'.repeat(500) }).ok).toBe(true);
    expect(validar({ ...valida, pregunta: 'a'.repeat(501) })).toEqual({
        ok: false,
        error: 'largo',
        mensaje: 'Escribe tu pregunta en 500 caracteres como máximo.',
    });
});

test.each([
    [
        '7 turnos',
        Array.from({ length: 7 }, () => ({ rol: 'usuario', texto: 'hola' })),
    ],
    [
        'un turno de 501 caracteres',
        [{ rol: 'usuario', texto: 'a'.repeat(501) }],
    ],
    ['un rol desconocido', [{ rol: 'sistema', texto: 'hola' }]],
    ['un turno sin texto', [{ rol: 'usuario' }]],
    ['algo que no es una lista', 'hola'],
])('un historial con %s es inválido', (_caso, historial) => {
    expect(validar({ ...valida, historial })).toMatchObject({
        ok: false,
        error: 'validacion',
    });
});

test('6 turnos de 500 caracteres son válidos', () => {
    const historial = Array.from({ length: 6 }, (_, indice) => ({
        rol: indice % 2 === 0 ? 'usuario' : 'asistente',
        texto: 'a'.repeat(500),
    }));

    expect(validar({ ...valida, historial }).ok).toBe(true);
});

test.each([
    ['con mayúsculas', 'MuniPampa'],
    ['corta', 'ab'],
    ['con espacios', 'muni pampa'],
    ['de 41 caracteres', 'a'.repeat(41)],
    ['que no es texto', 7],
])('una municipalidad %s es inválida', (_caso, municipalidad) => {
    expect(validar({ ...valida, municipalidad })).toMatchObject({
        ok: false,
        error: 'validacion',
    });
});

test.each([
    ['decimal', 1.5],
    ['cero', 0],
    ['negativa', -3],
    ['en texto', '101'],
])('una convocatoria %s es inválida', (_caso, convocatoria) => {
    expect(validar({ ...valida, convocatoria })).toMatchObject({
        ok: false,
        error: 'validacion',
    });
});

test('un cuerpo que no es un objeto es inválido', () => {
    expect(validar(null)).toMatchObject({ ok: false, error: 'validacion' });
    expect(validar('¿pregunta?')).toMatchObject({
        ok: false,
        error: 'validacion',
    });
});
