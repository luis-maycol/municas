import { Head } from '@inertiajs/react';
import MunicipalidadFormulario from '@/components/municipalidad-formulario';
import type {
    DatosDeMunicipalidad,
    OpcionesDeMunicipalidad,
} from '@/components/municipalidad-formulario';
import { index, update } from '@/routes/admin/municipalidades';

export default function EditarMunicipalidad({
    municipalidad,
    planes,
    periodos,
    tipos,
}: OpcionesDeMunicipalidad & { municipalidad: DatosDeMunicipalidad }) {
    return (
        <>
            <Head title={`Editar ${municipalidad.razon_social}`} />

            <div className="flex flex-col gap-6 p-4 md:p-8">
                <header className="space-y-1">
                    <h1 className="text-[1.75rem] leading-tight font-bold">
                        Editar municipalidad
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        {municipalidad.razon_social}
                    </p>
                </header>

                <MunicipalidadFormulario
                    accion={update.form(municipalidad.slug)}
                    municipalidad={municipalidad}
                    planes={planes}
                    periodos={periodos}
                    tipos={tipos}
                    etiquetaDelBoton="Guardar cambios"
                />
            </div>
        </>
    );
}

EditarMunicipalidad.layout = {
    breadcrumbs: [
        { title: 'Municipalidades', href: index() },
        { title: 'Editar municipalidad', href: index() },
    ],
};
