import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import DialogoDeAccion from '@/components/dialogo-de-accion';
import type { DatosDePlan } from '@/components/plan-formulario';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatearSoles } from '@/lib/moneda';
import { create, destroy, edit, index } from '@/routes/admin/planes';

type PlanConUso = DatosDePlan & { municipalidades: number };

const formatoNumero = new Intl.NumberFormat('es-PE');

const PRECIOS = [
    { columna: 'precio_mensual_centimos', etiqueta: 'Mensual' },
    { columna: 'precio_trimestral_centimos', etiqueta: 'Trimestral' },
    { columna: 'precio_anual_centimos', etiqueta: 'Anual' },
] as const;

function Insignias({ plan }: { plan: PlanConUso }) {
    if (plan.visible && !plan.recomendado) {
        return null;
    }

    return (
        <span className="flex flex-wrap gap-1.5">
            {!plan.visible && (
                <Badge variant="outline" className="h-6 rounded-full px-2.5">
                    Oculto
                </Badge>
            )}
            {plan.recomendado && (
                <Badge variant="secondary" className="h-6 rounded-full px-2.5">
                    Recomendado
                </Badge>
            )}
        </span>
    );
}

function EliminarPlan({ plan }: { plan: PlanConUso }) {
    const enUso = plan.municipalidades > 0;

    return (
        <>
            {enUso && (
                <span id={`plan-${plan.id}-en-uso`} className="sr-only">
                    El plan {plan.nombre} está en uso; solo puede ocultarse.
                </span>
            )}
            <DialogoDeAccion
                disparador={
                    <>
                        Eliminar
                        <span className="sr-only"> el plan {plan.nombre}</span>
                    </>
                }
                titulo={`Eliminar el plan «${plan.nombre}»`}
                descripcion="El plan se elimina de forma definitiva. Esta acción no se puede deshacer."
                accion={destroy.form(plan.id)}
                etiquetaConfirmar="Eliminar plan"
                peligro
                motivoDeshabilitado={
                    enUso ? `plan-${plan.id}-en-uso` : undefined
                }
            />
        </>
    );
}

export default function ListaDePlanes({ planes }: { planes: PlanConUso[] }) {
    return (
        <>
            <Head title="Planes" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="flex flex-wrap items-end justify-between gap-4">
                    <div className="space-y-1">
                        <h1 className="text-[1.75rem] leading-tight font-bold">
                            Planes
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Precios, límites y visibilidad de los planes. Los
                            montos están en soles y cada precio incluye IGV.
                        </p>
                    </div>
                    <Button asChild>
                        <Link href={create()}>
                            <Plus aria-hidden="true" />
                            Crear plan
                        </Link>
                    </Button>
                </header>

                {planes.length === 0 ? (
                    <div className="rounded-xl border border-border bg-card p-8">
                        <p className="mb-4 text-sm text-muted-foreground">
                            Aún no hay planes. Hace falta crear uno para poder
                            registrar municipalidades.
                        </p>
                        <Button asChild>
                            <Link href={create()}>Crear plan</Link>
                        </Button>
                    </div>
                ) : (
                    <>
                        <ul className="flex flex-col gap-3 lg:hidden">
                            {planes.map((plan) => (
                                <li
                                    key={plan.id}
                                    className="rounded-xl border border-border bg-card p-4"
                                >
                                    <div className="flex flex-wrap items-center gap-2">
                                        <p className="font-semibold break-words">
                                            {plan.nombre}
                                        </p>
                                        <Insignias plan={plan} />
                                    </div>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {plan.descripcion}
                                    </p>
                                    <dl className="mt-3 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1.5 text-sm">
                                        {PRECIOS.map(
                                            ({ columna, etiqueta }) => (
                                                <div
                                                    key={columna}
                                                    className="contents"
                                                >
                                                    <dt className="text-muted-foreground">
                                                        {etiqueta}
                                                    </dt>
                                                    <dd className="text-right">
                                                        {formatearSoles(
                                                            plan[columna],
                                                        )}{' '}
                                                        <span className="text-xs text-muted-foreground">
                                                            incluye IGV
                                                        </span>
                                                    </dd>
                                                </div>
                                            ),
                                        )}
                                        <dt className="text-muted-foreground">
                                            Convocatorias activas
                                        </dt>
                                        <dd className="text-right">
                                            {formatoNumero.format(
                                                plan.max_convocatorias_activas,
                                            )}
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            Usuarios
                                        </dt>
                                        <dd className="text-right">
                                            {formatoNumero.format(
                                                plan.max_usuarios,
                                            )}
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            Almacenamiento (MB)
                                        </dt>
                                        <dd className="text-right">
                                            {formatoNumero.format(
                                                plan.max_almacenamiento_mb,
                                            )}
                                        </dd>
                                        <dt className="text-muted-foreground">
                                            Municipalidades
                                        </dt>
                                        <dd className="text-right">
                                            {formatoNumero.format(
                                                plan.municipalidades,
                                            )}
                                        </dd>
                                    </dl>
                                    <div className="mt-4 grid grid-cols-2 gap-2">
                                        <Button variant="outline" asChild>
                                            <Link href={edit(plan.id)}>
                                                Editar
                                                <span className="sr-only">
                                                    {' '}
                                                    el plan {plan.nombre}
                                                </span>
                                            </Link>
                                        </Button>
                                        <EliminarPlan plan={plan} />
                                    </div>
                                </li>
                            ))}
                        </ul>

                        <div className="hidden overflow-x-auto rounded-xl border border-border bg-card lg:block">
                            <table className="w-full border-collapse text-sm">
                                <caption className="sr-only">
                                    Planes con sus precios en soles (cada precio
                                    incluye IGV), límites y uso
                                </caption>
                                <thead>
                                    <tr className="border-b border-border bg-muted text-left text-xs font-semibold text-muted-foreground">
                                        <th scope="col" className="px-4 py-3">
                                            Plan
                                        </th>
                                        {PRECIOS.map(
                                            ({ columna, etiqueta }) => (
                                                <th
                                                    key={columna}
                                                    scope="col"
                                                    className="px-4 py-3 text-right whitespace-nowrap"
                                                >
                                                    {etiqueta}
                                                    <span className="block font-normal">
                                                        incluye IGV
                                                    </span>
                                                </th>
                                            ),
                                        )}
                                        <th
                                            scope="col"
                                            className="px-4 py-3 text-right whitespace-nowrap"
                                        >
                                            Convocatorias activas
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 text-right"
                                        >
                                            Usuarios
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 text-right whitespace-nowrap"
                                        >
                                            Almacenamiento (MB)
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-4 py-3 text-right"
                                        >
                                            Municipalidades
                                        </th>
                                        <th scope="col" className="px-4 py-3">
                                            <span className="sr-only">
                                                Acciones
                                            </span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {planes.map((plan) => (
                                        <tr
                                            key={plan.id}
                                            className="border-b border-border last:border-b-0"
                                        >
                                            <th
                                                scope="row"
                                                className="max-w-64 px-4 py-3.5 text-left align-top"
                                            >
                                                <span className="flex flex-wrap items-center gap-2 font-semibold">
                                                    {plan.nombre}
                                                    <Insignias plan={plan} />
                                                </span>
                                                <span className="mt-1 block font-normal text-muted-foreground">
                                                    {plan.descripcion}
                                                </span>
                                            </th>
                                            {PRECIOS.map(({ columna }) => (
                                                <td
                                                    key={columna}
                                                    className="px-4 py-3.5 text-right align-top whitespace-nowrap"
                                                >
                                                    {formatearSoles(
                                                        plan[columna],
                                                    )}
                                                </td>
                                            ))}
                                            <td className="px-4 py-3.5 text-right align-top">
                                                {formatoNumero.format(
                                                    plan.max_convocatorias_activas,
                                                )}
                                            </td>
                                            <td className="px-4 py-3.5 text-right align-top">
                                                {formatoNumero.format(
                                                    plan.max_usuarios,
                                                )}
                                            </td>
                                            <td className="px-4 py-3.5 text-right align-top">
                                                {formatoNumero.format(
                                                    plan.max_almacenamiento_mb,
                                                )}
                                            </td>
                                            <td className="px-4 py-3.5 text-right align-top">
                                                {formatoNumero.format(
                                                    plan.municipalidades,
                                                )}
                                            </td>
                                            <td className="px-4 py-3.5 text-right align-top">
                                                <div className="flex justify-end gap-2">
                                                    <Button
                                                        variant="outline"
                                                        size="sm"
                                                        asChild
                                                    >
                                                        <Link
                                                            href={edit(plan.id)}
                                                        >
                                                            Editar
                                                            <span className="sr-only">
                                                                {' '}
                                                                el plan{' '}
                                                                {plan.nombre}
                                                            </span>
                                                        </Link>
                                                    </Button>
                                                    <EliminarPlan plan={plan} />
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

ListaDePlanes.layout = {
    breadcrumbs: [{ title: 'Planes', href: index() }],
};
