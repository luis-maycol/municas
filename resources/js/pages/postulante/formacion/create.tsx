import { Head } from '@inertiajs/react';
import FormacionFormulario from '@/components/formacion-formulario';
import type { NivelDeFormacion } from '@/components/formacion-formulario';
import ContadorDelTope from '@/components/contador-del-tope';
import { store } from '@/routes/postulante/formaciones';

type Props = {
    niveles: NivelDeFormacion[];
    registradas: number;
    tope: number;
};

export default function AgregarFormacion({
    niveles,
    registradas,
    tope,
}: Props) {
    return (
        <>
            <Head title="Agregar formación" />

            <div className="flex flex-col gap-6">
                <header className="space-y-1">
                    <h1 className="text-[1.625rem] leading-tight font-bold">
                        Agregar formación
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Se mostrará en todas tus postulaciones.
                    </p>
                </header>

                <ContadorDelTope
                    registradas={registradas}
                    tope={tope}
                    plural="formaciones"
                />

                <FormacionFormulario
                    accion={store.form()}
                    niveles={niveles}
                    etiquetaDelBoton="Agregar formación"
                    deshabilitado={registradas >= tope}
                />
            </div>
        </>
    );
}
