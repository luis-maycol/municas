/*
 * Cuenta regresiva con la hora del servidor (FR-032, SC-006, R-71). La base es `hora_servidor`
 * (la hora de la BD que envía la página) y avanza con un reloj monótono (`performance.now()`),
 * que no cambia aunque la persona adelante o atrase la hora del celular. El reloj del
 * dispositivo (`Date.now()`) nunca se usa. No decide nada: el plazo lo decide la BD.
 */

const SEGUNDO = 1000;
const MINUTO = 60 * SEGUNDO;
const HORA = 60 * MINUTO;
const DIA = 24 * HORA;

export type Partes = {
    dias: number;
    horas: number;
    minutos: number;
    segundos: number;
};

export type Instantanea = {
    restanteMs: number;
    terminada: boolean;
    partes: Partes;
    /** Texto para la región `aria-live`, solo en los hitos; nulo el resto del tiempo. */
    anuncio: string | null;
};

export type CuentaEnCurso = {
    detener: () => void;
    /** Vuelve a calcular ya, p. ej. al volver a una pestaña en segundo plano. */
    recalcular: () => void;
};

type Opciones = {
    horaServidor: string;
    objetivo: string;
    textoAlTerminar: string;
    alCambiar: (instantanea: Instantanea) => void;
    monotono?: () => number;
};

/**
 * Reloj que devuelve la hora del servidor en milisegundos: la base más lo que avanzó el reloj
 * monótono desde que se creó.
 */
export function crearRelojDelServidor(
    horaServidor: string,
    monotono: () => number = () => performance.now(),
): () => number {
    const base = Date.parse(horaServidor);
    const inicio = monotono();

    return () => base + (monotono() - inicio);
}

export function partesDe(restanteMs: number): Partes {
    const total = Math.max(0, Math.floor(restanteMs / SEGUNDO)) * SEGUNDO;

    return {
        dias: Math.floor(total / DIA),
        horas: Math.floor((total % DIA) / HORA),
        minutos: Math.floor((total % HORA) / MINUTO),
        segundos: Math.floor((total % MINUTO) / SEGUNDO),
    };
}

function unidad(cantidad: number, singular: string, plural: string): string {
    return `${cantidad} ${cantidad === 1 ? singular : plural}`;
}

/**
 * «Quedan 2 días, 3 horas y 15 minutos.» Los segundos solo se dicen en la última hora.
 */
export function textoParaLectores(restanteMs: number): string {
    const { dias, horas, minutos, segundos } = partesDe(restanteMs);
    const conSegundos = restanteMs < HORA;
    const piezas: Array<[number, string]> = [
        [dias, unidad(dias, 'día', 'días')],
        [horas, unidad(horas, 'hora', 'horas')],
        [minutos, unidad(minutos, 'minuto', 'minutos')],
        [conSegundos ? segundos : 0, unidad(segundos, 'segundo', 'segundos')],
    ];
    const textos = piezas
        .filter(([cantidad]) => cantidad > 0)
        .map(([, texto]) => texto);

    if (textos.length === 0) {
        return 'Quedan 0 segundos.';
    }

    const lista =
        textos.length === 1
            ? textos[0]
            : `${textos.slice(0, -1).join(', ')} y ${textos.at(-1)}`;
    const verbo =
        textos.length === 1 && lista.startsWith('1 ') ? 'Queda' : 'Quedan';

    return `${verbo} ${lista}.`;
}

/**
 * Hitos de anuncio (R-71): al cargar, cada minuto en la última hora (incluye 10 y 1 minuto) y al
 * llegar a cero. Nunca cada segundo, para no interrumpir al lector de pantalla.
 */
export function debeAnunciar(anterior: number | null, actual: number): boolean {
    if (anterior === null) {
        return true;
    }

    if (actual <= 0) {
        return anterior > 0;
    }

    return (
        actual <= HORA &&
        Math.ceil(actual / MINUTO) !== Math.ceil(anterior / MINUTO)
    );
}

/**
 * Avisa la primera instantánea enseguida y luego una por segundo, hasta llegar a cero. Al volver
 * a una pestaña en segundo plano (`visibilitychange`) recalcula de inmediato.
 */
export function iniciarCuentaRegresiva({
    horaServidor,
    objetivo,
    textoAlTerminar,
    alCambiar,
    monotono,
}: Opciones): CuentaEnCurso {
    const reloj = crearRelojDelServidor(horaServidor, monotono);
    const objetivoMs = Date.parse(objetivo);
    let anterior: number | null = null;
    let intervalo: ReturnType<typeof setInterval> | null = null;

    const alVolver = () => {
        if (typeof document !== 'undefined' && !document.hidden) {
            recalcular();
        }
    };

    const detener = () => {
        if (intervalo !== null) {
            clearInterval(intervalo);
            intervalo = null;
        }

        if (typeof document !== 'undefined') {
            document.removeEventListener('visibilitychange', alVolver);
        }
    };

    function recalcular() {
        const restanteMs = Math.max(0, objetivoMs - reloj());
        const terminada = restanteMs === 0;

        if (anterior === 0) {
            return;
        }

        const anuncio = debeAnunciar(anterior, restanteMs)
            ? terminada
                ? textoAlTerminar
                : textoParaLectores(restanteMs)
            : null;

        anterior = restanteMs;
        alCambiar({
            restanteMs,
            terminada,
            partes: partesDe(restanteMs),
            anuncio,
        });

        if (terminada) {
            detener();
        }
    }

    recalcular();

    if (anterior !== 0) {
        intervalo = setInterval(recalcular, SEGUNDO);

        if (typeof document !== 'undefined') {
            document.addEventListener('visibilitychange', alVolver);
        }
    }

    return { detener, recalcular };
}

/*
 * Estado mostrado según el plazo (R-64 en el cliente): la página llega con el estado efectivo
 * calculado con la hora de la BD y, sin recargar, lo adelanta «Publicada» → «En postulación» →
 * «Cerrada» con el mismo reloj del servidor (intervalo semiabierto [inicio, cierre)). Solo sirve
 * para mostrar: el plazo lo decide la BD.
 */

const ETIQUETAS_DEL_PLAZO = {
    en_postulacion: 'En postulación',
    cerrada: 'Cerrada',
} as const;

/** Espera máxima de un temporizador: `setTimeout` desborda pasados ~24,8 días. */
const ESPERA_MAXIMA = HORA;

type Plazo = { inicio: string | null; cierre: string | null };

export type CambioDeEstado = {
    estado: keyof typeof ETIQUETAS_DEL_PLAZO;
    etiqueta: string;
    /** Hora del servidor en el cambio, para reiniciar la cuenta regresiva desde ella. */
    horaServidor: string;
};

export function estadoSegunElPlazo<Estado extends string>(
    estado: Estado,
    { inicio, cierre }: Plazo,
    ahoraMs: number,
): Estado | CambioDeEstado['estado'] {
    let actual: Estado | CambioDeEstado['estado'] = estado;

    if (
        actual === 'publicada' &&
        inicio !== null &&
        ahoraMs >= Date.parse(inicio)
    ) {
        actual = 'en_postulacion';
    }

    if (
        actual === 'en_postulacion' &&
        cierre !== null &&
        ahoraMs >= Date.parse(cierre)
    ) {
        actual = 'cerrada';
    }

    return actual;
}

/**
 * Programa un temporizador hasta el próximo hito (inicio o cierre) y avisa cada cambio de
 * estado. Al volver a una pestaña en segundo plano revisa de inmediato. Devuelve `detener`.
 */
export function seguirEstadoDelPlazo({
    estado,
    plazo,
    reloj,
    alCambiar,
}: {
    estado: string;
    plazo: Plazo;
    reloj: () => number;
    alCambiar: (cambio: CambioDeEstado) => void;
}): () => void {
    let actual = estado;
    let espera: ReturnType<typeof setTimeout> | null = null;

    const proximoHito = (): string | null =>
        actual === 'publicada'
            ? plazo.inicio
            : actual === 'en_postulacion'
              ? plazo.cierre
              : null;

    const programar = () => {
        if (espera !== null) {
            clearTimeout(espera);
            espera = null;
        }

        const hito = proximoHito();

        if (hito === null) {
            return;
        }

        const faltan = Math.max(0, Date.parse(hito) - reloj());
        espera = setTimeout(revisar, Math.min(faltan, ESPERA_MAXIMA));
    };

    function revisar() {
        const ahora = reloj();
        const nuevo = estadoSegunElPlazo(actual, plazo, ahora);

        if (
            nuevo !== actual &&
            (nuevo === 'en_postulacion' || nuevo === 'cerrada')
        ) {
            actual = nuevo;
            alCambiar({
                estado: nuevo,
                etiqueta: ETIQUETAS_DEL_PLAZO[nuevo],
                horaServidor: new Date(ahora).toISOString(),
            });
        }

        programar();
    }

    const alVolver = () => {
        if (!document.hidden) {
            revisar();
        }
    };

    if (typeof document !== 'undefined') {
        document.addEventListener('visibilitychange', alVolver);
    }

    revisar();

    return () => {
        if (espera !== null) {
            clearTimeout(espera);
            espera = null;
        }

        if (typeof document !== 'undefined') {
            document.removeEventListener('visibilitychange', alVolver);
        }
    };
}
