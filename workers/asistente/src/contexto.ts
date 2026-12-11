import type {
    Contexto,
    Entorno,
    OpcionesDeFetchDelBorde,
    Peticion,
} from './tipos';

/**
 * Pide el contexto público a Laravel (R-122, R-126): `URL_CONTEXTO` en desarrollo o, sin ella, el
 * mismo origen de la petición + `RUTA_CONTEXTO`, que no coincide con la ruta del Worker y va al
 * VPS. Filtrado por la página y con 300 s de caché del borde (FR-021). Lanza si la respuesta no
 * es un contexto válido: el Worker responde «no disponible».
 */
export async function obtenerContexto(
    peticion: Peticion,
    entorno: Entorno,
    origen: string,
): Promise<Contexto> {
    const url = new URL(
        entorno.URL_CONTEXTO ?? `${origen}${entorno.RUTA_CONTEXTO}`,
    );

    if (peticion.municipalidad !== null) {
        url.searchParams.set('municipalidad', peticion.municipalidad);
    }

    if (peticion.convocatoria !== null) {
        url.searchParams.set('convocatoria', String(peticion.convocatoria));
    }

    const opciones: OpcionesDeFetchDelBorde = {
        headers: { Accept: 'application/json' },
        cf: { cacheTtl: 300, cacheEverything: true },
    };
    const respuesta = await fetch(url.toString(), opciones);

    if (!respuesta.ok) {
        throw new Error(`El contexto respondió ${respuesta.status}`);
    }

    const contexto = (await respuesta.json()) as Partial<Contexto> | null;

    if (contexto === null || !Array.isArray(contexto.convocatorias)) {
        throw new Error('El contexto no tiene convocatorias');
    }

    return contexto as Contexto;
}
