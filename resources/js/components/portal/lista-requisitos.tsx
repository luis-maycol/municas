import type { GrupoDeRequisitos } from '@/types/portal';

/**
 * Requisitos mínimos de un puesto, por grupo y como ítems verificables (FR-003). El texto se
 * muestra tal cual, sin interpretar HTML (FR-037).
 */
export default function ListaRequisitos({
    grupos,
    nivelDeTitulo = 4,
}: {
    grupos: GrupoDeRequisitos[];
    nivelDeTitulo?: 3 | 4;
}) {
    const Titulo = nivelDeTitulo === 3 ? 'h3' : 'h4';

    return (
        <div className="grid gap-4">
            {grupos.map((grupo) => (
                <section key={grupo.grupo} className="grid gap-1.5">
                    <Titulo className="text-etiqueta font-semibold">
                        {grupo.etiqueta}
                    </Titulo>
                    <ul className="grid list-disc gap-1 pl-5 text-cuerpo">
                        {grupo.items.map((item) => (
                            <li key={item.id} className="whitespace-pre-line">
                                {item.descripcion}
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
        </div>
    );
}
