import { Minus, Plus } from 'lucide-react';
import { useState } from 'react';
import { Acento, TituloDeSeccion } from '@/components/landing/titular';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';

type Pregunta = { pregunta: string; respuesta: string };

/**
 * Preguntas frecuentes (FR-011, FR-022b). Incluye la contratación por orden de servicio por
 * debajo de 8 UIT y, solo como texto, cuánto se conservan los datos de la demo y a qué
 * correo pedir su eliminación.
 */
function preguntasDeLaLanding(
    conservacionMeses: number,
    correoContacto: string | null,
): Pregunta[] {
    const dondePedirlo = correoContacto
        ? `escribiendo a ${correoContacto}`
        : 'respondiendo al correo con el que te contactemos';

    return [
        {
            pregunta: '¿Cómo la contrata una municipalidad?',
            respuesta:
                'Con una orden de servicio. El monto anual de cualquier plan queda por debajo de 8 UIT, así que califica como contratación menor. Te ayudamos con los términos de referencia.',
        },
        {
            pregunta: '¿Una municipalidad puede ver los datos de otra?',
            respuesta:
                'No. Cada municipalidad trabaja en un espacio aislado; un intento de ver datos ajenos responde igual que si no existieran. Está cubierto por pruebas automatizadas.',
        },
        {
            pregunta: '¿Qué pasa con los datos personales de los postulantes?',
            respuesta:
                'Se tratan según la Ley 29733. El postulante acepta la política al registrarse y puede pedir la corrección o la eliminación de su cuenta.',
        },
        {
            pregunta: '¿Qué pasa si superamos el límite del plan?',
            respuesta:
                'No se cierra nada de lo que ya existe: solo se impiden nuevas altas hasta cambiar de plan o liberar cupo.',
        },
        {
            pregunta: '¿Qué hacen con los datos de mi solicitud de demo?',
            respuesta: `Los usamos solo para contactarte. Se conservan ${conservacionMeses} meses y luego se anonimizan; antes de ese plazo puedes pedir su eliminación ${dondePedirlo}.`,
        },
    ];
}

function PreguntaFrecuente({
    pregunta,
    abiertaAlInicio,
}: {
    pregunta: Pregunta;
    abiertaAlInicio: boolean;
}) {
    const [abierta, setAbierta] = useState(abiertaAlInicio);
    const Icono = abierta ? Minus : Plus;

    return (
        <Collapsible
            open={abierta}
            onOpenChange={setAbierta}
            className="rounded-[18px] bg-card"
        >
            <h3>
                <CollapsibleTrigger className="flex min-h-14 w-full items-center justify-between gap-4 rounded-[18px] px-5 py-3 text-left text-cuerpo font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none">
                    {pregunta.pregunta}
                    <Icono
                        aria-hidden="true"
                        className="size-5 shrink-0 text-landing-contraste"
                    />
                </CollapsibleTrigger>
            </h3>
            <CollapsibleContent className="px-5 pb-5 text-cuerpo text-muted-foreground">
                {pregunta.respuesta}
            </CollapsibleContent>
        </Collapsible>
    );
}

export default function PreguntasFrecuentes({
    conservacionMeses,
    correoContacto,
}: {
    conservacionMeses: number;
    correoContacto: string | null;
}) {
    return (
        <section
            id="preguntas"
            aria-labelledby="titulo-preguntas"
            className="mx-auto max-w-[760px] scroll-mt-24 px-4 py-16 sm:px-6 sm:py-20"
        >
            <TituloDeSeccion id="titulo-preguntas" className="text-center">
                Preguntas <Acento>frecuentes</Acento>
            </TituloDeSeccion>

            <div className="mt-10 flex flex-col gap-3">
                {preguntasDeLaLanding(conservacionMeses, correoContacto).map(
                    (pregunta, indice) => (
                        <PreguntaFrecuente
                            key={pregunta.pregunta}
                            pregunta={pregunta}
                            abiertaAlInicio={indice === 0}
                        />
                    ),
                )}
            </div>
        </section>
    );
}
