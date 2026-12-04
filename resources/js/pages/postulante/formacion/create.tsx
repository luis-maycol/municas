import { Head } from '@inertiajs/react';
import FormacionFormulario from '@/components/formacion-formulario';
import type { NivelDeFormacion } from '@/components/formacion-formulario';
import ContadorDelTope from '@/components/contador-del-tope';
import { show as asistente } from '@/routes/postulacion';
import { store } from '@/routes/postulante/formaciones';
import type { RegresoAlAsistente } from '@/types/postulacion';

type Props = {
    niveles: NivelDeFormacion[];
    registradas: number;
    tope: number;
    /** Presente si se llegó desde el asistente de una postulación (T450). */
    regreso: RegresoAlAsistente | null;
};

export default function AgregarFormacion({
    niveles,
    registradas,
    tope,
    regreso,
}: Props) {
    return (
        <>
            <Head title="Agregar formación" />

            <div className="flex flex-col gap-6">
                <header className="space-y-1">
                    <h1 className="text-titulo-pagina font-bold">
                        Agregar formación
                    </h1>
                    <p className="text-cuerpo text-muted-foreground">
                        Se mostrará en todas tus postulaciones.
                        {regreso && ' Al guardar volverás a tu postulación.'}
                    </p>
                </header>

                <ContadorDelTope
                    registradas={registradas}
                    tope={tope}
                    plural="formaciones"
                />

                <FormacionFormulario
                    accion={store.form(
                        regreso
                            ? { query: { regreso: regreso.convocatoria } }
                            : undefined,
                    )}
                    volverA={
                        regreso
                            ? asistente(
                                  [regreso.municipalidad, regreso.convocatoria],
                                  { query: { paso: 'expediente' } },
                              )
                            : undefined
                    }
                    niveles={niveles}
                    etiquetaDelBoton="Agregar formación"
                    deshabilitado={registradas >= tope}
                />
            </div>
        </>
    );
}
