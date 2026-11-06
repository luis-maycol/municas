const NORMAS = [
    'D. Leg. 1057 (CAS)',
    'Ley 29733 · Datos personales',
    'WCAG 2.1 AA',
    'Doble factor',
    'Auditoría de cada acción',
    'Datos aislados por municipalidad',
] as const;

/**
 * Franja de normas y garantías (FR-013): ocupa el lugar de los logos de clientes, que no se
 * muestran mientras no sean reales y autorizados.
 */
export default function FranjaNormas() {
    return (
        <section
            aria-labelledby="titulo-normas"
            className="mx-auto max-w-[1200px] px-4 py-10 text-center sm:px-6"
        >
            <h2
                id="titulo-normas"
                className="text-ayuda font-normal text-muted-foreground"
            >
                Construido sobre las reglas que una municipalidad necesita
                cumplir
            </h2>

            <ul className="mt-5 flex flex-wrap items-center justify-center gap-x-7 gap-y-3">
                {NORMAS.map((norma) => (
                    <li
                        key={norma}
                        className="text-etiqueta font-semibold text-muted-foreground"
                    >
                        {norma}
                    </li>
                ))}
            </ul>
        </section>
    );
}
