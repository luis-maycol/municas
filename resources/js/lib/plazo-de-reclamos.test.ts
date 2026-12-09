import { expect, test } from 'vite-plus/test';
import {
    descripcionDelPlazo,
    estadoDelPlazo,
    horaFinDelPlazo,
    propuestaDePlazo,
    textoDeFinDePlazo,
    textoPlazoPorAbrir,
    textoPuedesReclamar,
} from '@/lib/plazo-de-reclamos';

// FR-029, R-115: la propuesta por defecto es el día siguiente a la publicación, de 08:00 a
// 11:59 de Lima; el fin ingresado es el último minuto incluido.

test('la propuesta es el día siguiente a la publicación, de 08:00 a 11:59 de Lima', () => {
    expect(propuestaDePlazo('2026-12-10T15:00:00Z')).toEqual({
        inicio: '2026-12-11T08:00',
        fin: '2026-12-11T11:59',
    });
});

test('a las 23:30 de Lima el día siguiente es el de Lima y no el de UTC', () => {
    // 23:30 del 10/12 en Lima son las 04:30 UTC del 11/12: sumar un día en UTC daría el 12/12.
    expect(propuestaDePlazo('2026-12-11T04:30:00Z')).toEqual({
        inicio: '2026-12-11T08:00',
        fin: '2026-12-11T11:59',
    });
});

test('en la madrugada de Lima el día siguiente sigue siendo el de Lima', () => {
    // 00:10 del 11/12 en Lima son las 05:10 UTC del mismo día.
    expect(propuestaDePlazo('2026-12-11T05:10:00Z').inicio).toBe(
        '2026-12-12T08:00',
    );
});

test('la propuesta cruza el fin de mes y de año', () => {
    expect(propuestaDePlazo('2026-12-31T20:00:00Z').inicio).toBe(
        '2027-01-01T08:00',
    );
});

test('las horas por defecto se pueden cambiar', () => {
    expect(
        propuestaDePlazo('2026-12-10T15:00:00Z', {
            inicio: '09:30',
            fin: '13:15',
        }),
    ).toEqual({ inicio: '2026-12-11T09:30', fin: '2026-12-11T13:15' });
});

test('el fin guardado es el minuto siguiente y se muestra como «hasta las 11:59:59»', () => {
    // 12:00 de Lima del 11/12 es el minuto siguiente al último incluido (11:59).
    expect(horaFinDelPlazo('2026-12-11T17:00:00Z')).toBe('11:59:59');
    expect(textoDeFinDePlazo('2026-12-11T17:00:00Z')).toBe(
        'hasta las 11:59:59',
    );
});

test('un plazo que termina a medianoche se muestra con el segundo anterior', () => {
    expect(horaFinDelPlazo('2026-12-11T05:00:00Z')).toBe('23:59:59');
});

test('el aviso al postulante lleva la hora y la fecha de Lima', () => {
    expect(textoPuedesReclamar('2026-12-11T17:00:00Z')).toBe(
        'Puedes reclamar hasta las 11:59:59 del 11/12/2026',
    );
    expect(textoPuedesReclamar('2026-12-11T05:00:00Z')).toBe(
        'Puedes reclamar hasta las 23:59:59 del 10/12/2026',
    );
});

test('el plazo completo se describe desde el inicio hasta el último segundo, en hora de Lima', () => {
    expect(
        descripcionDelPlazo('2026-12-11T13:00:00Z', '2026-12-11T17:00:00Z'),
    ).toBe('desde el 11/12/2026 08:00 hasta las 11:59:59 del 11/12/2026');
});

test('según la hora del servidor, el plazo está por abrir, abierto o cerrado, con el fin excluido', () => {
    const plazo = {
        inicio: '2026-12-11T13:00:00Z',
        fin: '2026-12-11T17:00:00Z',
    };

    expect(estadoDelPlazo(plazo, '2026-12-11T12:59:59Z')).toBe('por_abrir');
    expect(estadoDelPlazo(plazo, '2026-12-11T13:00:00Z')).toBe('abierto');
    expect(estadoDelPlazo(plazo, '2026-12-11T16:59:59Z')).toBe('abierto');
    expect(estadoDelPlazo(plazo, '2026-12-11T17:00:00Z')).toBe('cerrado');
    expect(estadoDelPlazo({ inicio: null, fin: null }, plazo.inicio)).toBe(
        'sin_plazo',
    );
});

test('el aviso de plazo por abrir lleva la apertura y el cierre en hora de Lima', () => {
    expect(
        textoPlazoPorAbrir('2026-12-11T13:00:00Z', '2026-12-11T17:00:00Z'),
    ).toBe(
        'El plazo para reclamar abre el 11/12/2026 08:00 y cierra el 11/12/2026 11:59:59',
    );
});
