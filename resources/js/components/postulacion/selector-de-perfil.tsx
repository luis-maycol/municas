import { Link } from '@inertiajs/react';
import { hayCambiosSinGuardar } from '@/lib/cambios-sin-guardar';
import { create as crearExperiencia } from '@/routes/postulante/experiencias';
import { create as crearFormacion } from '@/routes/postulante/formaciones';
import type { EntradaDelPerfil } from '@/types/postulacion';

const AVISO_DE_CAMBIOS =
    'Tienes cambios sin guardar. Si sales ahora se perderán. ¿Quieres salir de todos modos?';

/** Falso cancela la visita: solo se pregunta si hay algo sin guardar en la página. */
function confirmarSalida(): boolean {
    const campos = document.querySelectorAll<
        HTMLInputElement | HTMLTextAreaElement
    >('form input, form textarea');

    return (
        !hayCambiosSinGuardar(
            Array.from(campos, (campo) => ({
                type: campo.type,
                value: campo.value,
                defaultValue: campo.defaultValue,
                checked: 'checked' in campo && campo.checked,
                defaultChecked:
                    'defaultChecked' in campo && campo.defaultChecked,
            })),
        ) || window.confirm(AVISO_DE_CAMBIOS)
    );
}

function Grupo({
    id,
    nombre,
    leyenda,
    entradas,
    elegidas,
    vacio,
    agregar,
    textoAgregar,
}: {
    id: string;
    nombre: string;
    leyenda: string;
    entradas: EntradaDelPerfil[];
    elegidas: number[];
    vacio: string;
    agregar: string;
    textoAgregar: string;
}) {
    return (
        <fieldset className="grid gap-2">
            <legend className="mb-1 text-etiqueta font-semibold">
                {leyenda}
            </legend>
            {entradas.length === 0 ? (
                <p className="text-ayuda text-muted-foreground">{vacio}</p>
            ) : (
                entradas.map((entrada) => (
                    <label
                        key={entrada.id}
                        htmlFor={`${id}-${entrada.id}`}
                        className="flex min-h-11 cursor-pointer items-center gap-3 rounded-lg border border-border px-3 py-2 text-celda"
                    >
                        <input
                            id={`${id}-${entrada.id}`}
                            type="checkbox"
                            name={`${nombre}[]`}
                            value={entrada.id}
                            defaultChecked={elegidas.includes(entrada.id)}
                            className="size-5 accent-primary"
                        />
                        {entrada.descripcion}
                    </label>
                ))
            )}
            <Link
                href={agregar}
                onBefore={confirmarSalida}
                className="w-fit text-ayuda font-semibold text-primary underline underline-offset-4"
            >
                {textoAgregar}
            </Link>
        </fieldset>
    );
}

/**
 * Entradas del perfil que sustentan un requisito (FR-011, FR-013): formaciones y experiencias
 * con casillas. Lo que falte se agrega con los formularios de siempre del perfil, que al guardar
 * devuelven a este asistente (T450).
 */
export default function SelectorDePerfil({
    id,
    convocatoria,
    formaciones,
    experiencias,
    elegidas,
}: {
    id: string;
    /** ID de la convocatoria, para volver aquí tras agregar. */
    convocatoria: number;
    formaciones: EntradaDelPerfil[];
    experiencias: EntradaDelPerfil[];
    elegidas: { formaciones: number[]; experiencias: number[] };
}) {
    return (
        <div className="grid gap-4">
            <Grupo
                id={`${id}-formaciones`}
                nombre="formaciones"
                leyenda="Formación de tu perfil que lo acredita"
                entradas={formaciones}
                elegidas={elegidas.formaciones}
                vacio="Tu perfil todavía no tiene formación registrada."
                agregar={crearFormacion.url({
                    query: { regreso: convocatoria },
                })}
                textoAgregar="Agregar una formación"
            />
            <Grupo
                id={`${id}-experiencias`}
                nombre="experiencias"
                leyenda="Experiencia de tu perfil que lo acredita"
                entradas={experiencias}
                elegidas={elegidas.experiencias}
                vacio="Tu perfil todavía no tiene experiencia registrada."
                agregar={crearExperiencia.url({
                    query: { regreso: convocatoria },
                })}
                textoAgregar="Agregar una experiencia"
            />
        </div>
    );
}
