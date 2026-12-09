import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useId } from 'react';
import InputError from '@/components/input-error';
import { CLASE_AREA_DE_TEXTO } from '@/components/municipalidad-formulario';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { estadoDelPlazo, textoPuedesReclamar } from '@/lib/plazo-de-reclamos';
import { store } from '@/routes/postulacion/reclamos';

export const LIMITE_DEL_RECLAMO = 3000;

type Props = {
    municipalidad: string;
    convocatoria: number;
    publicacionId: number;
    /** Hora del servidor (UTC): el plazo nunca se decide con el reloj del dispositivo. */
    horaServidor: string;
    plazo: { inicio: string | null; fin: string | null };
    puedeReclamar: boolean;
};

/**
 * Formulario de reclamo (FR-029, FR-030): texto plano de hasta 3 000 caracteres con contador. Se
 * deshabilita si el resultado no admite reclamo o si el plazo no está abierto según la hora del
 * servidor; el rechazo por plazo se anuncia con la hora de Lima que dio el servidor.
 */
export default function FormularioDeReclamo({
    municipalidad,
    convocatoria,
    publicacionId,
    horaServidor,
    plazo,
    puedeReclamar,
}: Props) {
    const id = useId();
    const { data, setData, post, processing, errors, transform } = useForm({
        texto: '',
    });
    const errores: Record<string, string | undefined> = errors;
    const abierto = estadoDelPlazo(plazo, horaServidor) === 'abierto';
    const deshabilitado = !puedeReclamar || !abierto || processing;
    const restantes = LIMITE_DEL_RECLAMO - data.texto.length;
    const rechazo = errores.plazo ?? errores.publicacion_id;

    transform((datos) => ({ ...datos, publicacion_id: publicacionId }));

    function enviar(evento: FormEvent) {
        evento.preventDefault();
        post(store([municipalidad, convocatoria]).url, {
            preserveScroll: true,
        });
    }

    return (
        <form onSubmit={enviar} className="grid gap-3" noValidate>
            <div className="grid gap-2">
                <Label htmlFor={`${id}-texto`}>Tu reclamo (obligatorio)</Label>
                <textarea
                    id={`${id}-texto`}
                    value={data.texto}
                    onChange={(evento) => setData('texto', evento.target.value)}
                    maxLength={LIMITE_DEL_RECLAMO}
                    rows={5}
                    required
                    aria-required="true"
                    aria-invalid={errores.texto ? true : undefined}
                    aria-describedby={`${id}-ayuda ${id}-error`}
                    disabled={deshabilitado}
                    className={CLASE_AREA_DE_TEXTO}
                />
                <p
                    id={`${id}-ayuda`}
                    className="text-ayuda text-muted-foreground"
                >
                    {restantes} caracteres restantes.
                    {plazo.fin && abierto
                        ? ` ${textoPuedesReclamar(plazo.fin)}.`
                        : ''}
                </p>
            </div>

            <div id={`${id}-error`} role="alert" aria-live="assertive">
                <InputError message={errores.texto ?? rechazo} />
            </div>

            <Button type="submit" disabled={deshabilitado} className="w-fit">
                {processing && <Spinner />}
                Presentar reclamo
            </Button>
        </form>
    );
}
