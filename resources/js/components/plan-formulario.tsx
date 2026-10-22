import { Form, Link } from '@inertiajs/react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index } from '@/routes/admin/planes';
import type { RouteFormDefinition } from '@/wayfinder';

export type DatosDePlan = {
    id: number;
    nombre: string;
    max_convocatorias_activas: number;
    max_usuarios: number;
    max_almacenamiento_mb: number;
};

type Props = {
    accion: RouteFormDefinition<'post'>;
    plan?: DatosDePlan;
    etiquetaDelBoton: string;
};

const LIMITES = [
    {
        nombre: 'max_convocatorias_activas',
        etiqueta: 'Máximo de convocatorias activas',
        ayuda: 'Cuántas convocatorias puede tener abiertas a la vez.',
    },
    {
        nombre: 'max_usuarios',
        etiqueta: 'Máximo de usuarios',
        ayuda: 'Cuentas de personal (RRHH y evaluadores) de la municipalidad.',
    },
    {
        nombre: 'max_almacenamiento_mb',
        etiqueta: 'Máximo de almacenamiento (MB)',
        ayuda: 'Espacio total para los expedientes en PDF.',
    },
] as const;

export default function PlanFormulario({
    accion,
    plan,
    etiquetaDelBoton,
}: Props) {
    return (
        <Form
            {...accion}
            options={{ preserveScroll: true }}
            className="grid max-w-xl gap-6 rounded-xl border border-border bg-card p-6 md:p-8"
        >
            {({ processing, errors: erroresDelServidor }) => {
                const errors: Record<string, string | undefined> =
                    erroresDelServidor;

                return (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="nombre">Nombre del plan</Label>
                            <Input
                                id="nombre"
                                name="nombre"
                                defaultValue={plan?.nombre}
                                maxLength={60}
                                required
                                aria-invalid={errors.nombre ? true : undefined}
                                aria-describedby={
                                    errors.nombre ? 'nombre-error' : undefined
                                }
                            />
                            <InputError
                                id="nombre-error"
                                role="alert"
                                message={errors.nombre}
                                className="text-destructive"
                            />
                        </div>

                        {LIMITES.map(({ nombre, etiqueta, ayuda }) => (
                            <div key={nombre} className="grid gap-2">
                                <Label htmlFor={nombre}>{etiqueta}</Label>
                                <Input
                                    id={nombre}
                                    name={nombre}
                                    type="number"
                                    inputMode="numeric"
                                    min={1}
                                    step={1}
                                    defaultValue={plan?.[nombre]}
                                    required
                                    aria-invalid={
                                        errors[nombre] ? true : undefined
                                    }
                                    aria-describedby={
                                        errors[nombre]
                                            ? `${nombre}-error`
                                            : `${nombre}-ayuda`
                                    }
                                />
                                <p
                                    id={`${nombre}-ayuda`}
                                    className="text-sm text-muted-foreground"
                                >
                                    {ayuda}
                                </p>
                                <InputError
                                    id={`${nombre}-error`}
                                    role="alert"
                                    message={errors[nombre]}
                                    className="text-destructive"
                                />
                            </div>
                        ))}

                        <div className="flex flex-wrap items-center gap-3">
                            <Button type="submit" disabled={processing}>
                                {processing && <Spinner />}
                                {etiquetaDelBoton}
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={index()}>Cancelar</Link>
                            </Button>
                        </div>
                    </>
                );
            }}
        </Form>
    );
}
