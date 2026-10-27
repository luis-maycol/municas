import { Head, Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { DatosDePlan } from '@/components/plan-formulario';
import { Button } from '@/components/ui/button';
import { create, edit, index } from '@/routes/admin/planes';

type PlanConUso = DatosDePlan & { municipalidades: number };

const formatoNumero = new Intl.NumberFormat('es-PE');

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
                            Límites de convocatorias, usuarios y almacenamiento
                            que se asignan a cada municipalidad.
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
                                    <p className="font-semibold break-words">
                                        {plan.nombre}
                                    </p>
                                    <dl className="mt-3 grid grid-cols-[1fr_auto] gap-x-4 gap-y-1.5 text-sm">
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
                                    <Button
                                        variant="outline"
                                        className="mt-4 w-full"
                                        asChild
                                    >
                                        <Link href={edit(plan.id)}>
                                            Editar
                                            <span className="sr-only">
                                                {' '}
                                                el plan {plan.nombre}
                                            </span>
                                        </Link>
                                    </Button>
                                </li>
                            ))}
                        </ul>

                        <div className="hidden overflow-x-auto rounded-xl border border-border bg-card lg:block">
                            <table className="w-full border-collapse text-sm">
                                <caption className="sr-only">
                                    Planes y sus límites
                                </caption>
                                <thead>
                                    <tr className="border-b border-border bg-muted text-left text-xs font-semibold text-muted-foreground">
                                        <th scope="col" className="px-4 py-3">
                                            Plan
                                        </th>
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
                                                className="px-4 py-3.5 text-left font-semibold whitespace-nowrap"
                                            >
                                                {' '}
                                                {plan.nombre}
                                            </th>
                                            <td className="px-4 py-3.5 text-right">
                                                {formatoNumero.format(
                                                    plan.max_convocatorias_activas,
                                                )}
                                            </td>
                                            <td className="px-4 py-3.5 text-right">
                                                {formatoNumero.format(
                                                    plan.max_usuarios,
                                                )}
                                            </td>
                                            <td className="px-4 py-3.5 text-right">
                                                {formatoNumero.format(
                                                    plan.max_almacenamiento_mb,
                                                )}
                                            </td>
                                            <td className="px-4 py-3.5 text-right">
                                                {formatoNumero.format(
                                                    plan.municipalidades,
                                                )}
                                            </td>
                                            <td className="px-4 py-3.5 text-right">
                                                <Button
                                                    variant="outline"
                                                    size="sm"
                                                    asChild
                                                >
                                                    <Link href={edit(plan.id)}>
                                                        Editar
                                                        <span className="sr-only">
                                                            {' '}
                                                            el plan{' '}
                                                            {plan.nombre}
                                                        </span>
                                                    </Link>
                                                </Button>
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
