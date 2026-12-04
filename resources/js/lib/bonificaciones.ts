/*
 * Bonificaciones de ley que se pueden declarar (FR-018). Los porcentajes son los de la ley y los
 * mismos que muestra el portal; la etiqueta es la de `TipoBonificacion` en el servidor.
 */

export type TipoDeBonificacion = 'discapacidad' | 'ffaa';

export const BONIFICACIONES: ReadonlyArray<{
    tipo: TipoDeBonificacion;
    etiqueta: string;
    explicacion: string;
}> = [
    {
        tipo: 'discapacidad',
        etiqueta: 'Persona con discapacidad',
        explicacion:
            '15 % sobre el puntaje final (Ley 29973). Adjunta tu certificado de discapacidad del CONADIS o un documento equivalente.',
    },
    {
        tipo: 'ffaa',
        etiqueta: 'Licenciado de las Fuerzas Armadas',
        explicacion:
            '10 % sobre el puntaje final (Ley 29248). Adjunta tu documento de licenciamiento.',
    },
];

/** Las que cuentan: activas en la convocatoria y marcadas en el borrador. */
export function bonificacionesDeclaradas(
    activas: Record<TipoDeBonificacion, boolean>,
    marcadas: string[],
) {
    return BONIFICACIONES.filter(
        ({ tipo }) => activas[tipo] && marcadas.includes(tipo),
    );
}
