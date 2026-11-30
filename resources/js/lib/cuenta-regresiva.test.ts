import { afterEach, beforeEach, expect, test, vi } from 'vite-plus/test';
import {
    crearRelojDelServidor,
    estadoSegunElPlazo,
    debeAnunciar,
    iniciarCuentaRegresiva,
    partesDe,
    seguirEstadoDelPlazo,
    textoParaLectores,
} from '@/lib/cuenta-regresiva';
import type { CambioDeEstado, Instantanea } from '@/lib/cuenta-regresiva';

// Rojo esperado hasta T337: resources/js/lib/cuenta-regresiva.ts (FR-032, SC-006, R-71).

const SEGUNDO = 1000;
const MINUTO = 60 * SEGUNDO;
const HORA = 60 * MINUTO;
const DIA = 24 * HORA;

/** Reloj monótono falso, como `performance.now()`, que la prueba avanza a mano. */
function relojMonotono(inicio = 5000) {
    let actual = inicio;

    return {
        ahora: () => actual,
        avanzar: (milisegundos: number) => {
            actual += milisegundos;
        },
    };
}

beforeEach(() => {
    vi.useFakeTimers();
});

afterEach(() => {
    vi.useRealTimers();
});

test('la hora sale del servidor y avanza con el reloj monótono, aunque el dispositivo esté 24 h adelantado', () => {
    vi.setSystemTime(new Date('2026-12-11T15:00:00Z'));
    const monotono = relojMonotono();
    const reloj = crearRelojDelServidor(
        '2026-12-10T15:00:00.000Z',
        monotono.ahora,
    );

    expect(reloj()).toBe(Date.parse('2026-12-10T15:00:00.000Z'));

    monotono.avanzar(90 * SEGUNDO);
    vi.setSystemTime(new Date('2026-12-12T00:00:00Z'));

    expect(reloj()).toBe(Date.parse('2026-12-10T15:01:30.000Z'));
});

test('las partes del tiempo restante nunca son negativas', () => {
    expect(
        partesDe(DIA * 2 + HORA * 3 + MINUTO * 4 + SEGUNDO * 5 + 999),
    ).toEqual({
        dias: 2,
        horas: 3,
        minutos: 4,
        segundos: 5,
    });
    expect(partesDe(-5000)).toEqual({
        dias: 0,
        horas: 0,
        minutos: 0,
        segundos: 0,
    });
});

test('el texto para lectores de pantalla dice el tiempo en palabras', () => {
    expect(textoParaLectores(DIA * 2 + HORA * 3 + MINUTO * 15)).toBe(
        'Quedan 2 días, 3 horas y 15 minutos.',
    );
    expect(textoParaLectores(HORA + MINUTO)).toBe('Quedan 1 hora y 1 minuto.');
    expect(textoParaLectores(10 * MINUTO)).toBe('Quedan 10 minutos.');
    expect(textoParaLectores(45 * SEGUNDO)).toBe('Quedan 45 segundos.');
    expect(textoParaLectores(SEGUNDO)).toBe('Queda 1 segundo.');
});

test('se anuncia al cargar, cada minuto en la última hora y al llegar a cero, nunca cada segundo', () => {
    expect(debeAnunciar(null, 5 * DIA)).toBe(true);
    expect(debeAnunciar(5 * DIA, 5 * DIA - MINUTO)).toBe(false);
    expect(debeAnunciar(2 * HORA, 2 * HORA - 30 * MINUTO)).toBe(false);
    expect(debeAnunciar(HORA + SEGUNDO, HORA)).toBe(true);
    expect(debeAnunciar(30 * MINUTO + SEGUNDO, 30 * MINUTO)).toBe(true);
    expect(debeAnunciar(30 * MINUTO, 30 * MINUTO - SEGUNDO)).toBe(false);
    expect(debeAnunciar(10 * MINUTO + SEGUNDO, 10 * MINUTO)).toBe(true);
    expect(debeAnunciar(MINUTO + SEGUNDO, MINUTO)).toBe(true);
    expect(debeAnunciar(45 * SEGUNDO, 44 * SEGUNDO)).toBe(false);
    expect(debeAnunciar(SEGUNDO, 0)).toBe(true);
    expect(debeAnunciar(0, 0)).toBe(false);
});

test('la cuenta avanza cada segundo, anuncia los hitos y se detiene en cero con el texto final', () => {
    const monotono = relojMonotono();
    const instantaneas: Instantanea[] = [];

    iniciarCuentaRegresiva({
        horaServidor: '2026-12-10T23:58:58.000Z',
        objetivo: '2026-12-11T00:00:00.000Z',
        textoAlTerminar: 'Postulación cerrada',
        monotono: monotono.ahora,
        alCambiar: (instantanea) => instantaneas.push(instantanea),
    });

    expect(instantaneas).toHaveLength(1);
    expect(instantaneas[0]).toMatchObject({
        restanteMs: 62 * SEGUNDO,
        terminada: false,
        anuncio: 'Quedan 1 minuto y 2 segundos.',
    });

    for (let segundo = 0; segundo < 2; segundo++) {
        monotono.avanzar(SEGUNDO);
        vi.advanceTimersByTime(SEGUNDO);
    }

    expect(instantaneas.at(-1)).toMatchObject({
        restanteMs: MINUTO,
        anuncio: 'Queda 1 minuto.',
    });
    expect(instantaneas.at(-2)?.anuncio).toBeNull();

    for (let segundo = 0; segundo < 60; segundo++) {
        monotono.avanzar(SEGUNDO);
        vi.advanceTimersByTime(SEGUNDO);
    }

    const total = instantaneas.length;

    expect(instantaneas.at(-1)).toMatchObject({
        restanteMs: 0,
        terminada: true,
        anuncio: 'Postulación cerrada',
    });

    monotono.avanzar(5 * SEGUNDO);
    vi.advanceTimersByTime(5 * SEGUNDO);

    expect(instantaneas).toHaveLength(total);
});

test('una cuenta que ya terminó al cargar no programa el temporizador', () => {
    const instantaneas: Instantanea[] = [];

    iniciarCuentaRegresiva({
        horaServidor: '2026-12-11T00:00:01.000Z',
        objetivo: '2026-12-11T00:00:00.000Z',
        textoAlTerminar: 'Postulación abierta',
        monotono: relojMonotono().ahora,
        alCambiar: (instantanea) => instantaneas.push(instantanea),
    });

    vi.advanceTimersByTime(10 * SEGUNDO);

    expect(instantaneas).toEqual([
        {
            restanteMs: 0,
            terminada: true,
            partes: { dias: 0, horas: 0, minutos: 0, segundos: 0 },
            anuncio: 'Postulación abierta',
        },
    ]);
});

test('detenerla deja de avisar', () => {
    const monotono = relojMonotono();
    const alCambiar = vi.fn();

    const cuenta = iniciarCuentaRegresiva({
        horaServidor: '2026-12-10T12:00:00.000Z',
        objetivo: '2026-12-11T00:00:00.000Z',
        textoAlTerminar: 'Postulación cerrada',
        monotono: monotono.ahora,
        alCambiar,
    });

    cuenta.detener();
    monotono.avanzar(5 * SEGUNDO);
    vi.advanceTimersByTime(5 * SEGUNDO);

    expect(alCambiar).toHaveBeenCalledTimes(1);
});

test('una pestaña en segundo plano se pone al día con el reloj monótono al volver', () => {
    const monotono = relojMonotono();
    const instantaneas: Instantanea[] = [];

    const cuenta = iniciarCuentaRegresiva({
        horaServidor: '2026-12-10T12:00:00.000Z',
        objetivo: '2026-12-11T00:00:00.000Z',
        textoAlTerminar: 'Postulación cerrada',
        monotono: monotono.ahora,
        alCambiar: (instantanea) => instantaneas.push(instantanea),
    });

    monotono.avanzar(3 * HORA);
    cuenta.recalcular();

    expect(instantaneas.at(-1)?.restanteMs).toBe(9 * HORA);
});

test('el estado mostrado sigue el intervalo semiabierto [inicio, cierre)', () => {
    const plazo = {
        inicio: '2026-12-01T13:00:00.000Z',
        cierre: '2026-12-01T14:00:00.000Z',
    };
    const en = (hora: string) =>
        estadoSegunElPlazo('publicada', plazo, Date.parse(hora));

    expect(en('2026-12-01T12:59:59.999Z')).toBe('publicada');
    expect(en('2026-12-01T13:00:00.000Z')).toBe('en_postulacion');
    expect(en('2026-12-01T13:59:59.999Z')).toBe('en_postulacion');
    expect(en('2026-12-01T14:00:00.000Z')).toBe('cerrada');
    expect(
        estadoSegunElPlazo('cancelada', plazo, Date.parse(plazo.cierre)),
    ).toBe('cancelada');
});

test('sin recargar, pasa de «Publicada» a «En postulación» y a «Cerrada» con la hora del servidor, aunque el dispositivo esté adelantado', () => {
    vi.setSystemTime(new Date('2026-12-05T00:00:00Z'));
    const monotono = relojMonotono();
    const cambios: CambioDeEstado[] = [];
    const detener = seguirEstadoDelPlazo({
        estado: 'publicada',
        plazo: {
            inicio: '2026-12-01T13:00:30.000Z',
            cierre: '2026-12-01T13:01:30.000Z',
        },
        reloj: crearRelojDelServidor(
            '2026-12-01T13:00:00.000Z',
            monotono.ahora,
        ),
        alCambiar: (cambio) => cambios.push(cambio),
    });

    monotono.avanzar(29 * SEGUNDO);
    vi.advanceTimersByTime(29 * SEGUNDO);
    expect(cambios).toEqual([]);

    monotono.avanzar(SEGUNDO);
    vi.advanceTimersByTime(SEGUNDO);
    expect(cambios).toEqual([
        {
            estado: 'en_postulacion',
            etiqueta: 'En postulación',
            horaServidor: '2026-12-01T13:00:30.000Z',
        },
    ]);

    monotono.avanzar(MINUTO);
    vi.advanceTimersByTime(MINUTO);
    expect(cambios.at(-1)).toEqual({
        estado: 'cerrada',
        etiqueta: 'Cerrada',
        horaServidor: '2026-12-01T13:01:30.000Z',
    });
    expect(vi.getTimerCount()).toBe(0);

    detener();
});

test('un inicio a semanas no desborda el temporizador ni cambia antes de tiempo', () => {
    const monotono = relojMonotono();
    const cambios: CambioDeEstado[] = [];
    const detener = seguirEstadoDelPlazo({
        estado: 'publicada',
        plazo: {
            inicio: '2027-01-15T13:00:00.000Z',
            cierre: '2027-01-20T13:00:00.000Z',
        },
        reloj: crearRelojDelServidor(
            '2026-12-01T13:00:00.000Z',
            monotono.ahora,
        ),
        alCambiar: (cambio) => cambios.push(cambio),
    });

    monotono.avanzar(HORA);
    vi.advanceTimersByTime(HORA);

    expect(cambios).toEqual([]);
    expect(vi.getTimerCount()).toBe(1);

    detener();
    expect(vi.getTimerCount()).toBe(0);
});
