import { Form, Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import {
    Campo,
    CLASE_AREA_DE_TEXTO,
} from '@/components/municipalidad-formulario';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { show as perfil } from '@/routes/postulante/perfil';
import type { RouteFormDefinition } from '@/wayfinder';

export type DatosDeExperiencia = {
    id: number;
    entidad: string;
    cargo: string;
    funciones: string | null;
    fecha_inicio: string;
    fecha_fin: string | null;
    actual: boolean;
    es_sector_publico: boolean;
};

type Props = {
    accion: RouteFormDefinition<'post'>;
    experiencia?: DatosDeExperiencia;
    etiquetaDelBoton: string;
    deshabilitado?: boolean;
    /** Adónde lleva «Cancelar»; por defecto, al perfil. */
    volverA?: InertiaLinkProps['href'];
};

/**
 * Formulario de una experiencia laboral del postulante (FR-013). Con «Es mi trabajo actual»
 * la fecha de fin se desactiva y el servidor la descarta. El aviso del tope llega en
 * `experiencia`.
 */
export default function ExperienciaFormulario({
    accion,
    experiencia,
    etiquetaDelBoton,
    deshabilitado = false,
    volverA = perfil(),
}: Props) {
    const [esActual, setEsActual] = useState(experiencia?.actual ?? false);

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
                        {errors.experiencia && (
                            <Alert variant="destructive">
                                <AlertDescription>
                                    {errors.experiencia}
                                </AlertDescription>
                            </Alert>
                        )}

                        <Campo id="cargo" etiqueta="Cargo" error={errors.cargo}>
                            {(describedBy) => (
                                <Input
                                    id="cargo"
                                    name="cargo"
                                    defaultValue={experiencia?.cargo}
                                    maxLength={200}
                                    required
                                    aria-invalid={invalido('cargo')}
                                    aria-describedby={describedBy}
                                />
                            )}
                        </Campo>

                        <Campo
                            id="entidad"
                            etiqueta="Entidad o empresa"
                            error={errors.entidad}
                        >
                            {(describedBy) => (
                                <Input
                                    id="entidad"
                                    name="entidad"
                                    defaultValue={experiencia?.entidad}
                                    maxLength={200}
                                    required
                                    aria-invalid={invalido('entidad')}
                                    aria-describedby={describedBy}
                                />
                            )}
                        </Campo>

                        <div className="grid gap-2">
                            <div className="flex items-start gap-3">
                                <Checkbox
                                    id="es_sector_publico"
                                    name="es_sector_publico"
                                    value="1"
                                    defaultChecked={
                                        experiencia?.es_sector_publico
                                    }
                                    className="mt-0.5 size-5"
                                />
                                <Label
                                    htmlFor="es_sector_publico"
                                    className="leading-snug font-normal"
                                >
                                    Fue en el sector público
                                </Label>
                            </div>
                        </div>

                        <Campo
                            id="funciones"
                            etiqueta="Funciones (opcional)"
                            ayuda="Resume tus tareas principales."
                            error={errors.funciones}
                        >
                            {(describedBy) => (
                                <textarea
                                    id="funciones"
                                    name="funciones"
                                    defaultValue={experiencia?.funciones ?? ''}
                                    maxLength={5000}
                                    rows={4}
                                    className={CLASE_AREA_DE_TEXTO}
                                    aria-invalid={invalido('funciones')}
                                    aria-describedby={describedBy}
                                />
                            )}
                        </Campo>

                        <div className="grid gap-2">
                            <div className="flex items-start gap-3">
                                <Checkbox
                                    id="actual"
                                    name="actual"
                                    value="1"
                                    checked={esActual}
                                    onCheckedChange={(marcado) =>
                                        setEsActual(marcado === true)
                                    }
                                    className="mt-0.5 size-5"
                                    aria-describedby={
                                        errors.actual
                                            ? 'actual-error'
                                            : undefined
                                    }
                                />
                                <Label
                                    htmlFor="actual"
                                    className="leading-snug font-normal"
                                >
                                    Es mi trabajo actual
                                </Label>
                            </div>
                            <InputError
                                id="actual-error"
                                role="alert"
                                message={errors.actual}
                            />
                        </div>

                        <div className="grid gap-6 sm:grid-cols-2">
                            <Campo
                                id="fecha_inicio"
                                etiqueta="Fecha de inicio"
                                error={errors.fecha_inicio}
                            >
                                {(describedBy) => (
                                    <Input
                                        id="fecha_inicio"
                                        name="fecha_inicio"
                                        type="date"
                                        defaultValue={experiencia?.fecha_inicio}
                                        required
                                        aria-invalid={invalido('fecha_inicio')}
                                        aria-describedby={describedBy}
                                    />
                                )}
                            </Campo>

                            <Campo
                                id="fecha_fin"
                                etiqueta="Fecha de fin"
                                ayuda={
                                    esActual
                                        ? 'No se pide porque es tu trabajo actual.'
                                        : undefined
                                }
                                error={errors.fecha_fin}
                            >
                                {(describedBy) => (
                                    <Input
                                        id="fecha_fin"
                                        name="fecha_fin"
                                        type="date"
                                        defaultValue={
                                            experiencia?.fecha_fin ?? undefined
                                        }
                                        disabled={esActual}
                                        required={!esActual}
                                        aria-invalid={invalido('fecha_fin')}
                                        aria-describedby={describedBy}
                                    />
                                )}
                            </Campo>
                        </div>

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
