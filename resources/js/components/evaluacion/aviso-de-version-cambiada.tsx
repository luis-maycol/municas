import { usePage } from '@inertiajs/react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

/**
 * Aviso persistente de FR-039: otro miembro guardó antes y el servidor rechazó este guardado. La
 * página ya se recargó con lo último guardado y el formulario se rearma, así que el error no puede
 * vivir en el formulario: se lee de las props de la página, que duran hasta la siguiente visita.
 */
export default function AvisoDeVersionCambiada({ titulo }: { titulo: string }) {
    const errores: Record<string, string | undefined> = usePage().props.errors;
    const mensaje = errores.version;

    if (!mensaje) {
        return null;
    }

    return (
        <Alert variant="warning" role="alert">
            <AlertTitle>{titulo}</AlertTitle>
            <AlertDescription>{mensaje}</AlertDescription>
        </Alert>
    );
}
