import { Head } from '@inertiajs/react';
import ContadorDelTope from '@/components/contador-del-tope';
import ExperienciaFormulario from '@/components/experiencia-formulario';
import { show as asistente } from '@/routes/postulacion';
import { store } from '@/routes/postulante/experiencias';
import type { RegresoAlAsistente } from '@/types/postulacion';

type Props = {
    registradas: number;
    tope: number;
    /** Presente si se llegó desde el asistente de una postulación (T450). */
    regreso: RegresoAlAsistente | null;
};

export default function AgregarExperiencia({
    registradas,
    tope,
    regreso,
}: Props) {
    return (
        <>
            <Head title="Agregar experiencia" />

            <div className="flex flex-col gap-6">
                <header className="space-y-1">
                    <h1 className="text-titulo-pagina font-bold">
                        Agregar experiencia
                    </h1>
                    <p className="text-cuerpo text-muted-foreground">
                        Se mostrará en todas tus postulaciones.
                        {regreso && ' Al guardar volverás a tu postulación.'}
                    </p>
                </header>

                <ContadorDelTope
                    registradas={registradas}
                    tope={tope}
                    plural="experiencias"
                />

                <ExperienciaFormulario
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
                    etiquetaDelBoton="Agregar experiencia"
                    deshabilitado={registradas >= tope}
                />
            </div>
        </>
    );
}
