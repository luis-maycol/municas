import DialogoDeAccion from '@/components/dialogo-de-accion';
import type { RouteFormDefinition } from '@/wayfinder';

type Props = {
    plan: { id: number; nombre: string; municipalidades: number };
    accion: RouteFormDefinition<'post'>;
};

const formatoNumero = new Intl.NumberFormat('es-PE');

/**
 * Eliminar un plan (FR-004). Si alguna municipalidad lo usa, el botón queda deshabilitado y el
 * motivo se muestra como texto visible, enlazado con `aria-describedby` para los lectores de
 * pantalla.
 */
export default function EliminarPlan({ plan, accion }: Props) {
    const enUso = plan.municipalidades > 0;
    const idDelMotivo = `plan-${plan.id}-en-uso`;

    return (
        <div className="grid content-start gap-1.5">
            <DialogoDeAccion
                disparador={
                    <>
                        Eliminar
                        <span className="sr-only"> el plan {plan.nombre}</span>
                    </>
                }
                titulo={`Eliminar el plan «${plan.nombre}»`}
                descripcion="El plan se elimina de forma definitiva. Esta acción no se puede deshacer."
                accion={accion}
                etiquetaConfirmar="Eliminar plan"
                peligro
                motivoDeshabilitado={enUso ? idDelMotivo : undefined}
            />
            {enUso && (
                <p
                    id={idDelMotivo}
                    className="max-w-48 text-ayuda text-muted-foreground"
                >
                    En uso por {formatoNumero.format(plan.municipalidades)}{' '}
                    {plan.municipalidades === 1
                        ? 'municipalidad'
                        : 'municipalidades'}
                    : solo puede ocultarse.
                </p>
            )}
        </div>
    );
}
