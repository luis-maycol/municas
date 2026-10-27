import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import DialogoDeAccion from '@/components/dialogo-de-accion';
import {
    Campo,
    CLASE_AREA_DE_TEXTO,
} from '@/components/municipalidad-formulario';
import { Button } from '@/components/ui/button';
import type { RouteFormDefinition } from '@/wayfinder';

export type Paginado<T> = {
    data: T[];
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export function Paginacion<T>({ pagina }: { pagina: Paginado<T> }) {
    if (!pagina.prev_page_url && !pagina.next_page_url) {
        return null;
    }

    return (
        <nav aria-label="Paginación" className="flex justify-between gap-2">
            {pagina.prev_page_url ? (
                <Button variant="outline" asChild>
                    <Link href={pagina.prev_page_url}>Anterior</Link>
                </Button>
            ) : (
                <span />
            )}
            {pagina.next_page_url && (
                <Button variant="outline" asChild>
                    <Link href={pagina.next_page_url}>Siguiente</Link>
                </Button>
            )}
        </nav>
    );
}

function CampoDeObservacion({
    id,
    obligatoria,
    error,
}: {
    id: string;
    obligatoria: boolean;
    error?: string;
}) {
    return (
        <Campo
            id={id}
            etiqueta={obligatoria ? 'Observación' : 'Observación (opcional)'}
            ayuda={
                obligatoria
                    ? 'El postulante la recibirá por correo. Conviene explicar qué falta o por qué no procede.'
                    : 'Si hay observación, el postulante la recibirá por correo.'
            }
            error={error}
        >
            {(describedBy) => (
                <textarea
                    id={id}
                    name="observacion"
                    maxLength={2000}
                    rows={4}
                    required={obligatoria}
                    className={CLASE_AREA_DE_TEXTO}
                    aria-invalid={error ? true : undefined}
                    aria-describedby={describedBy}
                />
            )}
        </Campo>
    );
}

type Props = {
    /** Identifica la fila: arma los `id` de los campos de cada diálogo. */
    clave: string;
    /** Nombre del postulante, solo para lectores de pantalla en los botones. */
    nombre: string;
    accion: RouteFormDefinition<'post'>;
    tituloAprobar: string;
    descripcionAprobar: ReactNode;
    etiquetaAprobar: string;
    /** Aprobar es irreversible y destructivo (eliminación de cuenta). */
    aprobarEsPeligroso?: boolean;
    tituloRechazar: string;
    descripcionRechazar: ReactNode;
    anchoCompleto?: boolean;
    children?: ReactNode;
};

/**
 * Aprobar o rechazar una solicitud del postulante, cada una con su diálogo de confirmación.
 * Rechazar exige observación (la regla también está en ResolverSolicitudRequest).
 */
export function AccionesDeResolucion({
    clave,
    nombre,
    accion,
    tituloAprobar,
    descripcionAprobar,
    etiquetaAprobar,
    aprobarEsPeligroso = false,
    tituloRechazar,
    descripcionRechazar,
    anchoCompleto = false,
    children,
}: Props) {
    const ancho = anchoCompleto ? 'w-full sm:w-auto' : undefined;
    const nombreOculto = (
        <span className="sr-only"> la solicitud de {nombre}</span>
    );

    return (
        <div className="flex flex-wrap gap-2 md:justify-end">
            <DialogoDeAccion
                disparador={<>Aprobar{nombreOculto}</>}
                titulo={tituloAprobar}
                descripcion={descripcionAprobar}
                accion={accion}
                etiquetaConfirmar={etiquetaAprobar}
                peligro={aprobarEsPeligroso}
                claseDisparador={ancho}
                camposConError={['observacion']}
            >
                {(errores) => (
                    <>
                        <input type="hidden" name="estado" value="aprobada" />
                        <CampoDeObservacion
                            id={`aprobar-${clave}-observacion`}
                            obligatoria={false}
                            error={errores.observacion}
                        />
                    </>
                )}
            </DialogoDeAccion>
            <DialogoDeAccion
                disparador={<>Rechazar{nombreOculto}</>}
                titulo={tituloRechazar}
                descripcion={descripcionRechazar}
                accion={accion}
                etiquetaConfirmar="Rechazar"
                claseDisparador={ancho}
                camposConError={['observacion']}
            >
                {(errores) => (
                    <>
                        <input type="hidden" name="estado" value="rechazada" />
                        <CampoDeObservacion
                            id={`rechazar-${clave}-observacion`}
                            obligatoria
                            error={errores.observacion}
                        />
                    </>
                )}
            </DialogoDeAccion>
            {children}
        </div>
    );
}
