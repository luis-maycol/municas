import { Form } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import { CLASE_AREA_DE_TEXTO } from '@/components/municipalidad-formulario';
import SelectorDePerfil from '@/components/postulacion/selector-de-perfil';
import SustentosDelDestino from '@/components/postulacion/sustentos-del-destino';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/postulacion/requisitos';
import type {
    LimitesDelExpediente,
    PerfilDelAsistente,
    RequisitoDelPuesto,
    RespuestaDelBorrador,
    RutaDeLaConvocatoria,
    SustentoDelBorrador,
} from '@/types/postulacion';

const MAXIMO_DE_LA_DECLARACION = 1000;

/**
 * Ficha de un requisito (FR-011 a FR-016): la declaración (hasta 1 000 caracteres), las entradas
 * del perfil que lo acreditan y sus sustentos en PDF. La declaración se guarda en el servidor
 * con la revisión que se ve; los sustentos se suben directo al almacenamiento.
 */
export default function FichaDeRequisito({
    ruta,
    requisito,
    respuesta,
    revision,
    perfil,
    sustentos,
    limites,
    editable,
}: {
    ruta: RutaDeLaConvocatoria;
    requisito: RequisitoDelPuesto;
    respuesta: RespuestaDelBorrador | undefined;
    revision: number;
    perfil: PerfilDelAsistente;
    sustentos: SustentoDelBorrador[];
    limites: LimitesDelExpediente;
    editable: boolean;
}) {
    const id = `requisito-${requisito.id}`;
    const [largo, setLargo] = useState(respuesta?.declaracion?.length ?? 0);
    const exigeSustento = requisito.grupo !== 'conocimientos';

    return (
        <article
            aria-labelledby={`${id}-titulo`}
            className="grid gap-5 rounded-xl border border-border bg-card p-5 sm:p-6"
        >
            <header className="grid gap-1">
                <p className="text-ayuda font-semibold text-muted-foreground">
                    {requisito.grupo_etiqueta}
                </p>
                <h3 id={`${id}-titulo`} className="text-etiqueta font-semibold">
                    {requisito.descripcion}
                </h3>
                <p className="text-ayuda text-muted-foreground">
                    {exigeSustento
                        ? 'Escribe cómo lo cumples y adjunta al menos un sustento en PDF.'
                        : 'Escribe cómo lo cumples. El sustento en PDF es opcional.'}
                </p>
            </header>

            <Form
                {...update.form([...ruta, requisito.id])}
                options={{ preserveScroll: true }}
                className="grid gap-4"
            >
                {({ processing, errors }) => (
                    <>
                        <input type="hidden" name="revision" value={revision} />
                        <div className="grid gap-2">
                            <label
                                htmlFor={`${id}-declaracion`}
                                className="text-etiqueta font-semibold"
                            >
                                Tu declaración
                            </label>
                            <textarea
                                id={`${id}-declaracion`}
                                name="declaracion"
                                defaultValue={respuesta?.declaracion ?? ''}
                                maxLength={MAXIMO_DE_LA_DECLARACION}
                                disabled={!editable}
                                onChange={(evento) =>
                                    setLargo(evento.target.value.length)
                                }
                                aria-describedby={`${id}-contador${errors.declaracion ? ` ${id}-error` : ''}`}
                                aria-invalid={
                                    errors.declaracion ? true : undefined
                                }
                                className={CLASE_AREA_DE_TEXTO}
                            />
                            <p
                                id={`${id}-contador`}
                                className="text-ayuda text-muted-foreground"
                            >
                                {largo} de {MAXIMO_DE_LA_DECLARACION} caracteres
                            </p>
                            <InputError
                                id={`${id}-error`}
                                role="alert"
                                message={
                                    errors.declaracion ??
                                    errors['formaciones.0'] ??
                                    errors['experiencias.0']
                                }
                            />
                        </div>

                        <SelectorDePerfil
                            id={id}
                            convocatoria={ruta[1]}
                            formaciones={perfil.formaciones}
                            experiencias={perfil.experiencias}
                            elegidas={{
                                formaciones: respuesta?.formaciones ?? [],
                                experiencias: respuesta?.experiencias ?? [],
                            }}
                        />

                        <div>
                            <Button
                                type="submit"
                                disabled={processing || !editable}
                            >
                                {processing && <Spinner />}
                                Guardar este requisito
                            </Button>
                        </div>
                    </>
                )}
            </Form>

            <section aria-labelledby={`${id}-sustentos`} className="grid gap-3">
                <h4
                    id={`${id}-sustentos`}
                    className="text-etiqueta font-semibold"
                >
                    Sustentos
                </h4>
                <SustentosDelDestino
                    ruta={ruta}
                    destino={{ requisito_id: requisito.id }}
                    sustentos={sustentos}
                    limites={limites}
                    editable={editable}
                />
            </section>
        </article>
    );
}
