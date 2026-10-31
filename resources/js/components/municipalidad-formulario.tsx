import { Form, Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import InputError from '@/components/input-error';
import LogoMunicipalidad from '@/components/logo-municipalidad';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { formatearSoles } from '@/lib/moneda';
import { index } from '@/routes/admin/municipalidades';
import type { RouteFormDefinition } from '@/wayfinder';

export type DatosDeMunicipalidad = {
    id: number;
    razon_social: string;
    ruc: string;
    ubigeo: string;
    tipo: string;
    tipo_etiqueta: string;
    slug: string;
    estado: string;
    estado_etiqueta: string;
    logo_url: string | null;
    plan_id: number;
    plan: string | null;
    plan_visible: boolean | null;
    periodo: Periodo;
    periodo_etiqueta: string;
    precio_pactado_centimos: number;
};

export type Periodo = 'mensual' | 'trimestral' | 'anual';

export type PlanParaAsignar = {
    id: number;
    nombre: string;
    visible: boolean;
    precios: Record<Periodo, number>;
};

export type OpcionesDeMunicipalidad = {
    planes: PlanParaAsignar[];
    periodos: { valor: Periodo; etiqueta: string }[];
    tipos: { valor: string; etiqueta: string }[];
};

type Props = OpcionesDeMunicipalidad & {
    accion: RouteFormDefinition<'post'>;
    etiquetaDelBoton: string;
    municipalidad?: DatosDeMunicipalidad;
    /** Alta: identificador corto, logo y datos del primer RRHH. */
    esAlta?: boolean;
};

export const CLASE_SELECT =
    'flex h-11 w-full rounded-lg border border-input bg-background px-3 text-base outline-none focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 aria-invalid:border-destructive md:text-sm';

export const CLASE_AREA_DE_TEXTO =
    'flex min-h-28 w-full rounded-lg border border-input bg-background px-3 py-2.5 text-base outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 aria-invalid:border-destructive md:text-sm';

type CampoProps = {
    id: string;
    etiqueta: string;
    ayuda?: string;
    error?: string;
    children: (describedBy: string | undefined) => ReactNode;
};

export function Campo({ id, etiqueta, ayuda, error, children }: CampoProps) {
    const describedBy = error
        ? `${id}-error`
        : ayuda
          ? `${id}-ayuda`
          : undefined;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{etiqueta}</Label>
            {children(describedBy)}
            {ayuda && (
                <p id={`${id}-ayuda`} className="text-sm text-muted-foreground">
                    {ayuda}
                </p>
            )}
            <InputError
                id={`${id}-error`}
                role="alert"
                message={error}
                className="text-destructive"
            />
        </div>
    );
}

export default function MunicipalidadFormulario({
    accion,
    etiquetaDelBoton,
    municipalidad,
    planes,
    periodos,
    tipos,
    esAlta = false,
}: Props) {
    const [planId, setPlanId] = useState(
        municipalidad ? String(municipalidad.plan_id) : '',
    );
    const [periodo, setPeriodo] = useState<string>(
        municipalidad?.periodo ?? '',
    );
    const planElegido = planes.find((plan) => String(plan.id) === planId);
    const precioPactadoActual =
        municipalidad !== undefined &&
        String(municipalidad.plan_id) === planId &&
        municipalidad.periodo === periodo
            ? municipalidad.precio_pactado_centimos
            : null;
    const precioAPactar =
        planElegido && periodo in planElegido.precios
            ? planElegido.precios[periodo as Periodo]
            : null;

    return (
        <Form
            {...accion}
            options={{ preserveScroll: true }}
            className="grid max-w-2xl gap-6 rounded-xl border border-border bg-card p-6 md:p-8"
        >
            {({ processing, errors: erroresDelServidor }) => {
                const errors: Record<string, string | undefined> =
                    erroresDelServidor;
                const invalido = (nombre: string) =>
                    errors[nombre] ? true : undefined;

                return (
                    <>
                        <fieldset className="grid gap-6">
                            <legend className="mb-2 text-base font-semibold">
                                Datos de la entidad
                            </legend>

                            <Campo
                                id="razon_social"
                                etiqueta="Razón social"
                                error={errors.razon_social}
                            >
                                {(describedBy) => (
                                    <Input
                                        id="razon_social"
                                        name="razon_social"
                                        defaultValue={
                                            municipalidad?.razon_social
                                        }
                                        maxLength={200}
                                        required
                                        aria-invalid={invalido('razon_social')}
                                        aria-describedby={describedBy}
                                    />
                                )}
                            </Campo>

                            <div className="grid gap-6 sm:grid-cols-2">
                                <Campo
                                    id="ruc"
                                    etiqueta="RUC"
                                    ayuda="11 dígitos; empieza con 20."
                                    error={errors.ruc}
                                >
                                    {(describedBy) => (
                                        <Input
                                            id="ruc"
                                            name="ruc"
                                            inputMode="numeric"
                                            maxLength={11}
                                            defaultValue={municipalidad?.ruc}
                                            className="font-mono"
                                            required
                                            aria-invalid={invalido('ruc')}
                                            aria-describedby={describedBy}
                                        />
                                    )}
                                </Campo>
                                <Campo
                                    id="ubigeo"
                                    etiqueta="Ubigeo"
                                    ayuda="6 dígitos."
                                    error={errors.ubigeo}
                                >
                                    {(describedBy) => (
                                        <Input
                                            id="ubigeo"
                                            name="ubigeo"
                                            inputMode="numeric"
                                            maxLength={6}
                                            defaultValue={municipalidad?.ubigeo}
                                            className="font-mono"
                                            required
                                            aria-invalid={invalido('ubigeo')}
                                            aria-describedby={describedBy}
                                        />
                                    )}
                                </Campo>
                            </div>

                            <div className="grid gap-6 sm:grid-cols-2">
                                <Campo
                                    id="tipo"
                                    etiqueta="Tipo de municipalidad"
                                    error={errors.tipo}
                                >
                                    {(describedBy) => (
                                        <select
                                            id="tipo"
                                            name="tipo"
                                            defaultValue={
                                                municipalidad?.tipo ?? ''
                                            }
                                            required
                                            className={CLASE_SELECT}
                                            aria-invalid={invalido('tipo')}
                                            aria-describedby={describedBy}
                                        >
                                            <option value="" disabled>
                                                Seleccionar un tipo
                                            </option>
                                            {tipos.map((tipo) => (
                                                <option
                                                    key={tipo.valor}
                                                    value={tipo.valor}
                                                >
                                                    {tipo.etiqueta}
                                                </option>
                                            ))}
                                        </select>
                                    )}
                                </Campo>
                            </div>

                            {esAlta ? (
                                <Campo
                                    id="slug"
                                    etiqueta="Identificador corto"
                                    ayuda="De 3 a 40 caracteres: minúsculas, números y guiones. Forma la dirección de la municipalidad y solo se corrige mientras no tenga convocatorias publicadas."
                                    error={errors.slug}
                                >
                                    {(describedBy) => (
                                        <Input
                                            id="slug"
                                            name="slug"
                                            minLength={3}
                                            maxLength={40}
                                            className="font-mono"
                                            required
                                            aria-invalid={invalido('slug')}
                                            aria-describedby={describedBy}
                                        />
                                    )}
                                </Campo>
                            ) : (
                                <div className="grid gap-2">
                                    <Label htmlFor="slug">
                                        Identificador corto
                                    </Label>
                                    <Input
                                        id="slug"
                                        value={municipalidad?.slug ?? ''}
                                        readOnly
                                        aria-describedby="slug-ayuda"
                                        className="bg-muted font-mono text-muted-foreground"
                                    />
                                    <p
                                        id="slug-ayuda"
                                        className="text-sm text-muted-foreground"
                                    >
                                        No se edita aquí. Se corrige desde el
                                        detalle de la municipalidad.
                                    </p>
                                </div>
                            )}

                            {esAlta && (
                                <Campo
                                    id="logo"
                                    etiqueta="Logo (opcional)"
                                    ayuda="PNG, JPG o WebP de hasta 1 MB y 2000 × 2000 px. No se admite SVG."
                                    error={errors.logo}
                                >
                                    {(describedBy) => (
                                        <Input
                                            id="logo"
                                            name="logo"
                                            type="file"
                                            accept="image/png,image/jpeg,image/webp"
                                            aria-invalid={invalido('logo')}
                                            aria-describedby={describedBy}
                                        />
                                    )}
                                </Campo>
                            )}

                            {!esAlta && municipalidad && (
                                <div className="flex items-center gap-3 text-sm text-muted-foreground">
                                    <LogoMunicipalidad
                                        razonSocial={municipalidad.razon_social}
                                        src={municipalidad.logo_url}
                                    />
                                    <span>
                                        El logo actual no se cambia desde esta
                                        pantalla.
                                    </span>
                                </div>
                            )}
                        </fieldset>

                        <fieldset className="grid gap-6 border-t border-border pt-6">
                            <legend className="mb-2 text-base font-semibold">
                                Plan contratado
                            </legend>

                            <div className="grid gap-6 sm:grid-cols-2">
                                <Campo
                                    id="plan_id"
                                    etiqueta="Plan"
                                    ayuda="Los planes ocultos al público también pueden asignarse."
                                    error={errors.plan_id}
                                >
                                    {(describedBy) => (
                                        <select
                                            id="plan_id"
                                            name="plan_id"
                                            value={planId}
                                            onChange={(evento) =>
                                                setPlanId(evento.target.value)
                                            }
                                            required
                                            className={CLASE_SELECT}
                                            aria-invalid={invalido('plan_id')}
                                            aria-describedby={describedBy}
                                        >
                                            <option value="" disabled>
                                                Seleccionar un plan
                                            </option>
                                            {planes.map((plan) => (
                                                <option
                                                    key={plan.id}
                                                    value={plan.id}
                                                >
                                                    {plan.visible
                                                        ? plan.nombre
                                                        : `${plan.nombre} (oculto)`}
                                                </option>
                                            ))}
                                        </select>
                                    )}
                                </Campo>
                                <Campo
                                    id="periodo"
                                    etiqueta="Periodo de pago"
                                    error={errors.periodo}
                                >
                                    {(describedBy) => (
                                        <select
                                            id="periodo"
                                            name="periodo"
                                            value={periodo}
                                            onChange={(evento) =>
                                                setPeriodo(evento.target.value)
                                            }
                                            required
                                            className={CLASE_SELECT}
                                            aria-invalid={invalido('periodo')}
                                            aria-describedby={describedBy}
                                        >
                                            <option value="" disabled>
                                                Seleccionar un periodo
                                            </option>
                                            {periodos.map((opcion) => (
                                                <option
                                                    key={opcion.valor}
                                                    value={opcion.valor}
                                                >
                                                    {opcion.etiqueta}
                                                </option>
                                            ))}
                                        </select>
                                    )}
                                </Campo>
                            </div>

                            <p
                                role="status"
                                className="rounded-lg bg-muted px-4 py-3 text-sm"
                            >
                                {precioPactadoActual !== null ? (
                                    <>
                                        Precio pactado actual:{' '}
                                        <strong className="font-semibold">
                                            {formatearSoles(
                                                precioPactadoActual,
                                            )}
                                        </strong>{' '}
                                        · incluye IGV. Se conserva mientras no
                                        cambien el plan ni el periodo.
                                    </>
                                ) : precioAPactar !== null ? (
                                    <>
                                        Precio que se pactará:{' '}
                                        <strong className="font-semibold">
                                            {formatearSoles(precioAPactar)}
                                        </strong>{' '}
                                        · incluye IGV. Es el precio vigente del
                                        plan para ese periodo.
                                    </>
                                ) : (
                                    'Elegir el plan y el periodo para ver el precio que se pactará.'
                                )}
                            </p>
                        </fieldset>

                        {esAlta && (
                            <fieldset className="grid gap-6 border-t border-border pt-6">
                                <legend className="mb-2 text-base font-semibold">
                                    Primer administrador de Recursos Humanos
                                </legend>
                                <p className="text-sm text-muted-foreground">
                                    La persona recibe una invitación por correo
                                    para activar su cuenta.
                                </p>
                                <Campo
                                    id="admin_nombre"
                                    etiqueta="Nombre completo"
                                    error={errors.admin_nombre}
                                >
                                    {(describedBy) => (
                                        <Input
                                            id="admin_nombre"
                                            name="admin_nombre"
                                            maxLength={150}
                                            autoComplete="off"
                                            required
                                            aria-invalid={invalido(
                                                'admin_nombre',
                                            )}
                                            aria-describedby={describedBy}
                                        />
                                    )}
                                </Campo>
                                <Campo
                                    id="admin_email"
                                    etiqueta="Correo electrónico"
                                    error={errors.admin_email}
                                >
                                    {(describedBy) => (
                                        <Input
                                            id="admin_email"
                                            name="admin_email"
                                            type="email"
                                            maxLength={255}
                                            autoComplete="off"
                                            required
                                            aria-invalid={invalido(
                                                'admin_email',
                                            )}
                                            aria-describedby={describedBy}
                                        />
                                    )}
                                </Campo>
                            </fieldset>
                        )}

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
