import { Acento, TituloDeSeccion } from '@/components/landing/titular';

const PASOS = [
    {
        titulo: 'Alta de la municipalidad',
        texto: 'Registramos tu entidad y su administrador de RRHH recibe una invitación segura.',
    },
    {
        titulo: 'Publicas la convocatoria',
        texto: 'Bases, perfil del puesto, cronograma y cierre exacto en hora de Perú.',
    },
    {
        titulo: 'Los ciudadanos postulan',
        texto: 'Con su cuenta única, desde cualquier dispositivo, antes del cierre.',
    },
    {
        titulo: 'Evalúas y publicas',
        texto: 'Tu equipo califica por etapas y los resultados se publican con trazabilidad.',
    },
] as const;

/**
 * Sección «Cómo funciona» (FR-011): cuatro pasos en orden.
 */
export default function ComoFunciona() {
    return (
        <section
            id="como-funciona"
            aria-labelledby="titulo-como-funciona"
            className="mx-auto max-w-[1080px] scroll-mt-24 px-4 py-16 sm:px-6 sm:py-20"
        >
            <TituloDeSeccion id="titulo-como-funciona" className="text-center">
                Cómo <Acento>funciona</Acento>
            </TituloDeSeccion>

            <ol className="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                {PASOS.map((paso, indice) => (
                    <li
                        key={paso.titulo}
                        className="flex flex-col gap-2 rounded-[22px] bg-card p-6"
                    >
                        <span
                            aria-hidden="true"
                            className="font-acento text-[2rem] leading-none text-landing-contraste italic"
                        >
                            {String(indice + 1).padStart(2, '0')}
                        </span>
                        <h3 className="mt-2 text-titulo-tarjeta font-bold">
                            {paso.titulo}
                        </h3>
                        <p className="text-ayuda text-muted-foreground">
                            {paso.texto}
                        </p>
                    </li>
                ))}
            </ol>
        </section>
    );
}
