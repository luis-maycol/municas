import { Link, router } from '@inertiajs/react';
import { useEffect } from 'react';
import Bonificaciones from '@/components/postulacion/bonificaciones';
import FichaDeRequisito from '@/components/postulacion/ficha-de-requisito';
import { Button } from '@/components/ui/button';
import type { TipoDeBonificacion } from '@/lib/bonificaciones';
import { tamanoLegible } from '@/lib/tamano-de-archivo';
import { show } from '@/routes/postulacion';
import type {
    LimitesDelExpediente,
    PerfilDelAsistente,
    PostulacionDelAsistente,
    PuestoDelAsistente,
    RutaDeLaConvocatoria,
    SustentoDelBorrador,
} from '@/types/postulacion';

/** Cada cuánto se consulta el estado de los sustentos que se están verificando. */
const ESPERA_DE_VERIFICACION_MS = 3000;

/**
 * Paso «Expediente» (FR-011 a FR-016, FR-018, FR-038): una ficha por requisito del puesto y las
 * bonificaciones de ley, con los límites
 * y el espacio usado a la vista. Mientras haya sustentos en verificación, se recargan solo los
 * datos del expediente.
 */
export default function PasoExpediente({
    ruta,
    puesto,
    postulacion,
    perfil,
    sustentos,
    limites,
    bonificaciones,
    editable,
}: {
    ruta: RutaDeLaConvocatoria;
    puesto: PuestoDelAsistente;
    postulacion: PostulacionDelAsistente;
    perfil: PerfilDelAsistente;
    sustentos: SustentoDelBorrador[];
    limites: LimitesDelExpediente;
    /** Las activas en la convocatoria. */
    bonificaciones: Record<TipoDeBonificacion, boolean>;
    editable: boolean;
}) {
    const verificando = sustentos.some(
        (sustento) => sustento.estado === 'subido',
    );

    useEffect(() => {
        if (!verificando) {
            return;
        }

        const espera = window.setTimeout(
            () =>
                router.reload({
                    only: ['sustentos', 'postulacion', 'limites'],
                }),
            ESPERA_DE_VERIFICACION_MS,
        );

        return () => window.clearTimeout(espera);
    }, [verificando, sustentos]);

    return (
        <div className="grid gap-5">
            <p className="rounded-xl border border-border bg-card p-4 text-cuerpo">
                Usas {tamanoLegible(limites.usado_bytes)} de{' '}
                {tamanoLegible(limites.expediente_bytes)} y {limites.usados} de{' '}
                {limites.archivos} archivos. Cada PDF puede pesar hasta{' '}
                {tamanoLegible(limites.archivo_bytes)}.
            </p>

            {puesto.requisitos.map((requisito) => (
                <FichaDeRequisito
                    key={requisito.id}
                    ruta={ruta}
                    requisito={requisito}
                    respuesta={
                        postulacion.borrador.respuestas[String(requisito.id)]
                    }
                    revision={postulacion.revision}
                    perfil={perfil}
                    sustentos={sustentos.filter(
                        (sustento) => sustento.requisito_id === requisito.id,
                    )}
                    limites={limites}
                    editable={editable}
                />
            ))}

            <Bonificaciones
                ruta={ruta}
                activas={bonificaciones}
                marcadas={postulacion.borrador.bonificaciones}
                revision={postulacion.revision}
                sustentos={sustentos}
                limites={limites}
                editable={editable}
            />

            <div>
                <Button asChild>
                    <Link href={show(ruta, { query: { paso: 'revision' } })}>
                        Continuar a la revisión
                    </Link>
                </Button>
            </div>
        </div>
    );
}
