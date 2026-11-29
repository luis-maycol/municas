import { useState } from 'react';
import { Input } from '@/components/ui/input';

/** Hora que toma una etapa si no se elige otra: 00:00 en un inicio, 23:59 en un fin de plazo. */
export function horaPorDefecto(esFin: boolean): string {
    return esFin ? '23:59' : '00:00';
}

/**
 * Valor `AAAA-MM-DDTHH:MM` que se envía. Sin fecha, el campo va vacío; sin hora, se usa la hora
 * por defecto, nunca la hora del dispositivo.
 */
export function unirFechaYHora(
    fecha: string,
    hora: string,
    esFin: boolean,
): string {
    return fecha === '' ? '' : `${fecha}T${hora || horaPorDefecto(esFin)}`;
}

type Props = {
    id: string;
    name: string;
    valor: string | null;
    etiqueta: string;
    esFin?: boolean;
    required?: boolean;
    invalido: boolean;
    describedBy?: string;
};

/**
 * Fecha y hora de Lima en dos campos (`date` + `time`): el selector de `datetime-local` rellena
 * la hora con la del reloj al elegir solo la fecha. El campo oculto envía el valor unido.
 */
export default function CampoFechaHora({
    id,
    name,
    valor,
    etiqueta,
    esFin = false,
    required = false,
    invalido,
    describedBy,
}: Props) {
    const [fechaGuardada = '', horaGuardada] = valor?.split('T') ?? [];
    const [fecha, setFecha] = useState(fechaGuardada);
    const [hora, setHora] = useState(horaGuardada ?? horaPorDefecto(esFin));

    return (
        <div className="flex gap-2">
            <Input
                id={id}
                type="date"
                required={required}
                value={fecha}
                onChange={(evento) => setFecha(evento.target.value)}
                className="min-w-0 flex-1"
                aria-invalid={invalido ? true : undefined}
                aria-describedby={describedBy}
            />
            <Input
                id={`${id}-hora`}
                type="time"
                required={required}
                value={hora}
                onChange={(evento) => setHora(evento.target.value)}
                className="w-32 shrink-0"
                aria-label={`${etiqueta}: hora`}
                aria-invalid={invalido ? true : undefined}
                aria-describedby={describedBy}
            />
            <input
                type="hidden"
                name={name}
                value={unirFechaYHora(fecha, hora, esFin)}
            />
        </div>
    );
}
