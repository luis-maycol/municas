import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useId, useState } from 'react';
import InputError from '@/components/input-error';
import { CLASE_AREA_DE_TEXTO } from '@/components/municipalidad-formulario';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store as declararDesierta } from '@/routes/seleccion/desierta';
import { store as concluir } from '@/routes/seleccion/conclusion';

type Argumentos = { municipalidad: string; convocatoria: number };

/**
 * «Concluir la convocatoria»: el botón se deshabilita con el motivo escrito debajo (nunca solo en
 * gris) y pide confirmación antes de enviar, porque deja la convocatoria finalizada o desierta.
 */
export function Concluir({
    argumentos,
    version,
    puede,
    motivo,
}: {
    argumentos: Argumentos;
    version: number;
    puede: boolean;
    motivo: string | null;
}) {
    const id = useId();
    const [confirmando, setConfirmando] = useState(false);
    const formulario = useForm({ version });
    const errores: Record<string, string | undefined> = formulario.errors;
    const error = errores.concluir ?? errores.version;

    function enviar(evento: FormEvent) {
        evento.preventDefault();
        formulario.submit(concluir(argumentos), {
            preserveScroll: true,
            onFinish: () => setConfirmando(false),
        });
    }

    return (
        <form onSubmit={enviar} noValidate className="grid gap-2">
            {confirmando ? (
                <div
                    role="alertdialog"
                    aria-labelledby={`${id}-titulo`}
                    className="grid gap-3 rounded-xl border border-border bg-card p-4"
                >
                    <p id={`${id}-titulo`} className="font-semibold">
                        ¿Concluir la convocatoria? Quedará finalizada, o
                        desierta si ningún puesto tiene ganador, y ya no se
                        podrá cambiar.
                    </p>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={formulario.processing}>
                            {formulario.processing && <Spinner />}
                            Sí, concluir
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setConfirmando(false)}
                        >
                            Cancelar
                        </Button>
                    </div>
                </div>
            ) : (
                <Button
                    type="button"
                    disabled={!puede}
                    aria-describedby={`${id}-motivo`}
                    onClick={() => setConfirmando(true)}
                    className="w-fit"
                >
                    Concluir la convocatoria
                </Button>
            )}
            {motivo && (
                <p
                    id={`${id}-motivo`}
                    className="text-ayuda text-muted-foreground"
                >
                    {motivo}
                </p>
            )}
            <InputError role="alert" message={error} />
        </form>
    );
}

/**
 * «Declarar desierta»: el motivo es obligatorio (hasta 1 000 caracteres), se publica en el
 * comunicado de la convocatoria y se pide confirmación antes de enviarlo.
 */
export function DeclararDesierta({
    argumentos,
    version,
    puede,
    motivo,
}: {
    argumentos: Argumentos;
    version: number;
    puede: boolean;
    motivo: string | null;
}) {
    const id = useId();
    const [confirmando, setConfirmando] = useState(false);
    const formulario = useForm({ motivo: '', version });
    const errores: Record<string, string | undefined> = formulario.errors;
    const error = errores.desierta ?? errores.version;

    function enviar(evento: FormEvent) {
        evento.preventDefault();

        if (!confirmando) {
            setConfirmando(true);

            return;
        }

        formulario.submit(declararDesierta(argumentos), {
            preserveScroll: true,
            onFinish: () => setConfirmando(false),
        });
    }

    return (
        <form onSubmit={enviar} noValidate className="grid gap-2">
            <Label htmlFor={`${id}-motivo-texto`}>
                Motivo para declarar desierta la convocatoria
            </Label>
            <textarea
                id={`${id}-motivo-texto`}
                name="motivo"
                rows={3}
                maxLength={1000}
                required
                value={formulario.data.motivo}
                disabled={!puede}
                onChange={(e) => {
                    formulario.setData('motivo', e.target.value);
                    setConfirmando(false);
                }}
                className={CLASE_AREA_DE_TEXTO}
                aria-invalid={formulario.errors.motivo ? true : undefined}
                aria-describedby={`${id}-ayuda ${id}-error`}
            />
            <p id={`${id}-ayuda`} className="text-ayuda text-muted-foreground">
                Se publica en el comunicado de la convocatoria. Máximo 1 000
                caracteres.
            </p>
            <InputError
                id={`${id}-error`}
                role="alert"
                message={formulario.errors.motivo}
            />
            {confirmando && (
                <p role="alert" className="font-semibold">
                    ¿Seguro? La convocatoria quedará desierta y ya no se podrá
                    cambiar. Hay que pulsar de nuevo para confirmar.
                </p>
            )}
            <Button
                type="submit"
                variant="outline"
                disabled={!puede || formulario.processing}
                aria-describedby={`${id}-motivo`}
                className="w-fit"
            >
                {formulario.processing && <Spinner />}
                {confirmando
                    ? 'Confirmar: declarar desierta'
                    : 'Declarar desierta'}
            </Button>
            {motivo && (
                <p
                    id={`${id}-motivo`}
                    className="text-ayuda text-muted-foreground"
                >
                    {motivo}
                </p>
            )}
            <InputError role="alert" message={error} />
        </form>
    );
}
