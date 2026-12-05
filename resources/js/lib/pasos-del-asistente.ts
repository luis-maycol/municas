/*
 * Pasos del asistente de postulación (FR-038, R-97, AGENTS.md): Puesto → Datos → Declaraciones →
 * Expediente → Revisión → Confirmación. Esta lógica solo sirve para la interfaz: el servidor
 * vuelve a validar todo al enviar.
 */

export type Paso =
    | 'puesto'
    | 'datos'
    | 'declaraciones'
    | 'expediente'
    | 'revision'
    | 'confirmacion';

export const PASOS: ReadonlyArray<{ paso: Paso; etiqueta: string }> = [
    { paso: 'puesto', etiqueta: 'Puesto' },
    { paso: 'datos', etiqueta: 'Datos' },
    { paso: 'declaraciones', etiqueta: 'Declaraciones' },
    { paso: 'expediente', etiqueta: 'Expediente' },
    { paso: 'revision', etiqueta: 'Revisión' },
    { paso: 'confirmacion', etiqueta: 'Confirmación' },
];

export type EstadoDelAsistente = {
    /** Ya existe la postulación con su puesto. */
    puestoElegido: boolean;
    /** Tiene al menos una versión enviada. */
    enviada: boolean;
};

/**
 * Sin puesto elegido solo se puede elegirlo; la confirmación existe solo tras un envío.
 */
export function pasoHabilitado(
    paso: Paso,
    estado: EstadoDelAsistente,
): boolean {
    if (paso === 'puesto') {
        return true;
    }

    if (paso === 'confirmacion') {
        return estado.puestoElegido && estado.enviada;
    }

    return estado.puestoElegido;
}

export type EstadoDeSustento =
    | 'pendiente'
    | 'subido'
    | 'verificado'
    | 'rechazado';

export type DeclaracionMarcada = {
    tipo: string;
    referencia: number;
    sha256: string;
};

export type EntradaDeRevision = {
    identidad: { dni: string | null; nombres: string | null };
    requisitos: Array<{ id: number; grupo: string; descripcion: string }>;
    borrador: {
        respuestas: Record<string, { declaracion?: string } | undefined>;
        declaraciones: DeclaracionMarcada[];
    };
    /** Bonificaciones declaradas: activas en la convocatoria y marcadas. */
    bonificaciones: ReadonlyArray<{ tipo: string; etiqueta: string }>;
    sustentos: Array<{
        id: number;
        requisito_id: number | null;
        bonificacion?: string | null;
        nombre: string;
        estado: EstadoDeSustento;
    }>;
    declaracionesRequeridas: Array<DeclaracionMarcada & { titulo: string }>;
};

export type Faltante = { paso: Paso; mensaje: string };

/** Grupos cuyo requisito necesita al menos un sustento en PDF; en conocimientos es opcional. */
const GRUPOS_SIN_SUSTENTO_OBLIGATORIO = ['conocimientos'];

/** Sustentos que todavía cuentan para un requisito: ni subiendo ni rechazados. */
const ESTADOS_VALIDOS: EstadoDeSustento[] = ['subido', 'verificado'];

/**
 * Lo que falta para enviar, en el orden de los pasos y con el paso donde se corrige
 * (Revisión, FR-012, FR-015, FR-019, FR-020).
 */
export function faltantesParaEnviar(entrada: EntradaDeRevision): Faltante[] {
    const faltantes: Faltante[] = [];
    const { identidad, requisitos, borrador, sustentos } = entrada;

    if (!identidad.dni?.trim() || !identidad.nombres?.trim()) {
        faltantes.push({
            paso: 'datos',
            mensaje: 'Completa tu DNI y tus nombres en tu perfil.',
        });
    }

    for (const requerida of entrada.declaracionesRequeridas) {
        const marcada = borrador.declaraciones.some(
            (declaracion) =>
                declaracion.tipo === requerida.tipo &&
                declaracion.referencia === requerida.referencia &&
                declaracion.sha256 === requerida.sha256,
        );

        if (!marcada) {
            faltantes.push({
                paso: 'declaraciones',
                mensaje: `Lee y acepta «${requerida.titulo}».`,
            });
        }
    }

    for (const requisito of requisitos) {
        const declaracion =
            borrador.respuestas[String(requisito.id)]?.declaracion ?? '';

        if (declaracion.trim() === '') {
            faltantes.push({
                paso: 'expediente',
                mensaje: `Escribe tu declaración para «${requisito.descripcion}».`,
            });
        }

        const conSustento = sustentos.some(
            (sustento) =>
                sustento.requisito_id === requisito.id &&
                ESTADOS_VALIDOS.includes(sustento.estado),
        );

        if (
            !conSustento &&
            !GRUPOS_SIN_SUSTENTO_OBLIGATORIO.includes(requisito.grupo)
        ) {
            faltantes.push({
                paso: 'expediente',
                mensaje: `Adjunta al menos un sustento en PDF para «${requisito.descripcion}».`,
            });
        }
    }

    for (const bonificacion of entrada.bonificaciones) {
        const conSustento = sustentos.some(
            (sustento) =>
                sustento.bonificacion === bonificacion.tipo &&
                ESTADOS_VALIDOS.includes(sustento.estado),
        );

        if (!conSustento) {
            faltantes.push({
                paso: 'expediente',
                mensaje: `Adjunta el sustento en PDF de la bonificación «${bonificacion.etiqueta}».`,
            });
        }
    }

    for (const sustento of sustentos) {
        if (sustento.estado === 'rechazado') {
            faltantes.push({
                paso: 'expediente',
                mensaje: `Reemplaza o quita «${sustento.nombre}»: fue rechazado.`,
            });
        }

        if (sustento.estado === 'pendiente') {
            faltantes.push({
                paso: 'expediente',
                mensaje: `Espera a que termine de subir «${sustento.nombre}».`,
            });
        }
    }

    return faltantes;
}

export type ResumenDeRequisito = {
    id: number;
    descripcion: string;
    /** Tiene su declaración escrita. */
    declarada: boolean;
    /** Sustentos que cuentan: subidos o verificados. */
    sustentos: number;
};

/**
 * Estado de cada requisito del puesto para el resumen de Revisión: si tiene declaración escrita
 * y cuántos sustentos adjuntos válidos tiene.
 */
export function resumenDeRequisitos(
    entrada: Pick<EntradaDeRevision, 'requisitos' | 'borrador' | 'sustentos'>,
): ResumenDeRequisito[] {
    return entrada.requisitos.map((requisito) => ({
        id: requisito.id,
        descripcion: requisito.descripcion,
        declarada:
            (
                entrada.borrador.respuestas[String(requisito.id)]
                    ?.declaracion ?? ''
            ).trim() !== '',
        sustentos: entrada.sustentos.filter(
            (sustento) =>
                sustento.requisito_id === requisito.id &&
                ESTADOS_VALIDOS.includes(sustento.estado),
        ).length,
    }));
}

/**
 * Títulos de las declaraciones, formatos y consentimiento marcados con el contenido vigente
 * (misma referencia y huella que las requeridas).
 */
export function declaracionesAceptadas(
    requeridas: EntradaDeRevision['declaracionesRequeridas'],
    marcadas: DeclaracionMarcada[],
): string[] {
    return requeridas
        .filter((requerida) =>
            marcadas.some(
                (marcada) =>
                    marcada.tipo === requerida.tipo &&
                    marcada.referencia === requerida.referencia &&
                    marcada.sha256 === requerida.sha256,
            ),
        )
        .map(({ titulo }) => titulo);
}
