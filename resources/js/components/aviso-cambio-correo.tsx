import { Alert, AlertDescription } from '@/components/ui/alert';

/**
 * Cambio de correo por confirmar: el correo actual sigue vigente (FR-010b).
 */
export default function AvisoCambioCorreo({
    id,
    emailPendiente,
}: {
    id: string;
    emailPendiente: string;
}) {
    return (
        <Alert variant="warning" id={id}>
            <AlertDescription>
                {/* Un solo párrafo: la rejilla de AlertDescription pondría cada nodo en su fila. */}
                <p className="break-words">
                    Pediste cambiar tu correo a{' '}
                    <strong>{emailPendiente}</strong>. Abre el enlace que te
                    enviamos a ese correo para confirmarlo. Hasta entonces
                    seguirás usando el actual.
                </p>
            </AlertDescription>
        </Alert>
    );
}
