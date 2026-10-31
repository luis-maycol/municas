import { Head } from '@inertiajs/react';
import MunicipalidadFormulario from '@/components/municipalidad-formulario';
import type { OpcionesDeMunicipalidad } from '@/components/municipalidad-formulario';
import { create, index, store } from '@/routes/admin/municipalidades';

export default function RegistrarMunicipalidad({
    planes,
    periodos,
    tipos,
}: OpcionesDeMunicipalidad) {
    return (
        <>
            <Head title="Registrar municipalidad" />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-[1.75rem] leading-tight font-bold">
                        Registrar municipalidad
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Alta de la entidad, con su plan, el periodo de pago y la
                        invitación a su primer administrador de Recursos
                        Humanos.
                    </p>
                </header>

                {planes.length === 0 && (
                    <p
                        role="status"
                        className="max-w-[880px] rounded-xl border border-border bg-card p-4 text-sm text-muted-foreground"
                    >
                        Aún no hay planes. Hace falta crear uno en la sección
                        Planes para poder registrar municipalidades.
                    </p>
                )}

                <MunicipalidadFormulario
                    accion={store.form()}
                    planes={planes}
                    periodos={periodos}
                    tipos={tipos}
                    esAlta
                    etiquetaDelBoton="Registrar municipalidad"
                />
            </div>
        </>
    );
}

RegistrarMunicipalidad.layout = {
    breadcrumbs: [
        { title: 'Municipalidades', href: index() },
        { title: 'Registrar municipalidad', href: create() },
    ],
};
