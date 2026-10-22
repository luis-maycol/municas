import { Head } from '@inertiajs/react';
import PlanFormulario from '@/components/plan-formulario';
import { create, index, store } from '@/routes/admin/planes';

export default function CrearPlan() {
    return (
        <>
            <Head title="Crear plan" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-[1.75rem] leading-tight font-bold">
                        Crear plan
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Define los límites que tendrá cada municipalidad con
                        este plan.
                    </p>
                </header>

                <PlanFormulario
                    accion={store.form()}
                    etiquetaDelBoton="Crear plan"
                />
            </div>
        </>
    );
}

CrearPlan.layout = {
    breadcrumbs: [
        { title: 'Planes', href: index() },
        { title: 'Crear plan', href: create() },
    ],
};
