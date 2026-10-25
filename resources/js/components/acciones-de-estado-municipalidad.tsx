import DialogoDeAccion from '@/components/dialogo-de-accion';
import { cn } from '@/lib/utils';
import { baja, reactivar, suspender } from '@/routes/admin/municipalidades';

type Props = {
    slug: string;
    razonSocial: string;
    estado: string;
    className?: string;
    claseDisparador?: string;
};

/**
 * Suspender, reactivar y dar de baja una municipalidad, cada acción con su diálogo de
 * confirmación (FR-003). Solo ofrece las transiciones válidas: una municipalidad de baja no
 * tiene ninguna, porque la baja es definitiva.
 */
export default function AccionesDeEstadoMunicipalidad({
    slug,
    razonSocial,
    estado,
    className,
    claseDisparador,
}: Props) {
    if (estado === 'de_baja') {
        return null;
    }

    const nombreOculto = <span className="sr-only"> {razonSocial}</span>;

    return (
        <div className={cn('flex flex-wrap gap-2', className)}>
            {estado === 'activa' && (
                <DialogoDeAccion
                    disparador={<>Suspender{nombreOculto}</>}
                    titulo={`¿Suspender ${razonSocial}?`}
                    descripcion="Su personal solo podrá consultar: no podrá crear, modificar ni invitar hasta que la reactives. Sus convocatorias publicadas no recibirán postulaciones nuevas. No se borra ningún dato ni cambia ninguna fecha."
                    accion={suspender.form(slug)}
                    etiquetaConfirmar="Suspender municipalidad"
                    claseDisparador={claseDisparador}
                />
            )}
            {estado === 'suspendida' && (
                <DialogoDeAccion
                    disparador={<>Reactivar{nombreOculto}</>}
                    titulo={`¿Reactivar ${razonSocial}?`}
                    descripcion="Su personal recuperará el acceso completo con los mismos datos. Las fechas de los cronogramas no cambian: si un cierre ya pasó, Recursos Humanos deberá registrar una prórroga."
                    accion={reactivar.form(slug)}
                    etiquetaConfirmar="Reactivar municipalidad"
                    claseDisparador={claseDisparador}
                />
            )}
            <DialogoDeAccion
                disparador={<>Dar de baja{nombreOculto}</>}
                titulo={`¿Dar de baja ${razonSocial}?`}
                descripcion="La baja es definitiva: la municipalidad no podrá volver a activarse y su personal ya no podrá ingresar. Su historial se conserva y sus convocatorias publicadas seguirán visibles con un aviso."
                accion={baja.form(slug)}
                etiquetaConfirmar="Dar de baja"
                peligro
                claseDisparador={claseDisparador}
            />
        </div>
    );
}
