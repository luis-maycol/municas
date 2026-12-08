import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { index as evaluacion } from '@/routes/seleccion/evaluacion';
import { index } from '@/routes/seleccion/postulaciones';

/** Pestaña «Postulaciones» de la ficha de RRHH (FR-029, FR-030): lleva al panel de selección. */
export default function PostulacionesDeLaConvocatoria({
    slug,
    convocatoriaId,
}: {
    slug: string;
    convocatoriaId: number;
}) {
    return (
        <div className="grid justify-items-start gap-4">
            <p className="text-cuerpo text-muted-foreground">
                Hasta el cierre solo se ve cuántas postulaciones enviadas hay
                por puesto. Los expedientes se muestran desde el cierre.
            </p>
            <div className="flex flex-wrap gap-3">
                <Button asChild>
                    <Link
                        href={index({
                            municipalidad: slug,
                            convocatoria: convocatoriaId,
                        })}
                    >
                        Ver postulaciones
                    </Link>
                </Button>
                <Button asChild variant="outline">
                    <Link
                        href={evaluacion({
                            municipalidad: slug,
                            convocatoria: convocatoriaId,
                        })}
                    >
                        Evaluación
                    </Link>
                </Button>
            </div>
        </div>
    );
}
