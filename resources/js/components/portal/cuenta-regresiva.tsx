import { useEffect, useId, useState } from 'react';
import { iniciarCuentaRegresiva, partesDe } from '@/lib/cuenta-regresiva';
import type { Partes } from '@/lib/cuenta-regresiva';

type Modo = 'inicio' | 'cierre';

const TEXTOS: Record<Modo, { titulo: string; alTerminar: string }> = {
    inicio: {
        titulo: 'Inicio de la postulación',
        alTerminar: 'Postulación abierta',
    },
    cierre: {
        titulo: 'Cierre de la postulación',
        alTerminar: 'Postulación cerrada',
    },
};

const UNIDADES: Array<{ clave: keyof Partes; etiqueta: string }> = [
    { clave: 'dias', etiqueta: 'días' },
    { clave: 'horas', etiqueta: 'horas' },
    { clave: 'minutos', etiqueta: 'min' },
    { clave: 'segundos', etiqueta: 's' },
];

function dosDigitos(valor: number): string {
    return String(valor).padStart(2, '0');
}

/**
 * Cuenta regresiva hasta el inicio («Publicada») o el cierre («En postulación») con la hora del
 * servidor (FR-032, R-71). El servidor pinta el tiempo calculado con `horaServidor`, sin esperar
 * a JavaScript; al hidratar, avanza con `performance.now()` y al llegar a cero muestra el
 * estado siguiente sin recargar. Los dígitos van ocultos a los lectores de pantalla: una región
 * `aria-live` aparte anuncia el tiempo solo en los hitos.
 */
export default function CuentaRegresiva({
    horaServidor,
    objetivo,
    modo,
}: {
    horaServidor: string;
    objetivo: string;
    modo: Modo;
}) {
    const idTitulo = useId();
    const textos = TEXTOS[modo];
    const [restanteMs, setRestanteMs] = useState(() =>
        Math.max(0, Date.parse(objetivo) - Date.parse(horaServidor)),
    );
    const [anuncio, setAnuncio] = useState('');

    useEffect(() => {
        const cuenta = iniciarCuentaRegresiva({
            horaServidor,
            objetivo,
            textoAlTerminar: textos.alTerminar,
            alCambiar: (instantanea) => {
                setRestanteMs(instantanea.restanteMs);

                if (instantanea.anuncio !== null) {
                    setAnuncio(instantanea.anuncio);
                }
            },
        });

        return cuenta.detener;
    }, [horaServidor, objetivo, textos.alTerminar]);

    const terminada = restanteMs <= 0;
    const partes = partesDe(restanteMs);

    return (
        <section
            aria-labelledby={idTitulo}
            className="rounded-xl border border-border bg-card p-5"
        >
            <h2 id={idTitulo} className="text-etiqueta font-semibold">
                {textos.titulo}
            </h2>

            {terminada ? (
                <p className="mt-2 text-titulo-tarjeta font-semibold">
                    {textos.alTerminar}
                </p>
            ) : (
                <p
                    aria-hidden="true"
                    className="mt-3 flex flex-wrap items-baseline gap-x-4 gap-y-2"
                >
                    {UNIDADES.map(({ clave, etiqueta }) => (
                        <span key={clave} className="flex items-baseline gap-1">
                            <span className="font-mono text-titulo-pagina font-bold tabular-nums">
                                {dosDigitos(partes[clave])}
                            </span>
                            <span className="text-ayuda text-muted-foreground">
                                {etiqueta}
                            </span>
                        </span>
                    ))}
                </p>
            )}

            <p className="sr-only" aria-live="polite" aria-atomic="true">
                {anuncio}
            </p>
        </section>
    );
}
