import { Form } from '@inertiajs/react';
import { useState } from 'react';
import CampoFeDeErratas from '@/components/convocatorias/campo-fe-de-erratas';
import GrupoDeFormulario, {
    CLASE_FORMULARIO_DEL_PANEL,
    PieDeFormulario,
} from '@/components/grupo-de-formulario';
import {
    Campo,
    CLASE_AREA_DE_TEXTO,
} from '@/components/municipalidad-formulario';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { update } from '@/routes/rrhh/convocatorias';
import type { ConvocatoriaDelPanel } from '@/types/convocatorias';

type Props = {
    slug: string;
    convocatoria: ConvocatoriaDelPanel;
    conFeDeErratas: boolean;
    /** Id del texto que explica por qué no se puede editar; sin él, se edita. */
    motivoSoloLectura?: string;
};

function Bonificacion({
    id,
    nombre,
    etiqueta,
    ayuda,
    inicial,
}: {
    id: string;
    nombre: string;
    etiqueta: string;
    ayuda: string;
    inicial: boolean;
}) {
    const [activa, setActiva] = useState(inicial);

    return (
        <div className="flex items-start gap-3">
            <input type="hidden" name={nombre} value={activa ? '1' : '0'} />
            <input
                id={id}
                type="checkbox"
                checked={activa}
                onChange={(evento) => setActiva(evento.target.checked)}
                aria-describedby={`${id}-ayuda`}
                className="mt-1 size-5 shrink-0 accent-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
            />
            <div className="grid gap-1">
                <label htmlFor={id} className="text-etiqueta font-semibold">
                    {etiqueta}
                </label>
                <p
                    id={`${id}-ayuda`}
                    className="text-ayuda text-muted-foreground"
                >
                    {ayuda}
                </p>
            </div>
        </div>
    );
}

/**
 * Pestaña «Datos»: código, objeto y bonificaciones de ley (FR-001, FR-012). Envía la `version`
 * que leyó la página; si otra persona guardó antes, el servidor responde en `version`.
 */
export default function DatosConvocatoria({
    slug,
    convocatoria,
    conFeDeErratas,
    motivoSoloLectura,
}: Props) {
    return (
        <Form
            {...update.form({
                municipalidad: slug,
                convocatoria: convocatoria.id,
            })}
            options={{ preserveScroll: true, preserveState: true }}
            className={CLASE_FORMULARIO_DEL_PANEL}
        >
            {({ processing, errors: erroresDelServidor }) => {
                const errors: Record<string, string | undefined> =
                    erroresDelServidor;
                const invalido = (campo: string) =>
                    errors[campo] ? true : undefined;

                return (
                    <fieldset
                        disabled={motivoSoloLectura !== undefined}
                        aria-describedby={motivoSoloLectura}
                        className="grid min-w-0 gap-6"
                    >
                        <input
                            type="hidden"
                            name="version"
                            value={convocatoria.version}
                        />

                        {errors.version && (
                            <Alert variant="destructive">
                                <AlertDescription>
                                    <p role="alert">{errors.version}</p>
                                </AlertDescription>
                            </Alert>
                        )}

                        <GrupoDeFormulario titulo="Datos de la convocatoria">
                            <Campo
                                id="codigo"
                                etiqueta="Código"
                                ayuda="Único en la municipalidad."
                                error={errors.codigo}
                            >
                                {(describedBy) => (
                                    <Input
                                        id="codigo"
                                        name="codigo"
                                        defaultValue={convocatoria.codigo}
                                        maxLength={60}
                                        autoComplete="off"
                                        required
                                        className="font-mono"
                                        aria-invalid={invalido('codigo')}
                                        aria-describedby={describedBy}
                                    />
                                )}
                            </Campo>
                            <Campo
                                id="objeto"
                                etiqueta="Objeto de la convocatoria"
                                ayuda="Máximo 1 000 caracteres."
                                error={errors.objeto}
                            >
                                {(describedBy) => (
                                    <textarea
                                        id="objeto"
                                        name="objeto"
                                        defaultValue={convocatoria.objeto}
                                        maxLength={1000}
                                        rows={4}
                                        required
                                        className={CLASE_AREA_DE_TEXTO}
                                        aria-invalid={invalido('objeto')}
                                        aria-describedby={describedBy}
                                    />
                                )}
                            </Campo>
                        </GrupoDeFormulario>

                        <GrupoDeFormulario
                            titulo="Bonificaciones de ley"
                            descripcion="Se aplican sobre el puntaje final en la evaluación. Los porcentajes son los de ley y no se editan."
                        >
                            <Bonificacion
                                id="bonificacion_discapacidad"
                                nombre="bonificacion_discapacidad"
                                etiqueta="15 % por discapacidad"
                                ayuda="Ley 29973, Ley General de la Persona con Discapacidad."
                                inicial={convocatoria.bonificacion_discapacidad}
                            />
                            <Bonificacion
                                id="bonificacion_ffaa"
                                nombre="bonificacion_ffaa"
                                etiqueta="10 % por licenciado de las Fuerzas Armadas"
                                ayuda="Ley 29248, Ley del Servicio Militar."
                                inicial={convocatoria.bonificacion_ffaa}
                            />
                        </GrupoDeFormulario>

                        {conFeDeErratas && (
                            <CampoFeDeErratas error={errors.fe_de_erratas} />
                        )}

                        {motivoSoloLectura === undefined && (
                            <PieDeFormulario>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Guardar datos
                                </Button>
                            </PieDeFormulario>
                        )}
                    </fieldset>
                );
            }}
        </Form>
    );
}
