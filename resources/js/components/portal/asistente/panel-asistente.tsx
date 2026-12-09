import { Bot, ExternalLink, Loader2Icon, TriangleAlert } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import type { FormEvent, KeyboardEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import {
    agregarTurno,
    LARGO_MAXIMO,
    preguntar,
    validarPregunta,
} from '@/lib/asistente';
import type { EnlaceDelAsistente, TurnoDelAsistente } from '@/lib/asistente';
import { cn } from '@/lib/utils';

/**
 * La misma clase que `CLASE_AREA_DE_TEXTO` de components/municipalidad-formulario.tsx, copiada
 * para que el panel (que se descarga al primer clic, en celulares con conexión lenta) no arrastre
 * ese formulario y sus dependencias.
 */
const CLASE_AREA_DE_TEXTO =
    'flex min-h-16 w-full rounded-lg border border-input bg-background px-3 py-2.5 text-cuerpo outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 aria-invalid:border-destructive';

type Mensaje = {
    id: number;
    tipo: 'usuario' | 'asistente' | 'error';
    texto: string;
    enlaces: EnlaceDelAsistente[];
};

type Props = {
    asistente: {
        url: string;
        municipalidad: string | null;
        convocatoria: number | null;
    };
    abierto: boolean;
    alCambiar: (abierto: boolean) => void;
    /** Devuelve el foco al botón que abrió el panel (FR-027). */
    alCerrar: () => void;
};

/**
 * Panel del asistente virtual (FR-015, FR-025 a FR-028, R-128). `Sheet` de shadcn/ui (Radix
 * Dialog): foco atrapado, Escape y foco de vuelta al botón. Abajo en el celular y a la derecha
 * desde 640 px. Las respuestas se muestran como texto plano con sus enlaces; la conversación
 * vive solo en esta página (FR-024).
 */
export default function PanelAsistente({
    asistente,
    abierto,
    alCambiar,
    alCerrar,
}: Props) {
    const id = useId();
    const [mensajes, setMensajes] = useState<Mensaje[]>([]);
    const [historial, setHistorial] = useState<TurnoDelAsistente[]>([]);
    const [pregunta, setPregunta] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [esperando, setEsperando] = useState(false);
    const siguienteId = useRef(0);
    const cancelacion = useRef<AbortController | null>(null);
    const final = useRef<HTMLDivElement>(null);

    useEffect(() => () => cancelacion.current?.abort(), []);

    useEffect(() => {
        final.current?.scrollIntoView({ block: 'end' });
    }, [mensajes, esperando]);

    function agregarMensaje(mensaje: Omit<Mensaje, 'id'>) {
        siguienteId.current += 1;
        const nuevo = { ...mensaje, id: siguienteId.current };
        setMensajes((anteriores) => [...anteriores, nuevo]);
    }

    async function enviar(evento?: FormEvent) {
        evento?.preventDefault();

        if (esperando) {
            return;
        }

        const problema = validarPregunta(pregunta);

        if (problema !== null) {
            setError(problema);

            return;
        }

        const texto = pregunta.trim();
        setError(null);
        setEsperando(true);
        setPregunta('');
        agregarMensaje({ tipo: 'usuario', texto, enlaces: [] });

        cancelacion.current = new AbortController();
        const resultado = await preguntar(
            asistente.url,
            {
                pregunta: texto,
                historial,
                municipalidad: asistente.municipalidad,
                convocatoria: asistente.convocatoria,
            },
            cancelacion.current.signal,
        );
        setEsperando(false);

        if (resultado.ok) {
            const { respuesta, enlaces } = resultado.respuesta;
            agregarMensaje({ tipo: 'asistente', texto: respuesta, enlaces });
            setHistorial((anterior) =>
                agregarTurno(
                    agregarTurno(anterior, { rol: 'usuario', texto }),
                    {
                        rol: 'asistente',
                        texto: respuesta,
                    },
                ),
            );

            return;
        }

        agregarMensaje({
            tipo: 'error',
            texto: resultado.mensaje,
            enlaces: [],
        });
        setPregunta(texto);
    }

    function alPresionarTecla(evento: KeyboardEvent<HTMLTextAreaElement>) {
        if (evento.key === 'Enter' && !evento.shiftKey) {
            evento.preventDefault();
            void enviar();
        }
    }

    return (
        <Sheet open={abierto} onOpenChange={alCambiar}>
            <SheetContent
                side="bottom"
                onCloseAutoFocus={(evento) => {
                    evento.preventDefault();
                    alCerrar();
                }}
                className="max-h-[85dvh] gap-0 rounded-t-xl sm:inset-x-auto sm:top-0 sm:right-0 sm:bottom-0 sm:h-full sm:max-h-none sm:w-full sm:max-w-md sm:rounded-none sm:border-t-0 sm:border-l"
            >
                <SheetHeader className="border-b border-border pr-12">
                    <SheetTitle className="flex items-center gap-2 text-titulo-tarjeta">
                        <Bot
                            aria-hidden="true"
                            className="size-5 text-primary"
                        />
                        Asistente virtual
                    </SheetTitle>
                    <SheetDescription className="flex gap-2 rounded-lg bg-warning-soft p-3 text-warning">
                        <TriangleAlert
                            aria-hidden="true"
                            className="mt-0.5 size-4 shrink-0"
                        />
                        <span>
                            Soy un asistente automático y puedo equivocarme. La
                            información oficial está en cada convocatoria. No
                            escribas datos personales como tu DNI.
                        </span>
                    </SheetDescription>
                </SheetHeader>

                <div
                    role="log"
                    aria-live="polite"
                    aria-label="Conversación con el asistente"
                    className="flex min-h-40 flex-1 flex-col gap-3 overflow-y-auto p-4"
                >
                    {mensajes.length === 0 && (
                        <p className="text-ayuda text-muted-foreground">
                            Pregúntame por las convocatorias, sus requisitos, el
                            cronograma, las bonificaciones o cómo postular.
                        </p>
                    )}

                    {mensajes.map((mensaje) => (
                        <div
                            key={mensaje.id}
                            className={cn(
                                'grid max-w-[90%] gap-2 rounded-lg px-3 py-2 text-cuerpo',
                                mensaje.tipo === 'usuario' &&
                                    'justify-self-end bg-primary-soft text-foreground',
                                mensaje.tipo === 'asistente' &&
                                    'justify-self-start bg-muted text-foreground',
                                mensaje.tipo === 'error' &&
                                    'justify-self-start border border-danger bg-danger-soft text-danger',
                            )}
                        >
                            <p className="sr-only">
                                {mensaje.tipo === 'usuario'
                                    ? 'Tú:'
                                    : mensaje.tipo === 'asistente'
                                      ? 'Asistente:'
                                      : 'Aviso:'}
                            </p>
                            <p className="whitespace-pre-line">
                                {mensaje.texto}
                            </p>

                            {mensaje.enlaces.length > 0 && (
                                <ul className="grid gap-1">
                                    {mensaje.enlaces.map((enlace) => (
                                        <li key={enlace.url}>
                                            <a
                                                href={enlace.url}
                                                className="inline-flex items-center gap-1 text-ayuda font-semibold text-primary underline underline-offset-2 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            >
                                                {enlace.titulo}
                                                <ExternalLink
                                                    aria-hidden="true"
                                                    className="size-3.5"
                                                />
                                            </a>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    ))}

                    {esperando && (
                        <p className="flex items-center gap-2 text-ayuda text-muted-foreground">
                            <Loader2Icon
                                aria-hidden="true"
                                className="size-4 animate-spin"
                            />
                            Buscando la respuesta…
                        </p>
                    )}

                    <div ref={final} />
                </div>

                <form
                    onSubmit={enviar}
                    noValidate
                    className="grid gap-2 border-t border-border p-4"
                >
                    <Label htmlFor={`${id}-pregunta`}>Tu pregunta</Label>
                    <textarea
                        id={`${id}-pregunta`}
                        value={pregunta}
                        onChange={(evento) => {
                            setPregunta(evento.target.value);
                            setError(null);
                        }}
                        onKeyDown={alPresionarTecla}
                        maxLength={LARGO_MAXIMO}
                        rows={2}
                        aria-invalid={error ? true : undefined}
                        aria-describedby={`${id}-contador ${id}-error`}
                        className={CLASE_AREA_DE_TEXTO}
                    />
                    <div className="flex items-center justify-between gap-3">
                        <p
                            id={`${id}-contador`}
                            className="text-ayuda text-muted-foreground"
                        >
                            {pregunta.length} de {LARGO_MAXIMO} caracteres
                        </p>
                        <Button type="submit" disabled={esperando}>
                            {esperando && (
                                <Loader2Icon
                                    aria-hidden="true"
                                    className="size-4 animate-spin"
                                />
                            )}
                            Enviar
                        </Button>
                    </div>
                    <div id={`${id}-error`} role="alert">
                        <InputError message={error ?? undefined} />
                    </div>
                </form>
            </SheetContent>
        </Sheet>
    );
}
