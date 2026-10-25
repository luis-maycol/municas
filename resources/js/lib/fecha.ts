const ZONA_HORARIA = 'America/Lima';

const formatoFecha = new Intl.DateTimeFormat('es-PE', {
    timeZone: ZONA_HORARIA,
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
});

const formatoFechaHora = new Intl.DateTimeFormat('es-PE', {
    timeZone: ZONA_HORARIA,
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
});

export function formatearFecha(iso: string): string {
    return formatoFecha.format(new Date(iso));
}

export function formatearFechaHora(iso: string): string {
    return formatoFechaHora.format(new Date(iso)).replace(', ', ' ');
}

/*
 * Fechas de calendario (`AAAA-MM-DD`, sin hora: nacimiento, obtención de un título, inicio de
 * un trabajo). No son instantes, así que no se convierten a la hora de Lima: leídas como
 * medianoche UTC y mostradas en Lima retrocederían un día. Se formatean en UTC.
 */
const formatoDiaDeCalendario = new Intl.DateTimeFormat('es-PE', {
    timeZone: 'UTC',
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
});

const formatoMesDeCalendario = new Intl.DateTimeFormat('es-PE', {
    timeZone: 'UTC',
    month: 'long',
    year: 'numeric',
});

export function formatearDiaDeCalendario(fecha: string): string {
    return formatoDiaDeCalendario.format(new Date(`${fecha}T00:00:00Z`));
}

export function formatearMesDeCalendario(fecha: string): string {
    return formatoMesDeCalendario.format(new Date(`${fecha}T00:00:00Z`));
}
