import { Head } from '@inertiajs/react';
import DialogoDeAccion from '@/components/dialogo-de-accion';
import ExperienciaFormulario from '@/components/experiencia-formulario';
import type { DatosDeExperiencia } from '@/components/experiencia-formulario';
import { destroy, update } from '@/routes/postulante/experiencias';

type Props = {
    experiencia: DatosDeExperiencia;
};

export default function EditarExperiencia({ experiencia }: Props) {
    return (
        <>
            <Head title="Editar experiencia" />

            <div className="flex flex-col gap-6">
                <header className="space-y-1">
                    <h1 className="text-titulo-pagina font-bold">
                        Editar experiencia
                    </h1>
                    <p className="text-cuerpo break-words text-muted-foreground">
                        {experiencia.cargo} · {experiencia.entidad}
                    </p>
                </header>

                <ExperienciaFormulario
                    accion={update.form(experiencia.id)}
                    experiencia={experiencia}
                    etiquetaDelBoton="Guardar cambios"
                />

                <section
                    aria-labelledby="eliminar-experiencia"
                    className="grid gap-3 rounded-xl border border-border bg-card p-5 sm:p-8"
                >
                    <h2
                        id="eliminar-experiencia"
                        className="text-titulo-tarjeta font-semibold"
                    >
                        Eliminar esta experiencia
                    </h2>
                    <p className="text-ayuda text-muted-foreground">
                        Dejará de mostrarse en tus postulaciones futuras.
                    </p>
                    <div>
                        <DialogoDeAccion
                            disparador="Eliminar experiencia"
                            titulo="¿Eliminar esta experiencia?"
                            descripcion={`Se quitará «${experiencia.cargo}» de tu perfil. No se puede deshacer.`}
                            accion={destroy.form(experiencia.id)}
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
