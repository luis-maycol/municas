import { expect, test } from 'vite-plus/test';
import {
    aCentesimas,
    decidirEstado,
    formatearPuntaje,
    sumarCriterios,
} from '@/lib/puntajes-de-entrevista';

// FR-011, FR-012: los puntajes son centésimas enteras; nunca `float`.

test('convierte «12,5» y «12.5» a 1250 centésimas', () => {
    expect(aCentesimas('12,5')).toBe(1250);
    expect(aCentesimas('12.5')).toBe(1250);
    expect(aCentesimas(' 10 ')).toBe(1000);
    expect(aCentesimas('0,07')).toBe(7);
    expect(aCentesimas('12,50')).toBe(1250);
});

test('rechaza más de dos decimales, negativos y texto', () => {
    expect(aCentesimas('5,555')).toBeNull();
    expect(aCentesimas('-1')).toBeNull();
    expect(aCentesimas('abc')).toBeNull();
    expect(aCentesimas('')).toBeNull();
    expect(aCentesimas('1,')).toBeNull();
    expect(aCentesimas('1e3')).toBeNull();
});

test('el resultado es siempre un entero, sin errores de coma flotante', () => {
    expect(aCentesimas('0,29')).toBe(29);
    expect(aCentesimas('1,15')).toBe(115);
    expect(Number.isInteger(aCentesimas('4,35'))).toBe(true);
    expect(aCentesimas('4,35')).toBe(435);
});

test('suma los cuatro criterios o devuelve null si falta o es inválido', () => {
    expect(
        sumarCriterios({
            experiencia: '10',
            conocimiento: '8',
            cultura: '7',
            razonamiento: '6',
        }),
    ).toBe(3100);
    expect(
        sumarCriterios({
            experiencia: '10',
            conocimiento: '',
            cultura: '7',
            razonamiento: '6',
        }),
    ).toBeNull();
    expect(
        sumarCriterios({
            experiencia: '10',
            conocimiento: '8,555',
            cultura: '7',
            razonamiento: '6',
        }),
    ).toBeNull();
});

test('aprueba con el mínimo exacto y desaprueba con una centésima menos', () => {
    expect(decidirEstado(3000, 3000)).toBe('aprobada');
    expect(decidirEstado(2999, 3000)).toBe('desaprobada');
    expect(decidirEstado(3100, 3000)).toBe('aprobada');
    expect(decidirEstado(2000, 3000)).toBe('desaprobada');
});

test('formatea centésimas con coma y dos decimales', () => {
    expect(formatearPuntaje(1250)).toBe('12,50');
    expect(formatearPuntaje(3100)).toBe('31,00');
    expect(formatearPuntaje(7)).toBe('0,07');
    expect(formatearPuntaje(0)).toBe('0,00');
});
