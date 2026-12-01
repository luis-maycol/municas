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
 * Formato largo de las páginas públicas (docs/design.md: «25 de octubre de 2026, 14:30»), en
 * hora de Lima.
 */
const formatoFechaLarga = new Intl.DateTimeFormat('es-PE', {
    timeZone: ZONA_HORARIA,
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});

const formatoHora = new Intl.DateTimeFormat('es-PE', {
    timeZone: ZONA_HORARIA,
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
});

const formatoHoraConSegundos = new Intl.DateTimeFormat('es-PE', {
    timeZone: ZONA_HORARIA,
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
    hourCycle: 'h23',
});

export function formatearFechaLarga(iso: string): string {
    return formatoFechaLarga.format(new Date(iso));
}

export function formatearFechaHoraLarga(iso: string): string {
    const instante = new Date(iso);

    return `${formatoFechaLarga.format(instante)}, ${formatoHora.format(instante)}`;
}

/** Instante exacto con segundos, como la hora de un envío: «15/12/2026 23:59:58». */
export function formatearFechaHoraConSegundos(iso: string): string {
    const instante = new Date(iso);

    return `${formatoFecha.format(instante)} ${formatoHoraConSegundos.format(instante)}`;
}

/**
 * Fin de plazo (R-63, FR-010): la BD guarda el minuto siguiente al último minuto incluido, así
 * que se muestra el segundo anterior. `2026-12-11T05:00:00Z` (00:00 de Lima) da «10 de diciembre
 * de 2026, hasta las 23:59:59».
 */
export function finDePlazo(iso: string): string {
    const ultimoSegundo = ultimoSegundoIncluido(iso);

    return `${formatoFechaLarga.format(ultimoSegundo)}, hasta las ${formatoHoraConSegundos.format(ultimoSegundo)}`;
}

/** Fin de plazo en formato corto para tablas: `2026-12-15T05:00:00Z` da «14/12/2026 23:59:59». */
export function finDePlazoCorto(iso: string): string {
    const ultimoSegundo = ultimoSegundoIncluido(iso);

    return `${formatoFecha.format(ultimoSegundo)} ${formatoHoraConSegundos.format(ultimoSegundo)}`;
}

function ultimoSegundoIncluido(iso: string): Date {
    return new Date(Date.parse(iso) - 1000);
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
