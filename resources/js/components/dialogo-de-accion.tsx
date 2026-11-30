import { Form } from '@inertiajs/react';
import type { ComponentProps, ReactNode } from 'react';
import { useState } from 'react';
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
import { cn } from '@/lib/utils';
import type { RouteFormDefinition } from '@/wayfinder';

export type ErroresDelFormulario = Record<string, string | undefined>;

type Props = {
    disparador: ReactNode;
    titulo: string;
    descripcion: ReactNode;
    accion: RouteFormDefinition<'post'>;
    etiquetaConfirmar: string;
    peligro?: boolean;
    claseDisparador?: string;
    varianteDisparador?: ComponentProps<typeof Button>['variant'];
    tamanoDisparador?: ComponentProps<typeof Button>['size'];
    /** Campos cuyo error se muestra junto al campo; los demás van en el aviso general. */
    camposConError?: string[];
    /**
     * Id del elemento que explica por qué la acción no está disponible (p. ej., municipalidad
     * suspendida). Si se indica, el disparador se muestra deshabilitado y no abre el diálogo.
     */
    motivoDeshabilitado?: string;
    /** Deshabilita «Confirmar» dentro del diálogo, p. ej. si aún faltan datos para la acción. */
    confirmarDeshabilitado?: boolean;
    children?: ReactNode | ((errores: ErroresDelFormulario) => ReactNode);
};

/**
 * Diálogo accesible (foco atrapado, título y descripción anunciados) que confirma una
 * acción antes de enviarla. Se cierra solo si el servidor la acepta; si no, los errores se
 * anuncian dentro del diálogo.
 */
export default function DialogoDeAccion({
    disparador,
    titulo,
    descripcion,
    accion,
    etiquetaConfirmar,
    peligro = false,
    claseDisparador,
    varianteDisparador = 'outline',
    tamanoDisparador = 'sm',
    camposConError = [],
    motivoDeshabilitado,
    confirmarDeshabilitado = false,
    children,
}: Props) {
    const [abierto, setAbierto] = useState(false);
    const claseDelDisparador = cn(
        peligro && 'border-destructive text-destructive',
        claseDisparador,
    );

    if (motivoDeshabilitado) {
        return (
            <Button
                variant={varianteDisparador}
                size={tamanoDisparador}
                className={claseDelDisparador}
                disabled
                aria-describedby={motivoDeshabilitado}
            >
                {disparador}
            </Button>
        );
    }

    return (
        <Dialog open={abierto} onOpenChange={setAbierto}>
            <DialogTrigger asChild>
                <Button
                    variant={varianteDisparador}
                    size={tamanoDisparador}
                    className={claseDelDisparador}
                >
                    {disparador}
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90svh] overflow-y-auto">
                <Form
                    {...accion}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setAbierto(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => {
                        const errores: ErroresDelFormulario = errors;
                        const mensajes = Object.entries(errores)
                            .filter(
                                ([campo, mensaje]) =>
                                    mensaje && !camposConError.includes(campo),
                            )
                            .map(([, mensaje]) => mensaje as string);

                        return (
                            <>
                                <DialogHeader>
                                    <DialogTitle>{titulo}</DialogTitle>
                                    <DialogDescription>
                                        {descripcion}
                                    </DialogDescription>
                                </DialogHeader>

                                {typeof children === 'function'
                                    ? children(errores)
                                    : children}

                                {mensajes.length > 0 && (
                                    <Alert variant="destructive">
                                        <AlertDescription>
                                            {mensajes.map((mensaje) => (
                                                <p key={mensaje}>{mensaje}</p>
                                            ))}
                                        </AlertDescription>
                                    </Alert>
                                )}

                                <DialogFooter className="gap-2">
                                    <DialogClose asChild>
                                        <Button type="button" variant="outline">
                                            Cancelar
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        variant={
                                            peligro ? 'destructive' : 'default'
                                        }
                                        disabled={
                                            processing || confirmarDeshabilitado
                                        }
                                    >
                                        {processing && <Spinner />}
                                        {etiquetaConfirmar}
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
