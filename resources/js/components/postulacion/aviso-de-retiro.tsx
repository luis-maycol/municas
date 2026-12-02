import { TriangleAlert } from 'lucide-react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import type { EstadoPostulacion } from '@/types/postulacion';

/**
 * Aviso fijo mientras la postulación está retirada (FR-010, FR-010a): se ve en todos los pasos,
 * no solo en el toast del retiro. `Alert` ya tiene `role="alert"`, así que se anuncia al cargar.
 * Hasta el cierre se puede volver a enviar; después, el retiro es definitivo.
 */
export default function AvisoDeRetiro({
    estado,
    enPlazo,
}: {
    estado: EstadoPostulacion;
    enPlazo: boolean;
}) {
    if (estado !== 'retirada') {
        return null;
    }

    return (
        <Alert variant="warning">
            <TriangleAlert aria-hidden="true" />
            <AlertDescription>
                {enPlazo
                    ? 'Retiraste tu postulación. Hoy no se está evaluando. Puedes volver a enviarla hasta el cierre.'
                    : 'Retiraste tu postulación y la convocatoria ya cerró; no se tomará en cuenta.'}
            </AlertDescription>
        </Alert>
    );
}
