import { finDePlazoCorto, formatearFechaHora } from '@/lib/fecha';

/**
 * Plazo de reclamos de una publicación (FR-029, R-115). Las horas son las de Lima y el fin que
 * ingresa RRHH es el último minuto incluido: el servidor guarda el minuto siguiente (FR-008 de la
 * 004), así que al mostrarlo se resta un segundo.
 */

const ZONA_HORARIA = 'America/Lima';

/** Mismas horas que `reclamos_hora_inicio_defecto` y `reclamos_hora_fin_defecto` de `config/municas.php`. */
export const HORAS_POR_DEFECTO = { inicio: '08:00', fin: '11:59' } as const;

export type PlazoPropuesto = {
    /** `AAAA-MM-DDTHH:MM` en hora de Lima, como lo ingresa RRHH. */
    inicio: string;
    /** `AAAA-MM-DDTHH:MM` en hora de Lima: el último minuto incluido. */
    fin: string;
};

const formatoDiaDeLima = new Intl.DateTimeFormat('en-CA', {
    timeZone: ZONA_HORARIA,
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
});

const formatoHoraConSegundos = new Intl.DateTimeFormat('es-PE', {
    timeZone: ZONA_HORARIA,
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
});

/** `AAAA-MM-DD` del día de calendario de Lima en que cae el instante. */
function diaDeLima(instante: Date): string {
    return formatoDiaDeLima.format(instante);
}

/** Suma un día a una fecha `AAAA-MM-DD` de calendario, sin pasar por ninguna zona horaria. */
function diaSiguiente(dia: string): string {
    const [anio, mes, diaDelMes] = dia.split('-').map(Number);

    return new Date(Date.UTC(anio, mes - 1, diaDelMes + 1))
        .toISOString()
        .slice(0, 10);
}

/**
 * Propuesta de plazo para una publicación hecha en `publicadaEn` (UTC ISO 8601): el día
 * siguiente de calendario de Lima, de 08:00 a 11:59 por defecto. A las 23:30 de Lima ya es el
 * día siguiente en UTC, pero la propuesta sigue el calendario de Lima.
 */
export function propuestaDePlazo(
    publicadaEn: string,
    horas: { inicio: string; fin: string } = HORAS_POR_DEFECTO,
): PlazoPropuesto {
    const dia = diaSiguiente(diaDeLima(new Date(publicadaEn)));

    return { inicio: `${dia}T${horas.inicio}`, fin: `${dia}T${horas.fin}` };
}

/** `11:59:59`: la hora del último segundo incluido en un fin guardado (`2026-12-11T17:00:00Z`). */
export function horaFinDelPlazo(finGuardado: string): string {
    return formatoHoraConSegundos.format(
        new Date(Date.parse(finGuardado) - 1000),
    );
}

/** «hasta las 11:59:59». */
export function textoDeFinDePlazo(finGuardado: string): string {
    return `hasta las ${horaFinDelPlazo(finGuardado)}`;
}

/** «Puedes reclamar hasta las 11:59:59 del 11/12/2026». */
export function textoPuedesReclamar(finGuardado: string): string {
    const [fecha] = finDePlazoCorto(finGuardado).split(' ');

    return `Puedes reclamar ${textoDeFinDePlazo(finGuardado)} del ${fecha}`;
}

/** «desde el 11/12/2026 08:00 hasta las 11:59:59 del 11/12/2026», en hora de Lima. */
export function descripcionDelPlazo(inicio: string, fin: string): string {
    const [fecha] = finDePlazoCorto(fin).split(' ');

    return `desde el ${formatearFechaHora(inicio)} ${textoDeFinDePlazo(fin)} del ${fecha}`;
}

export type EstadoDelPlazo = 'sin_plazo' | 'por_abrir' | 'abierto' | 'cerrado';

/**
 * En qué momento está el plazo de reclamos según la hora del SERVIDOR (nunca la del dispositivo):
 * intervalo semiabierto [inicio, fin). Sin plazo guardado no hay nada que reclamar.
 */
export function estadoDelPlazo(
    plazo: { inicio: string | null; fin: string | null },
    horaServidor: string,
): EstadoDelPlazo {
    if (plazo.inicio === null || plazo.fin === null) {
        return 'sin_plazo';
    }

    const ahora = Date.parse(horaServidor);

    if (ahora < Date.parse(plazo.inicio)) {
        return 'por_abrir';
    }

    return ahora < Date.parse(plazo.fin) ? 'abierto' : 'cerrado';
}

/** «El plazo para reclamar abre el 11/12/2026 08:00 y cierra el 11/12/2026 11:59:59», en hora de Lima. */
export function textoPlazoPorAbrir(inicio: string, fin: string): string {
    const [fecha] = finDePlazoCorto(fin).split(' ');

    return `El plazo para reclamar abre el ${formatearFechaHora(inicio)} y cierra el ${fecha} ${horaFinDelPlazo(fin)}`;
}
