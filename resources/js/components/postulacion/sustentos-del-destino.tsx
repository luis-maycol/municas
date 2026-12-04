import { router, useHttp } from '@inertiajs/react';
import SubidaConProgreso from '@/components/archivos/subida-con-progreso';
import type { DestinoConId } from '@/components/archivos/subida-con-progreso';
import ListaDeSustentos from '@/components/postulacion/lista-de-sustentos';
import { confirmar, store } from '@/routes/postulacion/sustentos';
import type {
    LimitesDelExpediente,
    RutaDeLaConvocatoria,
    SustentoDelBorrador,
} from '@/types/postulacion';

type RespuestaDeInicio = {
    sustento: { id: number; estado: string };
    revision: number;
    url: string;
    headers: Record<string, string>;
    vence_en: string;
};

/** A qué sustenta el PDF: un requisito del puesto o una bonificación de ley. */
export type DestinoDelSustento =
    | { requisito_id: number }
    | { bonificacion: string };

type DatosDeInicio = {
    requisito_id?: number;
    bonificacion?: string;
    nombre: string;
    tamano_bytes: number;
    sha256: string;
};

/**
 * Sustentos de un destino con su subida directa al almacenamiento (FR-012, FR-014 a FR-016,
 * FR-018, R-87).
 */
export default function SustentosDelDestino({
    ruta,
    destino,
    sustentos,
    limites,
    editable,
    etiqueta = 'Adjuntar un sustento en PDF',
    sinSustentos,
}: {
    ruta: RutaDeLaConvocatoria;
    destino: DestinoDelSustento;
    sustentos: SustentoDelBorrador[];
    limites: LimitesDelExpediente;
    editable: boolean;
    etiqueta?: string;
    sinSustentos?: string;
}) {
    const inicio = useHttp<DatosDeInicio, RespuestaDeInicio>({
        ...destino,
        nombre: '',
        tamano_bytes: 0,
        sha256: '',
    });
    const confirmacion = useHttp<Record<string, never>, { estado: string }>({});
    const sinCupo =
        limites.usados >= limites.archivos
            ? `Tu expediente ya tiene ${limites.archivos} archivos, el máximo permitido.`
            : null;

    async function preparar(
        archivo: File,
        huella: string,
    ): Promise<DestinoConId | string> {
        inicio.transform(() => ({
            ...destino,
            nombre: archivo.name,
            tamano_bytes: archivo.size,
            sha256: huella,
        }));

        // Con 422, useHttp deja los errores en `inicio.errors` y devuelve `undefined`.
        const respuesta = await inicio.post(store.url(ruta));

        if (respuesta === undefined) {
            const errores = inicio.errors as Record<string, string | undefined>;

            return (
                Object.values(errores).find((mensaje) => mensaje) ??
                'No se pudo preparar la subida.'
            );
        }

        return {
            id: respuesta.sustento.id,
            url: respuesta.url,
            headers: respuesta.headers,
        };
    }

    async function avisarFin(sustentoId: number): Promise<string | null> {
        try {
            await confirmacion.post(confirmar.url([...ruta, sustentoId]));
        } catch {
            return 'El archivo se subió, pero no pudimos registrarlo. Recarga la página.';
        }

        return null;
    }

    return (
        <>
            <ListaDeSustentos
                ruta={ruta}
                sustentos={sustentos}
                editable={editable}
                vacio={sinSustentos}
            />
            {editable && (
                <SubidaConProgreso
                    etiqueta={etiqueta}
                    maximoBytes={limites.archivo_bytes}
                    restanteBytes={
                        limites.expediente_bytes - limites.usado_bytes
                    }
                    bloqueo={sinCupo}
                    preparar={preparar}
                    confirmar={avisarFin}
                    alTerminar={() =>
                        router.reload({
                            only: ['sustentos', 'postulacion', 'limites'],
                        })
                    }
                />
            )}
        </>
    );
}
