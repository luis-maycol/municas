import { TriangleAlert } from 'lucide-react';
import { Alert, AlertDescription } from '@/components/ui/alert';
import type { Paso } from '@/lib/pasos-del-asistente';
import type { EstadoPostulacion } from '@/types/postulacion';

/**
 * Aviso fijo mientras la postulación está retirada (FR-010, FR-010a): se ve en todos los pasos,
 * no solo en el toast del retiro. `Alert` ya tiene `role="alert"`, así que se anuncia al cargar.
 * Hasta el cierre se puede volver a enviar; después, el retiro es definitivo. En «Confirmación» no
 * se muestra: su recuadro ya dice que se retiró y ofrece volver a enviar.
 */
export default function AvisoDeRetiro({
    estado,
    enPlazo,
    paso,
}: {
    estado: EstadoPostulacion;
    enPlazo: boolean;
    paso: Paso;
}) {
    if (estado !== 'retirada' || paso === 'confirmacion') {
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
