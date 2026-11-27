import { Form } from '@inertiajs/react';
import { useState } from 'react';
import SubidaDeDocumentoPublico from '@/components/convocatorias/subida-de-documento-publico';
import {
    CLASE_AREA_DE_TEXTO,
    CLASE_SELECT,
    Campo,
} from '@/components/municipalidad-formulario';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { cancelar } from '@/routes/rrhh/convocatorias';
import type { DocumentoDelPanel } from '@/types/convocatorias';

/**
 * «Cancelar convocatoria» (FR-027): botón de peligro con un diálogo que pide el motivo y el
 * sustento en PDF verificado. La cancelación publica un comunicado con el motivo y el sustento,
 * y la convocatoria deja de contar para el límite del plan. No se puede deshacer.
 */
export default function DialogoDeCancelacion({
    slug,
    convocatoriaId,
    codigo,
    version,
    documentos,
    maximoBytes,
    motivoDeshabilitado,
}: {
    slug: string;
    convocatoriaId: number;
    codigo: string;
    version: number;
    documentos: DocumentoDelPanel[];
    maximoBytes: number;
    motivoDeshabilitado?: string;
}) {
    const [abierto, setAbierto] = useState(false);
    const sustentos = documentos.filter(
        (documento) => documento.tipo === 'sustento_cancelacion',
    );
    const verificados = sustentos.filter((documento) => documento.vigente);
    const hayPendientes = sustentos.some(
        (documento) => documento.estado === 'pendiente',
    );
    const ultimo = verificados.at(-1);
    const claseDisparador =
        'w-full border-destructive text-destructive sm:w-auto';

    if (motivoDeshabilitado) {
        return (
            <Button
                variant="outline"
                className={claseDisparador}
                disabled
                aria-describedby={motivoDeshabilitado}
            >
                Cancelar convocatoria
            </Button>
        );
    }

    return (
        <Dialog open={abierto} onOpenChange={setAbierto}>
            <DialogTrigger asChild>
                <Button variant="outline" className={claseDisparador}>
                    Cancelar convocatoria
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-[560px]">
                <DialogHeader>
                    <DialogTitle>¿Cancelar {codigo}?</DialogTitle>
                    <DialogDescription>
                        Pasará a «Cancelada», se publicará un comunicado de
                        cancelación con el motivo y el sustento, y dejará de
                        contar para el límite del plan. No se puede deshacer.
                    </DialogDescription>
                </DialogHeader>

                <SubidaDeDocumentoPublico
                    slug={slug}
                    convocatoriaId={convocatoriaId}
                    tipo="sustento_cancelacion"
                    titulo="Sustento de la cancelación"
                    ayudaDelNombre="Por ejemplo, «Resolución de cancelación». Se publica con el comunicado."
                    maximoBytes={maximoBytes}
                    hayPendientes={hayPendientes}
                />

                <Form
                    {...cancelar.form({
                        municipalidad: slug,
                        convocatoria: convocatoriaId,
                    })}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setAbierto(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors: erroresDelServidor }) => {
                        const errors: Record<string, string | undefined> =
                            erroresDelServidor;

                        return (
                            <>
                                <input
                                    type="hidden"
                                    name="version"
                                    value={version}
                                />
                                {errors.version && (
                                    <Alert variant="destructive">
                                        <AlertDescription>
                                            <p role="alert">{errors.version}</p>
                                        </AlertDescription>
                                    </Alert>
                                )}
                                <Campo
                                    id="cancelacion-motivo"
                                    etiqueta="Motivo"
                                    ayuda="Se publica en el comunicado. Máximo 1 000 caracteres."
                                    error={errors.motivo}
                                >
                                    {(describedBy) => (
                                        <textarea
                                            id="cancelacion-motivo"
                                            name="motivo"
                                            rows={3}
                                            maxLength={1000}
                                            required
                                            className={CLASE_AREA_DE_TEXTO}
                                            aria-invalid={
                                                errors.motivo ? true : undefined
                                            }
                                            aria-describedby={describedBy}
                                        />
                                    )}
                                </Campo>
                                <Campo
                                    id="cancelacion-sustento"
                                    etiqueta="Sustento (PDF verificado)"
                                    error={errors.documento_id}
                                >
                                    {(describedBy) => (
                                        <select
                                            id="cancelacion-sustento"
                                            name="documento_id"
                                            required
                                            defaultValue={ultimo?.id ?? ''}
                                            key={ultimo?.id ?? 'sin-sustento'}
                                            className={CLASE_SELECT}
                                            aria-invalid={
                                                errors.documento_id
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={describedBy}
                                        >
                                            <option value="">
                                                {verificados.length === 0
                                                    ? 'Primero hay que subir el sustento'
                                                    : 'Elegir el sustento'}
                                            </option>
                                            {verificados.map((documento) => (
                                                <option
                                                    key={documento.id}
                                                    value={documento.id}
                                                >
                                                    {documento.nombre}
                                                </option>
                                            ))}
                                        </select>
                                    )}
                                </Campo>
                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button type="button" variant="outline">
                                            Volver
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={processing}
                                    >
                                        {processing && <Spinner />}
                                        Cancelar convocatoria
                                    </Button>
                                </DialogFooter>
                            </>
                        );
                    }}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
