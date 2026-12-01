import { router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { create as crearExperiencia } from '@/routes/postulante/experiencias';
import { create as crearFormacion } from '@/routes/postulante/formaciones';
import type { EntradaDelPerfil } from '@/types/postulacion';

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
            <a
                href={agregar}
                target="_blank"
                rel="noopener noreferrer"
                className="w-fit text-ayuda font-semibold text-primary underline underline-offset-4"
            >
                {textoAgregar} (se abre en otra pestaña)
            </a>
        </fieldset>
    );
}

/**
 * Entradas del perfil que sustentan un requisito (FR-011, FR-013): formaciones y experiencias
 * con casillas. Lo que falte se agrega en el perfil (en otra pestaña, con sus formularios de
 * siempre) y luego se actualiza la lista sin perder el borrador.
 */
export default function SelectorDePerfil({
    id,
    formaciones,
    experiencias,
    elegidas,
}: {
    id: string;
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
                agregar={crearFormacion.url()}
                textoAgregar="Agregar una formación"
            />
            <Grupo
                id={`${id}-experiencias`}
                nombre="experiencias"
                leyenda="Experiencia de tu perfil que lo acredita"
                entradas={experiencias}
                elegidas={elegidas.experiencias}
                vacio="Tu perfil todavía no tiene experiencia registrada."
                agregar={crearExperiencia.url()}
                textoAgregar="Agregar una experiencia"
            />
            <div>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={() => router.reload({ only: ['perfil'] })}
                >
                    Ya las agregué: actualizar la lista
                </Button>
            </div>
        </div>
    );
}
