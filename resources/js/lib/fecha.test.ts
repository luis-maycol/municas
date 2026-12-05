import { expect, test } from 'vite-plus/test';
import {
    finDePlazo,
    finDePlazoCorto,
    formatearDiaDeCalendario,
    formatearFecha,
    formatearFechaHora,
    formatearFechaHoraConSegundos,
    formatearFechaHoraLarga,
    formatearFechaLarga,
    formatearMesDeCalendario,
} from '@/lib/fecha';

// Las pruebas de finDePlazo() y de las fechas largas: rojo esperado hasta T337 (FR-010, R-63).

test('un instante UTC se muestra con la fecha y la hora de Lima', () => {
    expect(formatearFechaHora('2026-10-18T04:59:00Z')).toBe('17/10/2026 23:59');
});

test('la hora se muestra en 24 horas', () => {
    expect(formatearFechaHora('2026-10-18T00:05:00Z')).toBe('17/10/2026 19:05');
    expect(formatearFechaHora('2026-10-18T05:00:00Z')).toBe('18/10/2026 00:00');
});

test('la fecha de un instante UTC es la del día en Lima', () => {
    expect(formatearFecha('2026-10-18T04:59:00Z')).toBe('17/10/2026');
    expect(formatearFecha('2026-10-18T05:00:00Z')).toBe('18/10/2026');
});

test('una fecha sin hora se muestra el mismo día, sin pasar a la hora de Lima', () => {
    expect(formatearDiaDeCalendario('1990-01-01')).toBe('01/01/1990');
    expect(formatearDiaDeCalendario('2026-10-18')).toBe('18/10/2026');
});

test('el mes de una fecha sin hora no retrocede al mes anterior', () => {
    expect(formatearMesDeCalendario('2026-10-01')).toBe('octubre de 2026');
});

test('un fin de plazo se muestra como el último segundo incluido del minuto anterior', () => {
    expect(finDePlazo('2026-12-11T05:00:00Z')).toBe(
        '10 de diciembre de 2026, hasta las 23:59:59',
    );
    expect(finDePlazo('2026-12-10T17:00:00Z')).toBe(
        '10 de diciembre de 2026, hasta las 11:59:59',
    );
});

test('en el listado, el fin de plazo corto muestra el último segundo incluido', () => {
    expect(finDePlazoCorto('2026-12-15T05:00:00Z')).toBe('14/12/2026 23:59:59');
});

test('un instante del cronograma se muestra con la fecha larga y la hora de Lima', () => {
    expect(formatearFechaHoraLarga('2026-12-10T13:00:00Z')).toBe(
        '10 de diciembre de 2026, 08:00',
    );
    expect(formatearFechaLarga('2026-12-11T04:59:59Z')).toBe(
        '10 de diciembre de 2026',
    );
});

test('la hora de un envío se muestra en Lima con segundos', () => {
    expect(formatearFechaHoraConSegundos('2026-12-16T04:59:58.123456Z')).toBe(
        '15/12/2026 23:59:58',
    );
});
