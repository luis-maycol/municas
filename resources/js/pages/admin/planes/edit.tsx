import { Head } from '@inertiajs/react';
import PlanFormulario from '@/components/plan-formulario';
import type { DatosDePlan } from '@/components/plan-formulario';
import { index, update } from '@/routes/admin/planes';

export default function EditarPlan({ plan }: { plan: DatosDePlan }) {
    return (
        <>
            <Head title={`Editar plan ${plan.nombre}`} />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-[1.75rem] leading-tight font-bold">
                        Editar plan
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Los límites aplican a todas las municipalidades que usan
                        el plan «{plan.nombre}». Cambiar un precio no modifica
                        el precio pactado de las municipalidades existentes.
                    </p>
                </header>

                <PlanFormulario
                    key={plan.version}
                    accion={update.form(plan.id)}
                    plan={plan}
                    etiquetaDelBoton="Guardar cambios"
                />
            </div>
        </>
    );
}

EditarPlan.layout = {
    breadcrumbs: [
        { title: 'Planes', href: index() },
        { title: 'Editar plan', href: index() },
    ],
};
