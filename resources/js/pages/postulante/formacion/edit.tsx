import { Head } from '@inertiajs/react';
import DialogoDeAccion from '@/components/dialogo-de-accion';
import FormacionFormulario from '@/components/formacion-formulario';
import type {
    DatosDeFormacion,
    NivelDeFormacion,
} from '@/components/formacion-formulario';
import { destroy, update } from '@/routes/postulante/formaciones';

type Props = {
    formacion: DatosDeFormacion;
    niveles: NivelDeFormacion[];
};

export default function EditarFormacion({ formacion, niveles }: Props) {
    return (
        <>
            <Head title="Editar formación" />

            <div className="flex flex-col gap-6">
                <header className="space-y-1">
                    <h1 className="text-titulo-pagina font-bold">
                        Editar formación
                    </h1>
                    <p className="text-cuerpo break-words text-muted-foreground">
                        {formacion.carrera} · {formacion.institucion}
                    </p>
                </header>

                <FormacionFormulario
                    accion={update.form(formacion.id)}
                    niveles={niveles}
                    formacion={formacion}
                    etiquetaDelBoton="Guardar cambios"
                />

                <section
                    aria-labelledby="eliminar-formacion"
                    className="grid gap-3 rounded-xl border border-border bg-card p-5 sm:p-8"
                >
                    <h2
                        id="eliminar-formacion"
                        className="text-titulo-tarjeta font-semibold"
                    >
                        Eliminar esta formación
                    </h2>
                    <p className="text-ayuda text-muted-foreground">
                        Dejará de mostrarse en tus postulaciones futuras.
                    </p>
                    <div>
                        <DialogoDeAccion
                            disparador="Eliminar formación"
                            titulo="¿Eliminar esta formación?"
                            descripcion={`Se quitará «${formacion.carrera}» de tu perfil. No se puede deshacer.`}
                            accion={destroy.form(formacion.id)}
                            etiquetaConfirmar="Eliminar"
                            peligro
                            tamanoDisparador="default"
                            claseDisparador="w-full sm:w-auto"
                        />
                    </div>
                </section>
            </div>
        </>
    );
}
