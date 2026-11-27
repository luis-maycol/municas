import type { ChangeEvent } from 'react';
import { useId } from 'react';
import InputError from '@/components/input-error';
import { CLASE_AREA_DE_TEXTO } from '@/components/municipalidad-formulario';
import { Label } from '@/components/ui/label';

type Props = {
    error?: string;
    /** Controlado (useForm); sin `valor`, el campo es del formulario por su `name`. */
    valor?: string;
    alCambiar?: (texto: string) => void;
};

/**
 * Texto de la fe de erratas que exige un cambio en una convocatoria publicada (FR-006, R-73).
 * Se publica sola en el detalle de la convocatoria con el cambio.
 */
export default function CampoFeDeErratas({ error, valor, alCambiar }: Props) {
    const id = useId();
    const controlado =
        valor !== undefined
            ? {
                  value: valor,
                  onChange: (evento: ChangeEvent<HTMLTextAreaElement>) =>
                      alCambiar?.(evento.target.value),
              }
            : {};

    return (
        <div className="grid gap-2 rounded-lg border border-warning/40 bg-warning-soft p-4">
            <Label htmlFor={id}>Fe de erratas</Label>
            <textarea
                id={id}
                name="fe_de_erratas"
                maxLength={5000}
                rows={3}
                required
                aria-invalid={error ? true : undefined}
                aria-describedby={error ? `${id}-error` : `${id}-ayuda`}
                className={CLASE_AREA_DE_TEXTO}
                {...controlado}
            />
            <p id={`${id}-ayuda`} className="text-ayuda text-muted-foreground">
                La convocatoria ya está publicada: este texto se publica en su
                detalle junto con el cambio. Máximo 5 000 caracteres.
            </p>
            <InputError id={`${id}-error`} role="alert" message={error} />
        </div>
    );
}
