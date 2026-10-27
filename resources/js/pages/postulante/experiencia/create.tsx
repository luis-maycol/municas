import { Head } from '@inertiajs/react';
import ContadorDelTope from '@/components/contador-del-tope';
import ExperienciaFormulario from '@/components/experiencia-formulario';
import { store } from '@/routes/postulante/experiencias';

type Props = {
    registradas: number;
    tope: number;
};

export default function AgregarExperiencia({ registradas, tope }: Props) {
    return (
        <>
            <Head title="Agregar experiencia" />

            <div className="flex flex-col gap-6">
                <header className="space-y-1">
                    <h1 className="text-[1.625rem] leading-tight font-bold">
                        Agregar experiencia
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Se mostrará en todas tus postulaciones.
                    </p>
                </header>

                <ContadorDelTope
                    registradas={registradas}
                    tope={tope}
                    plural="experiencias"
                />

                <ExperienciaFormulario
                    accion={store.form()}
                    etiquetaDelBoton="Agregar experiencia"
                    deshabilitado={registradas >= tope}
                />
            </div>
        </>
    );
}
