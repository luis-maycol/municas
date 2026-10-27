import { expect, test } from 'vite-plus/test';
import {
    formatearDiaDeCalendario,
    formatearFecha,
    formatearFechaHora,
    formatearMesDeCalendario,
} from '@/lib/fecha';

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
