import { expect, test } from 'vite-plus/test';
import { hayCambiosSinGuardar } from '@/lib/cambios-sin-guardar';

// T450: antes de salir del asistente, saber si algún campo difiere de lo que llegó del servidor.

const texto = (value: string, defaultValue: string) => ({
    type: 'textarea',
    value,
    defaultValue,
    checked: false,
    defaultChecked: false,
});

const casilla = (checked: boolean, defaultChecked: boolean) => ({
    type: 'checkbox',
    value: '1',
    defaultValue: '1',
    checked,
    defaultChecked,
});

test('sin tocar nada no hay cambios', () => {
    expect(
        hayCambiosSinGuardar([texto('Cumplo', 'Cumplo'), casilla(true, true)]),
    ).toBe(false);
});

test('detecta un texto editado y una casilla cambiada', () => {
    expect(hayCambiosSinGuardar([texto('Cumplo con creces', 'Cumplo')])).toBe(
        true,
    );
    expect(hayCambiosSinGuardar([casilla(true, false)])).toBe(true);
    expect(hayCambiosSinGuardar([casilla(false, true)])).toBe(true);
});

test('no cuenta los campos de archivo ni los ocultos', () => {
    expect(
        hayCambiosSinGuardar([
            { ...texto('C:\fakepath\titulo.pdf', ''), type: 'file' },
            { ...texto('4', '3'), type: 'hidden' },
        ]),
    ).toBe(false);
});
