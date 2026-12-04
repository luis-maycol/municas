/** Lo que se mira de un campo del formulario: su valor actual frente al que llegó del servidor. */
export type CampoDeFormulario = {
    type: string;
    value: string;
    defaultValue: string;
    checked: boolean;
    defaultChecked: boolean;
};

/** Los archivos se suben al elegirlos y los ocultos no los escribe el usuario. */
const SIN_CONTENIDO_PROPIO = ['file', 'hidden', 'submit', 'button'];

/**
 * Dice si hay algo escrito o marcado que todavía no se guardó (T450): se pregunta antes de
 * dejar el asistente, porque el borrador vive en el servidor y no en el navegador (R-97).
 */
export function hayCambiosSinGuardar(
    campos: Iterable<CampoDeFormulario>,
): boolean {
    return Array.from(campos).some((campo) => {
        if (SIN_CONTENIDO_PROPIO.includes(campo.type)) {
            return false;
        }

        return campo.type === 'checkbox' || campo.type === 'radio'
            ? campo.checked !== campo.defaultChecked
            : campo.value !== campo.defaultValue;
    });
}
