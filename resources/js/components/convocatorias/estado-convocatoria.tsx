import { Badge } from '@/components/ui/badge';
import type { EstadoConvocatoria } from '@/types/convocatorias';

/** Estados que se destacan con el acento: los que el público puede ver en curso. */
const EN_CURSO: EstadoConvocatoria[] = [
    'publicada',
    'en_postulacion',
    'cerrada',
    'en_evaluacion',
];

/**
 * Insignia del estado efectivo en el panel (docs/design.md: píldora de 24 px con texto; el
 * color nunca es el único portador del significado).
 */
export default function EstadoDeLaConvocatoria({
    estado,
    etiqueta,
}: {
    estado: EstadoConvocatoria;
    etiqueta: string;
}) {
    return (
        <Badge
            variant={EN_CURSO.includes(estado) ? 'secondary' : 'outline'}
            className="h-6 rounded-full px-2.5"
        >
            {etiqueta}
        </Badge>
    );
}
