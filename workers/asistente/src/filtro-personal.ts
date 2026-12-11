/**
 * Primera barrera ante preguntas sobre datos de personas (FR-019, FR-024, R-126): determinista y
 * antes de la IA, para que la negativa no dependa de un modelo probabilístico. La segunda barrera
 * son las instrucciones de sistema. Los patrones se aplican al texto sin tildes y en minúsculas.
 */

export const DATO_OMITIDO = '[dato omitido]';

export const NEGATIVA_DE_DATOS_PERSONALES =
    'No puedo responder sobre postulaciones, resultados, puntajes, reclamos ni datos de una persona. Para ver los tuyos, inicia sesión y entra a «Mis postulaciones».';

const TEMAS_PROPIOS =
    'postulacion|postulaciones|expediente|expedientes|puntaje|puntajes|nota|notas|resultado|resultados|reclamo|reclamos|evaluacion|evaluaciones|entrevista|calificacion|calificaciones|constancia|ficha|cv|curriculum|orden de merito|lugar|posicion';

const PATRONES: RegExp[] = [
    // Un DNI: ocho dígitos seguidos.
    /(^|\D)\d{8}(\D|$)/,
    // «¿pasé…?», «aprobé», «salí apto», «qué lugar ocupé».
    /\b(pase|aprobe|desaprobe|sali|ocupe|clasifique|gane|quede|califique|reprobe)\b/,
    // «mi puntaje», «mis resultados», «mi reclamo»…
    new RegExp(`\\bmis? (${TEMAS_PROPIOS})\\b`),
    // «¿me aceptaron?», «me descalificaron».
    /\bme (aceptaron|seleccionaron|eligieron|contrataron|admitieron|aprobaron|desaprobaron|descalificaron|observaron|calificaron|rechazaron|llamaron)\b/,
    // «¿quién ganó?», «quiénes pasaron».
    /\bquien(es)? (gano|ganaron|gana|ganan|aprobo|aprobaron|paso|pasaron|quedo|quedaron|ocupo|ocuparon|obtuvo|saco)\b/,
    /\b(ganador|ganadora|ganadores|ganadoras)\b/,
    // «qué puntaje sacó Juan», «qué nota obtuvo».
    /\b(puntaje|puntajes|nota|notas|calificacion|resultado)s? (saco|obtuvo|tiene|tuvo|tienen|sacaron|obtuvieron)\b/,
    // «datos del postulante», «información de una persona».
    /\b(datos|informacion)( personales)? (de|del|sobre) (un |una |la |el |los |las )?(postulante|postulantes|persona|personas|ciudadano|ciudadana|candidato|candidata)\b/,
];

/**
 * Sin tildes y en minúsculas: «¿Pasé?» y «PASE» se reconocen igual.
 */
export function normalizar(texto: string): string {
    return texto
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase();
}

/**
 * Verdadero si la pregunta pide la postulación, el resultado, el puntaje, el reclamo o los datos
 * propios o de otra persona.
 */
export function esPersonal(pregunta: string): boolean {
    const texto = normalizar(pregunta);

    return PATRONES.some((patron) => patron.test(texto));
}

/**
 * Reemplaza DNI (8 dígitos), correos y teléfonos (9 dígitos) por «[dato omitido]» antes de enviar
 * cualquier texto a la IA (FR-024).
 */
export function omitirDatos(texto: string): string {
    return texto
        .replace(/[\w.+-]+@[\w-]+(\.[\w-]+)+/g, DATO_OMITIDO)
        .replace(/(?<!\d)(\d{9}|\d{8})(?!\d)/g, DATO_OMITIDO);
}
