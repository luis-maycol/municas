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
