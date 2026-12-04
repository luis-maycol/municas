import { Form, Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { Campo, CLASE_SELECT } from '@/components/municipalidad-formulario';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { show as perfil } from '@/routes/postulante/perfil';
import type { RouteFormDefinition } from '@/wayfinder';

export type DatosDeFormacion = {
    id: number;
    nivel: string;
    institucion: string;
    carrera: string;
    fecha_obtencion: string;
};

export type NivelDeFormacion = { valor: string; etiqueta: string };

type Props = {
    accion: RouteFormDefinition<'post'>;
    niveles: NivelDeFormacion[];
    formacion?: DatosDeFormacion;
    etiquetaDelBoton: string;
    deshabilitado?: boolean;
    /** Adónde lleva «Cancelar»; por defecto, al perfil. */
    volverA?: InertiaLinkProps['href'];
};

/**
 * Formulario de una formación académica del postulante (FR-013). El aviso del tope llega
 * del servidor en `formacion`.
 */
export default function FormacionFormulario({
    accion,
    niveles,
    formacion,
    etiquetaDelBoton,
    deshabilitado = false,
    volverA = perfil(),
}: Props) {
    return (
        <Form
            {...accion}
            options={{ preserveScroll: true }}
            className="grid gap-6 rounded-xl border border-border bg-card p-5 sm:p-8"
        >
            {({ processing, errors: erroresDelServidor }) => {
                const errors: Record<string, string | undefined> =
                    erroresDelServidor;
                const invalido = (nombre: string) =>
                    errors[nombre] ? true : undefined;

                return (
                    <>
                        {errors.formacion && (
                            <Alert variant="destructive">
                                <AlertDescription>
                                    {errors.formacion}
                                </AlertDescription>
                            </Alert>
                        )}

                        <Campo id="nivel" etiqueta="Nivel" error={errors.nivel}>
                            {(describedBy) => (
                                <select
                                    id="nivel"
                                    name="nivel"
                                    defaultValue={formacion?.nivel ?? ''}
                                    required
                                    className={CLASE_SELECT}
                                    aria-invalid={invalido('nivel')}
                                    aria-describedby={describedBy}
                                >
                                    <option value="" disabled>
                                        Elige el nivel
                                    </option>
                                    {niveles.map((nivel) => (
                                        <option
                                            key={nivel.valor}
                                            value={nivel.valor}
                                        >
                                            {nivel.etiqueta}
                                        </option>
                                    ))}
                                </select>
                            )}
                        </Campo>

                        <Campo
                            id="carrera"
                            etiqueta="Carrera o grado"
                            ayuda="Por ejemplo: Ingeniería de Sistemas o Bachiller en Contabilidad."
                            error={errors.carrera}
                        >
                            {(describedBy) => (
                                <Input
                                    id="carrera"
                                    name="carrera"
                                    defaultValue={formacion?.carrera}
                                    maxLength={200}
                                    required
                                    aria-invalid={invalido('carrera')}
                                    aria-describedby={describedBy}
                                />
                            )}
                        </Campo>

                        <Campo
                            id="institucion"
                            etiqueta="Institución"
                            error={errors.institucion}
                        >
                            {(describedBy) => (
                                <Input
                                    id="institucion"
                                    name="institucion"
                                    defaultValue={formacion?.institucion}
                                    maxLength={200}
                                    required
                                    aria-invalid={invalido('institucion')}
                                    aria-describedby={describedBy}
                                />
                            )}
                        </Campo>

                        <Campo
                            id="fecha_obtencion"
                            etiqueta="Fecha de obtención"
                            error={errors.fecha_obtencion}
                        >
                            {(describedBy) => (
                                <Input
                                    id="fecha_obtencion"
                                    name="fecha_obtencion"
                                    type="date"
                                    defaultValue={formacion?.fecha_obtencion}
                                    required
                                    className="sm:max-w-60"
                                    aria-invalid={invalido('fecha_obtencion')}
                                    aria-describedby={describedBy}
                                />
                            )}
                        </Campo>

                        <div className="flex flex-col-reverse gap-3 sm:flex-row">
                            <Button
                                variant="outline"
                                asChild
                                className="w-full sm:w-auto"
                            >
                                <Link href={volverA}>Cancelar</Link>
                            </Button>
                            <Button
                                type="submit"
                                disabled={processing || deshabilitado}
                                className="w-full sm:w-auto"
                            >
                                {processing && <Spinner />}
                                {etiquetaDelBoton}
                            </Button>
                        </div>
                    </>
                );
            }}
        </Form>
    );
}
