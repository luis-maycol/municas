import type {
    Contexto,
    ConvocatoriaDelContexto,
    Enlace,
    Peticion,
} from './tipos';

/**
 * La IA nunca decide un enlace (FR-018, R-126): el Worker borra toda URL de su texto y arma los
 * enlaces con las convocatorias del contexto.
 */

/**
 * Texto plano sin URL: un enlace en Markdown queda como su texto y las direcciones se borran.
 */
export function limpiarUrls(texto: string): string {
    return texto
        .replace(/\[([^\]]+)\]\([^)]*\)/g, '$1')
        .replace(/\b(?:https?:\/\/|www\.)\S+/gi, '')
        .replace(/[ \t]{2,}/g, ' ')
        .replace(/ +([.,;:!?])/g, '$1')
        .trim();
}

/**
 * Quita el Markdown que el modelo escriba aunque se le pida texto plano: negritas con ** y __,
 * encabezados # al inicio de línea y backticks. Una viñeta «* » o «+ » al inicio de línea, con o
 * sin sangría, pasa a «- »; un asterisco dentro del texto no se toca. Conserva los guiones de
 * lista y los saltos de línea.
 */
export function limpiarMarkdown(texto: string): string {
    return texto
        .replace(/\*\*|__|`/g, '')
        .replace(/^[ \t]*#{1,6}(?:[ \t]+|$)/gm, '')
        .replace(/^[ \t]*[*+][ \t]+/gm, '- ');
}

function enlaceDe(convocatoria: ConvocatoriaDelContexto): Enlace {
    return {
        titulo: `${convocatoria.codigo} · ${convocatoria.municipalidad}`,
        url: convocatoria.url,
    };
}

/**
 * La convocatoria de la página (si la hay) y luego las que la respuesta nombra por código, en el
 * orden en que aparecen, sin repetir. Un código que no está en el contexto no da enlace.
 */
export function armarEnlaces(
    respuesta: string,
    contexto: Contexto,
    peticion: Pick<Peticion, 'municipalidad' | 'convocatoria'>,
): Enlace[] {
    const elegidas: ConvocatoriaDelContexto[] = [];

    if (peticion.convocatoria !== null) {
        const sufijo = `/convocatorias/${peticion.convocatoria}`;
        const dePagina = contexto.convocatorias.find(
            (convocatoria) =>
                convocatoria.url.endsWith(sufijo) &&
                (peticion.municipalidad === null ||
                    convocatoria.municipalidad_slug === peticion.municipalidad),
        );

        if (dePagina !== undefined) {
            elegidas.push(dePagina);
        }
    }

    const texto = respuesta.toUpperCase();
    const nombradas = contexto.convocatorias
        .map((convocatoria) => ({
            convocatoria,
            posicion: texto.indexOf(convocatoria.codigo.toUpperCase()),
        }))
        .filter(({ posicion }) => posicion >= 0)
        .sort((una, otra) => una.posicion - otra.posicion);

    for (const { convocatoria } of nombradas) {
        if (!elegidas.includes(convocatoria)) {
            elegidas.push(convocatoria);
        }
    }

    return elegidas.map(enlaceDe);
}
