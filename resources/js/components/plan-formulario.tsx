import { Form, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import GrupoDeFormulario, {
    CLASE_CAMPO_EN_SUBGRID,
    CLASE_DOS_COLUMNAS,
    CLASE_FORMULARIO_DEL_PANEL,
    CLASE_TRES_COLUMNAS,
    PieDeFormulario,
} from '@/components/grupo-de-formulario';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { index } from '@/routes/admin/planes';
import type { RouteFormDefinition } from '@/wayfinder';

export type DatosDePlan = {
    id: number;
    nombre: string;
    descripcion: string;
    max_convocatorias_activas: number;
    max_usuarios: number;
    max_almacenamiento_mb: number;
    precio_mensual_centimos: number;
    precio_trimestral_centimos: number;
    precio_anual_centimos: number;
    visible: boolean;
    recomendado: boolean;
    orden: number;
    version: number;
};

type Props = {
    accion: RouteFormDefinition<'post'>;
    plan?: DatosDePlan;
    etiquetaDelBoton: string;
};

type PropsDelFormulario = Props & {
    /** Plan que llega ahora en las props; puede ser más nuevo que el leído (`plan`). */
    planActual?: DatosDePlan;
    alRecargar: () => void;
};

const AVISO_DE_EDICION_CONCURRENTE =
    'Otra persona cambió este plan mientras lo editabas. Recarga la página para ver los valores actuales.';

const MAXIMO_DESCRIPCION = 120;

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

const PRECIOS = [
    {
        nombre: 'precio_mensual',
        columna: 'precio_mensual_centimos',
        etiqueta: 'Precio mensual (S/)',
    },
    {
        nombre: 'precio_trimestral',
        columna: 'precio_trimestral_centimos',
        etiqueta: 'Precio trimestral (S/)',
    },
    {
        nombre: 'precio_anual',
        columna: 'precio_anual_centimos',
        etiqueta: 'Precio anual (S/)',
    },
] as const;

/**
 * Céntimos a soles como se escriben en el campo («1680.50»), sin pasar por float.
 */
function solesEditables(centimos: number): string {
    return `${Math.trunc(centimos / 100)}.${String(centimos % 100).padStart(2, '0')}`;
}

/**
 * Bloqueo optimista en la interfaz (FR-008): el formulario envía la `version` que leyó al
 * abrirse, no la que traigan las props después. Cuando un guardado se rechaza, Inertia vuelve a
 * la página con el plan ya actualizado por la otra persona; si el formulario lo adoptara (o se
 * volviera a montar), perdería el aviso y el siguiente «Guardar» sobrescribiría sin avisar.
 * Solo «Recargar» adopta los valores actuales.
 */
export default function PlanFormulario({
    accion,
    plan,
    etiquetaDelBoton,
}: Props) {
    const [planLeido, setPlanLeido] = useState(plan);

    return (
        <FormularioDePlan
            key={planLeido?.version ?? 'nuevo'}
            accion={accion}
            plan={planLeido}
            planActual={plan}
            etiquetaDelBoton={etiquetaDelBoton}
            alRecargar={() =>
                router.reload({
                    onSuccess: (pagina) =>
                        setPlanLeido(pagina.props.plan as DatosDePlan),
                })
            }
        />
    );
}

export function FormularioDePlan({
    accion,
    plan,
    planActual,
    etiquetaDelBoton,
    alRecargar,
}: PropsDelFormulario) {
    const cambiadoPorOtraPersona =
        plan !== undefined &&
        planActual !== undefined &&
        planActual.version !== plan.version;
    const [descripcion, setDescripcion] = useState(plan?.descripcion ?? '');
    const [visible, setVisible] = useState(plan?.visible ?? true);
    const [recomendado, setRecomendado] = useState(plan?.recomendado ?? false);

    return (
        <Form
            {...accion}
            options={{ preserveScroll: true }}
            className={CLASE_FORMULARIO_DEL_PANEL}
        >
            {({ processing, errors: erroresDelServidor }) => {
                const errors: Record<string, string | undefined> =
                    erroresDelServidor;
                const avisoDeVersion =
                    errors.version ??
                    (cambiadoPorOtraPersona
                        ? AVISO_DE_EDICION_CONCURRENTE
                        : undefined);

                return (
                    <>
                        {avisoDeVersion && (
                            <Alert variant="destructive" role="alert">
                                <AlertDescription className="grid gap-3">
                                    <p>{avisoDeVersion}</p>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="w-fit"
                                        onClick={alRecargar}
                                    >
                                        Recargar
                                    </Button>
                                </AlertDescription>
                            </Alert>
                        )}

                        {plan && (
                            <input
                                type="hidden"
                                name="version"
                                value={plan.version}
                            />
                        )}

                        <GrupoDeFormulario titulo="Datos del plan">
                            <div className="grid gap-2">
                                <Label htmlFor="nombre">Nombre del plan</Label>
                                <Input
                                    id="nombre"
                                    name="nombre"
                                    defaultValue={plan?.nombre}
                                    maxLength={60}
                                    required
                                    aria-invalid={
                                        errors.nombre ? true : undefined
                                    }
                                    aria-describedby={
                                        errors.nombre
                                            ? 'nombre-error'
                                            : undefined
                                    }
                                />
                                <InputError
                                    id="nombre-error"
                                    role="alert"
                                    message={errors.nombre}
                                    className="text-destructive"
                                />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="descripcion">
                                    Descripción: para quién es
                                </Label>
                                <Input
                                    id="descripcion"
                                    name="descripcion"
                                    value={descripcion}
                                    onChange={(evento) =>
                                        setDescripcion(evento.target.value)
                                    }
                                    maxLength={MAXIMO_DESCRIPCION}
                                    required
                                    aria-invalid={
                                        errors.descripcion ? true : undefined
                                    }
                                    aria-describedby={
                                        errors.descripcion
                                            ? 'descripcion-error descripcion-contador'
                                            : 'descripcion-contador'
                                    }
                                />
                                <p
                                    id="descripcion-contador"
                                    className="text-ayuda text-muted-foreground"
                                >
                                    {descripcion.length} de {MAXIMO_DESCRIPCION}{' '}
                                    caracteres. Se muestra en la landing y en
                                    «Mi plan».
                                </p>
                                <InputError
                                    id="descripcion-error"
                                    role="alert"
                                    message={errors.descripcion}
                                    className="text-destructive"
                                />
                            </div>
                        </GrupoDeFormulario>

                        <GrupoDeFormulario
                            titulo="Precios"
                            idDescripcion="precios-ayuda"
                            descripcion="Montos finales en soles: cada precio incluye IGV. Usa punto o coma para los céntimos, con a lo sumo dos decimales."
                        >
                            <div className={CLASE_TRES_COLUMNAS}>
                                {PRECIOS.map(
                                    ({ nombre, columna, etiqueta }) => (
                                        <div
                                            key={nombre}
                                            className={CLASE_CAMPO_EN_SUBGRID}
                                        >
                                            <Label htmlFor={nombre}>
                                                {etiqueta}
                                            </Label>
                                            <Input
                                                id={nombre}
                                                name={nombre}
                                                inputMode="decimal"
                                                autoComplete="off"
                                                defaultValue={
                                                    plan
                                                        ? solesEditables(
                                                              plan[columna],
                                                          )
                                                        : undefined
                                                }
                                                required
                                                aria-invalid={
                                                    errors[nombre]
                                                        ? true
                                                        : undefined
                                                }
                                                aria-describedby={
                                                    errors[nombre]
                                                        ? `${nombre}-error precios-ayuda`
                                                        : 'precios-ayuda'
                                                }
                                            />
                                            <InputError
                                                id={`${nombre}-error`}
                                                role="alert"
                                                message={errors[nombre]}
                                                className="text-destructive"
                                            />
                                        </div>
                                    ),
                                )}
                            </div>
                        </GrupoDeFormulario>

                        <GrupoDeFormulario titulo="Límites">
                            <div className={CLASE_TRES_COLUMNAS}>
                                {LIMITES.map(({ nombre, etiqueta, ayuda }) => (
                                    <div
                                        key={nombre}
                                        className={CLASE_CAMPO_EN_SUBGRID}
                                    >
                                        <Label htmlFor={nombre}>
                                            {etiqueta}
                                        </Label>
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
                                                errors[nombre]
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={
                                                errors[nombre]
                                                    ? `${nombre}-error`
                                                    : `${nombre}-ayuda`
                                            }
                                        />
                                        <p
                                            id={`${nombre}-ayuda`}
                                            className="text-ayuda text-muted-foreground"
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
                            </div>
                        </GrupoDeFormulario>

                        <GrupoDeFormulario titulo="Publicación">
                            <div className="grid gap-3">
                                <input
                                    type="hidden"
                                    name="visible"
                                    value={visible ? '1' : '0'}
                                />
                                <div className="flex items-start gap-3">
                                    <Checkbox
                                        id="visible"
                                        checked={visible}
                                        onCheckedChange={(marcado) => {
                                            const esVisible = marcado === true;
                                            setVisible(esVisible);

                                            if (!esVisible) {
                                                setRecomendado(false);
                                            }
                                        }}
                                        aria-describedby="visible-ayuda"
                                        className="mt-0.5"
                                    />
                                    <div className="grid gap-1">
                                        <Label htmlFor="visible">
                                            Visible al público
                                        </Label>
                                        <p
                                            id="visible-ayuda"
                                            className="text-ayuda text-muted-foreground"
                                        >
                                            Ocultarlo lo quita de la landing y
                                            de «Mi plan», pero no cambia el plan
                                            de las municipalidades que ya lo
                                            usan.
                                        </p>
                                    </div>
                                </div>
                                <InputError
                                    role="alert"
                                    message={errors.visible}
                                    className="text-destructive"
                                />
                            </div>

                            <div className="grid gap-3">
                                <input
                                    type="hidden"
                                    name="recomendado"
                                    value={recomendado ? '1' : '0'}
                                />
                                <div className="flex items-start gap-3">
                                    <Checkbox
                                        id="recomendado"
                                        checked={recomendado}
                                        disabled={!visible}
                                        onCheckedChange={(marcado) =>
                                            setRecomendado(marcado === true)
                                        }
                                        aria-invalid={
                                            errors.recomendado
                                                ? true
                                                : undefined
                                        }
                                        aria-describedby={
                                            errors.recomendado
                                                ? 'recomendado-error recomendado-ayuda'
                                                : 'recomendado-ayuda'
                                        }
                                        className="mt-0.5"
                                    />
                                    <div className="grid gap-1">
                                        <Label htmlFor="recomendado">
                                            Plan recomendado
                                        </Label>
                                        <p
                                            id="recomendado-ayuda"
                                            className="text-ayuda text-muted-foreground"
                                        >
                                            Solo un plan visible puede serlo:
                                            marcarlo quita la marca al que la
                                            tenga.
                                        </p>
                                    </div>
                                </div>
                                <InputError
                                    id="recomendado-error"
                                    role="alert"
                                    message={errors.recomendado}
                                    className="text-destructive"
                                />
                            </div>

                            <div className={CLASE_DOS_COLUMNAS}>
                                <div className="grid gap-2">
                                    <Label htmlFor="orden">
                                        Orden de aparición
                                    </Label>
                                    <Input
                                        id="orden"
                                        name="orden"
                                        type="number"
                                        inputMode="numeric"
                                        min={0}
                                        max={65535}
                                        step={1}
                                        defaultValue={plan?.orden}
                                        aria-invalid={
                                            errors.orden ? true : undefined
                                        }
                                        aria-describedby={
                                            errors.orden
                                                ? 'orden-error'
                                                : 'orden-ayuda'
                                        }
                                    />
                                    <p
                                        id="orden-ayuda"
                                        className="text-ayuda text-muted-foreground"
                                    >
                                        Los planes se muestran de menor a mayor.
                                        Si lo dejas vacío al crear, el plan va
                                        al final.
                                    </p>
                                    <InputError
                                        id="orden-error"
                                        role="alert"
                                        message={errors.orden}
                                        className="text-destructive"
                                    />
                                </div>
                            </div>
                        </GrupoDeFormulario>

                        <PieDeFormulario>
                            <Button variant="outline" asChild>
                                <Link href={index()}>Cancelar</Link>
                            </Button>
                            <Button type="submit" disabled={processing}>
                                {processing && <Spinner />}
                                {etiquetaDelBoton}
                            </Button>
                        </PieDeFormulario>
                    </>
                );
            }}
        </Form>
    );
}
